<?php

namespace RaffleLabs\Verity\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Events\CompetitionCarried;
use RaffleLabs\Verity\Events\EntriesCarried;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\EntryGroup;

/**
 * Minimum entries with carry-over (docs/verity/SPEC.md §13.3).
 *
 * A competition with a minimum (min_entries) that closes with fewer entries isn't drawn. Its entry list
 * is frozen and hashed as at any close, it goes to status `carried` (competition.carried on the audit
 * chain, witnessed like a close), and every entry in it (paid, postal and free alike) is carried
 * automatically into its next round, "{ref}-C2", "-C3" …, published with the same terms and closing
 * carry_days later. The prize doesn't grow (the next round is for its own prize). Carried entries count
 * towards the next minimum, and a competition can carry over again and again.
 *
 * Two steps, as the forfeit and redraw are: carry() decides and freezes in the close's transaction;
 * complete() moves the entries afterwards (after commit, and again from verity:process-due until it's
 * done), one entry group at a time through EntryAllocator::add(), each a new carried group that keeps
 * its owner, owner tag, ticket label and the entries it came from. complete() is safe to run twice: an
 * entry is carried once (unique verity_entries.carried_from_entry_id).
 */
final class Carryovers
{
    public function __construct(private Publisher $publisher, private EntryAllocator $allocator) {}

    public static function hasMinimum(Competition $c): bool
    {
        return (int) $c->min_entries > 0;
    }

