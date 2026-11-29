<?php

namespace RaffleLabs\Verity\Services;

use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\RedrawR2;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Events\PrizeForfeited;
use RaffleLabs\Verity\Events\RedrawScheduled;
use RaffleLabs\Verity\Events\WinnerDrawn;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Entry;
use RaffleLabs\Verity\Models\Redraw;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Support\CodeFingerprint;

/**
 * Redraws under protocol R2 (threat model M1; docs/verity/SPEC.md §5.6).
 *
 * Under R1 a redraw was the next position of the published draw, so anyone could work out who it would
 * pick before a winner was rejected. Under R2 nobody can:
 *
 *  1. schedule(): when the host decides a winner is forfeited (after its own claim checks and any
 *     two-person approval), one transaction forfeits the winner (draw.winner_forfeited), freezes the
 *     eligible list (the entries minus every ticket that has won so far) and commits to a drand round
 *     still in the future, with the close's margins (draw.redraw_scheduled). The schedule is then
 *     timestamped and emailed outside the server (CloseWitnesses::witnessRedraw).
 *  2. run(): once that round is out (verity:process-due), it's BLS-verified and the replacement is drawn
 *     from an HMAC_DRBG stream seeded with it (RedrawR2), exactly once (draw.redrawn).
 *
 * When the forfeit is decided only chooses which round: a later decision, a later round, still unknown.
 * Never add code that works out a redraw's winner ahead of time.
 */
final class Redraws
{
    public function __construct(private Beacon $beacon) {}

    /** The redraw scheduled and not yet run for this competition, if any (only one at a time). */
    public static function pending(Competition $c): ?Redraw
    {
        return Redraw::query()->where('competition_id', $c->id)->where('status', 'scheduled')->first();
    }

    /**
     * Tickets that have won an end-draw place in this competition so far, forfeited or not.
     *
     * @return array<int, int>
     */
    public static function won(Competition $c): array
    {
        return DB::table('verity_winners')->join('verity_entries', 'verity_entries.id', '=', 'verity_winners.entry_id')
            ->where('verity_winners.competition_id', $c->id)->where('verity_winners.type', 'main')
            ->orderBy('verity_entries.number')->pluck('verity_entries.number')->map(fn ($n) => (int) $n)->values()->all();
    }

    /** Why this winner can't be forfeited right now (null = they can). The host's own rules come first. */
    public static function blocker(Winner $winner): ?string
    {
        $competition = $winner->competition;
        if ($winner->type !== 'main' || $competition->status !== 'drawn') {
            return 'Only drawn end-draw winners can be forfeited';
        }
        if ($winner->status !== 'active') {
            $mine = Redraw::query()->where('forfeited_winner_id', $winner->id)->first();

            return $mine && ! $mine->isDone()
                ? "This winner's redraw is scheduled".($mine->beacon_round ? ' on drand round '.number_format((int) $mine->beacon_round) : '').'; the replacement is drawn once it\'s out'
                : 'This winner has already been forfeited';
        }
        if ($pending = self::pending($competition)) {
            return "Redraw {$pending->number} of this competition is still waiting for its drand round; ask again once it's drawn";
        }

        return null;
    }