    /**
     * Inside DrawService::close()'s transaction, the competition locked and live: below its minimum, the
     * entries are frozen and the competition is carried instead of closed. False when it reached it.
     *
     * @param  array<int, array{ticket:int, owner:string, origin?:string, from?:string}>  $entries
     */
    public static function carry(Competition $c, array $entries): bool
    {
        if (! self::hasMinimum($c) || count($entries) >= (int) $c->min_entries) {
            return false;
        }
        if (! Specs::hasOrigins($c->spec)) {
            throw new VerityException("{$c->ref} has a minimum but isn't VERITY-3: its entries can't be carried.");
        }
        $hash = Specs::entriesHash($c->spec, $c->ref, $entries);
        $to = self::targetRef($c);
        $c->update(['status' => 'carried', 'closed_at' => now(), 'carried_at' => now(), 'entries_hash' => $hash, 'entries_count' => count($entries)]);
        $lateBy = DrawService::closedLateSeconds($c);
        AuditLog::record('competition.carried', [
            'competition' => $c->ref,
            'reason' => 'minimum not reached',
            'min_entries' => (int) $c->min_entries,
            'entries_count' => count($entries),
            'entries_hash' => $hash,
            'carried_to' => $to,
        ] + ($lateBy !== null ? ['closes_at' => $c->closes_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'), 'closed_late_seconds' => $lateBy] : []), $c);

        $carried = $c;
        DB::afterCommit(function () use ($carried, $to) {
            try {
                app(CloseWitnesses::class)->witness($carried->fresh() ?? $carried); // threat model G-8, as for a close
            } catch (\Throwable $e) {
                report($e);
            }
            DrawService::alertIfLate($carried->fresh() ?? $carried);
            event(new CompetitionCarried($carried->fresh() ?? $carried, $to));
            try {
                app(self::class)->complete($carried->fresh() ?? $carried);
            } catch (\Throwable $e) {
                report($e); // verity:process-due carries on from where it stopped
            }
        });

        return true;
    }

    /** Where a carried competition's entries go: its next round ("{ref}-C2", "-C3" …). */
    public static function targetRef(Competition $c): string
    {
        $round = preg_match('/^(.*)-C(\d+)$/', $c->ref, $m) ? (int) $m[2] : 1;

        return ($round > 1 ? $m[1] : $c->ref).'-C'.($round + 1);
    }

    /** Carried competitions whose entries haven't all moved yet (verity:process-due). */
    public function catchUp(): int
    {
        $n = 0;
        Competition::query()->where('status', 'carried')->whereNull('carry_done_at')->orderBy('id')->each(function (Competition $c) use (&$n) {
            try {
                $n += $this->complete($c) ? 1 : 0;
            } catch (\Throwable $e) {
                report($e);
            }
        });

        return $n;
    }

    /** Move every entry of a carried competition into its next round (step 2). True once all of them are there. */
    public function complete(Competition $from): bool
    {
        if ($from->status !== 'carried' || $from->carry_done_at) {
            return false;
        }
        $to = $this->target($from);
        $groups = EntryGroup::query()->where('competition_id', $from->id)
            ->whereExists(fn ($q) => $q->from('verity_entries')->whereColumn('verity_entries.entry_group_id', 'verity_entry_groups.id'))
            ->orderBy('id')->get();
        foreach ($groups as $group) {
            $entries = DB::table('verity_entries')->where('entry_group_id', $group->id)
                ->whereNotExists(fn ($q) => $q->from('verity_entries as c')->whereColumn('c.carried_from_entry_id', 'verity_entries.id'))
                ->orderBy('number')->get(['id', 'number', 'label', 'origin_ref']);
            if ($entries->isEmpty()) {
                continue; // carried already (an earlier run)
            }
            try {
                $this->allocator->add($to, $group->owner_ref, $entries->count(), [
                    'label' => $entries->first()->label,
                    'total_pence' => 0,
                    'owner_tag' => $group->owner_tag,
                    'from_group' => $group->reference,
                    'from_competition' => $from->ref,
                    'carried' => $entries->map(fn ($e) => ['id' => (int) $e->id, 'number' => (int) $e->number, 'origin' => $e->origin_ref ?? $from->ref])->all(),
                ]);
            } catch (UniqueConstraintViolationException) {
                continue; // another run carried this group at the same moment
            }
        }

        return DB::transaction(function () use ($from, $to) {
            $from = Competition::query()->lockForUpdate()->findOrFail($from->id);
            if ($from->carry_done_at) {
                return false;
            }
            $moved = (int) DB::table('verity_entries')->join('verity_entries as f', 'f.id', '=', 'verity_entries.carried_from_entry_id')->where('f.competition_id', $from->id)->count();
            if ($moved !== (int) $from->entries_count) {
                return false; // some group couldn't be carried yet: verity:process-due tries again
            }
            $from->update(['carry_done_at' => now()]);
            AuditLog::record('entries.carried', [
                'competition' => $from->ref,
                'to' => $to->ref,
                'entries_count' => $moved,
                'orders' => (int) DB::table('verity_entries')->join('verity_entries as f', 'f.id', '=', 'verity_entries.carried_from_entry_id')
                    ->where('f.competition_id', $from->id)->distinct()->count('verity_entries.entry_group_id'),
            ], $from);
            DB::afterCommit(fn () => event(new EntriesCarried($from, $to, $moved)));

            return true;
        });
    }

    /** The round a carried competition's entries go to, created if it doesn't exist yet. */
    private function target(Competition $from): Competition
    {
        $payload = AuditEvent::query()->where('competition_id', $from->id)->where('type', 'competition.carried')->orderByDesc('seq')->value('payload');
        $payload = is_string($payload) ? json_decode($payload, true) : $payload;
        $ref = (string) ($payload['carried_to'] ?? self::targetRef($from));
        $to = Competition::query()->where('ref', $ref)->first() ?? $this->nextRound($from, $ref);
        if (! Specs::hasOrigins($to->spec) || ! in_array($to->status, ['live', 'paused'], true)) {
            throw new VerityException("{$from->ref}: {$to->ref} can't take carried entries (it is {$to->status}, spec {$to->spec}).");
        }
        if ((int) $from->carried_into !== (int) $to->id) {
            Competition::query()->whereKey($from->id)->whereNull('carried_into')->update(['carried_into' => $to->id]);
        }

        return $to;
    }

    /** The next round: the same terms, closing carry_days later. */
    private function nextRound(Competition $from, string $ref): Competition
    {
        $days = (int) ($from->carry_days ?: config('verity.carry_days', 7));
        $closes = CarbonImmutable::instance($from->closes_at)->addDays($days);
        $closes = $closes->isFuture() ? $closes : CarbonImmutable::now()->addDays($days);
        $round = (int) substr($ref, (int) strrpos($ref, '-C') + 2);
        $base = preg_replace('/-round-\d+$/', '', $from->slug);

        return $this->publisher->publish([
            'ref' => $ref,
            'slug' => "{$base}-round-{$round}",
            'title' => $from->title,
            'ticket_price_pence' => $from->ticket_price_pence,
            'max_tickets' => $from->max_tickets,
            'max_per_person' => $from->max_per_person,
            'min_entries' => $from->min_entries,
            'carry_days' => $from->carry_days,
            'ticket_allocation' => $from->ticket_allocation,
            'spec' => $from->spec,
            'meta' => $from->meta,
            'closes_at' => $closes->utc(),
            'opens_at' => now(),
        ], [], $from->endPrizes()->get()->map(fn ($p) => ['name' => $p->name, 'value_pence' => (int) $p->value_pence, 'meta' => $p->meta] + ($p->formula ? ['formula' => $p->formula] : []))->all());
    }
}