    /**
     * Forfeit an end-draw winner and schedule their redraw. Returns the schedule, or null when no redraw
     * is possible and the prize was forfeited instead (draw.forfeited): the redraw limit
     * (VERITY_MAX_REDRAWS) is reached or every entry has already won.
     *
     * @param  string  $by  the host's reference for who asked (recorded publicly; no personal data)
     * @param  string  $approvedBy  the host's reference for who approved it, under two-person control
     */
    public function schedule(Winner $winner, string $reason, string $by = '', string $approvedBy = ''): ?Redraw
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new VerityException('Give a reason for the redraw (at least 5 characters).');
        }
        // drand's own latest round, before any lock (a slow relay mustn't hold one), as at a close (REV-1).
        $latest = $this->beacon->latestPublished();
        DrawService::makeRoom($winner->competition);

        return DB::transaction(function () use ($winner, $reason, $by, $approvedBy, $latest) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($winner->competition_id);
            $winner = Winner::query()->with('entry')->lockForUpdate()->findOrFail($winner->id)->setRelation('competition', $competition);
            if ($why = self::blocker($winner)) {
                throw new VerityException($why.'.');
            }
            $entries = app(DrawService::class)->entries($competition);
            // The redraw stream starts from the draw seed: the one published with the draw, over the frozen entries.
            $completed = AuditEvent::query()->where('competition_id', $competition->id)->where('type', 'draw.completed')->orderByDesc('seq')->first();
            if (Specs::entriesHash($competition->spec, $competition->ref, $entries) !== $competition->entries_hash
                || ! $completed || ($completed->payload['draw_seed'] ?? null) !== $competition->draw_seed) {
                throw new VerityException('Entry list or draw inputs changed since the draw — refusing to redraw.');
            }
            $n = Redraw::query()->where('competition_id', $competition->id)->count() + 1;
            $eligible = RedrawR2::eligible($entries, self::won($competition));

            // No redraw possible: the forfeit rule (§5.6.1). The prize isn't awarded.
            if ($n > (int) config('verity.redraw.max_per_draw') || ! $eligible) {
                $this->forfeitInside($competition, $winner, $n > (int) config('verity.redraw.max_per_draw') ? 'Redraw limit reached' : 'No entries left to redraw from', $by, $approvedBy);

                return null;
            }

            $winner->update(['status' => 'forfeited']);
            $forfeit = AuditLog::record('draw.winner_forfeited', [
                'competition' => $competition->ref,
                'redraw' => $n,
                'forfeited_ticket' => (int) $winner->entry->number,
                'position' => (int) $winner->position,
                'reason' => $reason,
                'by' => $by,
                'approved_by' => $approvedBy,
            ], $competition);

            $at = now()->startOfSecond();
            $beacon = $this->beacon->commitForRedraw($at->getTimestamp(), $latest);
            $eligibleHash = RedrawR2::eligibleHash($competition->ref, $n, $eligible);
            $r = Redraw::create([
                'competition_id' => $competition->id,
                'number' => $n,
                'protocol' => RedrawR2::PROTOCOL,
                'status' => 'scheduled',
                'forfeited_winner_id' => $winner->id,
                'forfeited_ticket' => (int) $winner->entry->number,
                'position' => (int) $winner->position,
                'forfeit_seq' => (int) $forfeit->seq,
                'forfeit_hash' => $forfeit->hash,
                'eligible_count' => count($eligible),
                'eligible_hash' => $eligibleHash,
                'scheduled_at' => $at,
                'beacon_source' => $beacon['source'],
                'beacon_planned_round' => $beacon['planned'],
                'beacon_round' => $beacon['round'],
                'beacon_late' => $beacon['late'],
                'drand_latest_round' => $beacon['latest'],
                'ms_since_latest' => $beacon['since_ms'],
                'beacon_randomness' => $beacon['randomness'], // local demo only; null for drand
            ]);
            $scheduled = AuditLog::record('draw.redraw_scheduled', [
                'competition' => $competition->ref,
                'redraw' => $n,
                'protocol' => RedrawR2::PROTOCOL,
                'forfeit_seq' => (int) $forfeit->seq,
                'forfeit_hash' => $forfeit->hash,
                'eligible_count' => count($eligible),
                'eligible_hash' => $eligibleHash,
                'scheduled_at' => $at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'beacon_source' => $beacon['source'],
                'beacon_planned_round' => $beacon['planned'],
                'beacon_round' => $beacon['round'],
                'beacon_late' => $beacon['late'],
                // The margins the round was chosen with, so the rule can be re-run from the chain alone.
                'close_delay_seconds' => $beacon['close_delay'],
                'commit_ahead_seconds' => $beacon['ahead'],
            ] + ($beacon['latest'] !== null ? ['drand_latest_round' => $beacon['latest'], 'ms_since_latest' => $beacon['since_ms']] : []), $competition);
            $r->update(['schedule_seq' => (int) $scheduled->seq]);

            DB::afterCommit(function () use ($r) {
                try {
                    app(CloseWitnesses::class)->witnessRedraw($r->fresh('competition') ?? $r);
                } catch (\Throwable $e) {
                    report($e); // a witness never stops a redraw
                }
                event(new RedrawScheduled($r));
            });

            return $r;
        });
    }

    /**
     * Forfeit an end-draw winner with no redraw: the prize is unawarded (draw.forfeited). For a host
     * whose terms say an unclaimed prize isn't redrawn.
     */
    public function forfeit(Winner $winner, string $reason, string $by = '', string $approvedBy = ''): Winner
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new VerityException('Give a reason for the forfeit (at least 5 characters).');
        }

        return DB::transaction(function () use ($winner, $reason, $by, $approvedBy) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($winner->competition_id);
            $winner = Winner::query()->with('entry')->lockForUpdate()->findOrFail($winner->id)->setRelation('competition', $competition);
            if ($why = self::blocker($winner)) {
                throw new VerityException($why.'.');
            }

            return $this->forfeitInside($competition, $winner, trim($reason), $by, $approvedBy);
        });
    }

    private function forfeitInside(Competition $competition, Winner $winner, string $reason, string $by, string $approvedBy): Winner
    {
        $winner->update(['status' => 'forfeited']);
        AuditLog::record('draw.forfeited', [
            'competition' => $competition->ref,
            'winning_ticket' => (int) $winner->entry->number,
            'reason' => $reason,
            'amount_pence' => (int) $winner->prize_value_pence,
            'by' => $by,
            'approved_by' => $approvedBy,
        ], $competition);
        DB::afterCommit(fn () => event(new PrizeForfeited($winner, $reason)));

        return $winner;
    }

    /** Run every scheduled redraw whose round is out. Run by verity:process-due; safe to repeat. */
    public function runDue(): int
    {
        $n = 0;
        $failed = [];
        foreach (Redraw::query()->where('status', 'scheduled')->orderBy('id')->get() as $r) {
            try {
                if ($this->run($r)->isDone()) {
                    $n++;
                }
            } catch (BeaconNotReady) {
                // not out yet: next minute
            } catch (\Throwable $e) {
                report($e);
                $failed["redraw {$r->number} of competition {$r->competition_id}"] = $e->getMessage();
            }
        }
        Alerts::track('redraw-run', $failed, 'A scheduled redraw could not run', 'All clear: scheduled redraws are running again');

        return $n;
    }

    /**
     * Draw a scheduled redraw's replacement, once its round is out. Exactly once: under a lock on the
     * schedule, and only while it's still scheduled.
     *
     * @throws BeaconNotReady
     */
    public function run(Redraw $r): Redraw
    {
        if ($r->isDone()) {
            return $r;
        }
        $competition = Competition::query()->findOrFail($r->competition_id);
        DrawService::makeRoom($competition);
        $beacon = $this->beacon($r);

        return DB::transaction(function () use ($r, $beacon) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($r->competition_id);
            $r = Redraw::query()->lockForUpdate()->findOrFail($r->id);
            if ($r->isDone()) {
                return $r; // run by another process meanwhile
            }
            $entries = app(DrawService::class)->entries($competition);
            $pick = RedrawR2::run($competition->ref, (string) $competition->draw_seed, (int) $r->number, (string) $r->forfeit_hash, $entries, self::won($competition), $beacon['randomness']);
            if ($pick['eligible_hash'] !== $r->eligible_hash || $pick['eligible_count'] !== (int) $r->eligible_count) {
                throw new VerityException('The eligible list changed since the redraw was scheduled — refusing to redraw.');
            }
            $old = Winner::query()->findOrFail($r->forfeited_winner_id);
            $entry = Entry::query()->with('group')->where('competition_id', $competition->id)->where('number', $pick['ticket'])->firstOrFail();
            $new = Winner::create([
                'competition_id' => $competition->id,
                'entry_id' => $entry->id,
                'type' => 'main',
                'position' => (int) $r->position,
                'redraw_id' => $r->id,
                'prize_name' => $old->prize_name,
                'prize_value_pence' => (int) $old->prize_value_pence,
                'owner_ref' => $entry->group->owner_ref,
            ]);
            $late = $r->beacon_round ? now()->getTimestamp() - Drand::roundTime((int) $r->beacon_round) : 0;
            $late = $late > DrawService::LATE_CLOSE_SECONDS ? $late : null;
            $r->update([
                'status' => 'done',
                'beacon_randomness' => $beacon['randomness'],
                'beacon_signature' => $beacon['signature'],
                'redraw_seed' => $pick['redraw_seed'],
                'pick_index' => $pick['index'],
                'winning_ticket' => $pick['ticket'],
                'winner_id' => $new->id,
                'drawn_at' => now(),
                'ran_late_seconds' => $late,
            ]);
            AuditLog::record('draw.redrawn', [
                'competition' => $competition->ref,
                'redraw' => (int) $r->number,
                'protocol' => RedrawR2::PROTOCOL,
                'schedule_seq' => (int) $r->schedule_seq,
                'beacon_source' => $beacon['source'],
                'beacon_round' => $r->beacon_round === null ? null : (int) $r->beacon_round,
                'beacon_randomness' => $beacon['randomness'],
                'beacon_signature' => $beacon['signature'],
                'redraw_seed' => $pick['redraw_seed'],
                'eligible_count' => $pick['eligible_count'],
                'index' => $pick['index'],
                'position' => (int) $r->position,
                'forfeited_ticket' => (int) $r->forfeited_ticket,
                'winning_ticket' => $pick['ticket'],
            ] + ($late !== null ? ['ran_late_seconds' => $late] : []) + CodeFingerprint::current(), $competition);
            DB::afterCommit(fn () => event(new WinnerDrawn($new, true)));

            return $r;
        });
    }

    /**
     * The committed randomness for a scheduled redraw: its drand round, BLS-verified, once published;
     * or the demo randomness made at the schedule.
     *
     * @return array{source:string, randomness:string, signature:?string}
     *
     * @throws BeaconNotReady
     */
    private function beacon(Redraw $r): array
    {
        if ($r->beacon_source === 'drand-quicknet' && $r->beacon_round) {
            $wait = Drand::roundTime((int) $r->beacon_round) - now()->getTimestamp();
            if ($wait > 0) {
                throw new BeaconNotReady($wait);
            }
            $b = $this->beacon->fetchVerified((int) $r->beacon_round);

            return ['source' => $b['source'], 'randomness' => $b['randomness'], 'signature' => $b['signature']];
        }
        if ($r->beacon_source === 'local-demo' && $r->beacon_randomness) {
            Beacon::assertAllowed();

            return ['source' => 'local-demo', 'randomness' => (string) $r->beacon_randomness, 'signature' => null];
        }

        throw new VerityException('No beacon round was committed for this redraw.');
    }
}
