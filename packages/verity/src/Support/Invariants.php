<?php

namespace RaffleLabs\Verity\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Engine\RedrawR2;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Hunt;
use RaffleLabs\Verity\Models\InstantAddition;
use RaffleLabs\Verity\Models\Redraw;
use RaffleLabs\Verity\Services\Alerts;
use RaffleLabs\Verity\Services\AuditLog;
use RaffleLabs\Verity\Services\DrawService;
use RaffleLabs\Verity\Tenancy\Tenancy;
use Throwable;

/**
 * Whole-database consistency checks over the engine's own tables (verity:invariants, nightly). Each is
 * a rule the engine keeps on its own; a failure means a bug or a hand-made change has left the
 * entries or a result out of step. Read-only. The host's own books (payments, refunds, credit) are
 * its own to check.
 *
 * Every row: name, label, ok, failures (how many things are wrong) and detail (the first few).
 */
final class Invariants
{
    public const CACHE_KEY = 'verity.invariants';

    private const EXAMPLES = 10;

    /** name => label, in the order they run. */
    public const CHECKS = [
        'ticket_numbers' => 'Ticket numbers are unique in each competition, and labelled entries follow their spec',
        'entry_counts' => 'Entry counts match the entries',
        'instant_tables' => 'Instant-win tables match their published hashes',
        'instant_additions' => 'Added instant prizes re-derive from their drand round, and none is left half-added',
        'draws_reverify' => 'Every drawn competition re-verifies',
        'draws_committed' => 'Every close and draw is the one recorded on the audit chain',
        'audit_chain' => 'The audit chain is intact, and entry groups still match it',
        'carry_overs' => 'Competitions below their minimum carried every entry, once, into their next round',
        'hunts' => 'Every hunt seed matches its commitment and every pick is the prize the map puts behind its number',
    ];

    /**
     * @param  array<int, string>|null  $only
     * @return array<int, array{name:string, label:string, ok:bool, failures:int, detail:string}>
     */
    public static function run(?array $only = null, bool $checkBls = false): array
    {
        $rows = [];
        foreach (self::CHECKS as $name => $label) {
            if ($only && ! in_array($name, $only, true)) {
                continue;
            }
            try {
                $bad = match ($name) {
                    'ticket_numbers' => self::ticket_numbers(),
                    'entry_counts' => self::entry_counts(),
                    'instant_tables' => self::instant_tables(),
                    'instant_additions' => self::instant_additions(),
                    'draws_reverify' => self::draws_reverify($checkBls),
                    'draws_committed' => self::draws_committed(),
                    'audit_chain' => self::audit_chain(),
                    'carry_overs' => self::carry_overs(),
                    'hunts' => self::hunts(),
                };
            } catch (Throwable $e) {
                report($e);
                $bad = ['Couldn\'t run this check: '.mb_strimwidth($e->getMessage(), 0, 300, '…')];
            }
            $rows[] = [
                'name' => $name, 'label' => $label, 'ok' => $bad === [], 'failures' => count($bad),
                'detail' => implode('; ', array_slice($bad, 0, self::EXAMPLES)).(count($bad) > self::EXAMPLES ? '; and '.(count($bad) - self::EXAMPLES).' more' : ''),
            ];
        }

        return $rows;
    }

    /**
     * The nightly run: checked, recorded on the audit chain (check.run), cached and alerted on failure.
     *
     * @return array<int, array{name:string, label:string, ok:bool, failures:int, detail:string}>
     */
    public static function runAndRecord(bool $checkBls = false): array
    {
        $started = microtime(true);
        $rows = self::run(null, $checkBls);
        $failing = array_values(array_filter($rows, fn ($r) => ! $r['ok']));
        AuditLog::record('check.run', [
            'check' => 'invariants', 'ok' => $failing === [], 'checks' => count($rows),
            'failing' => implode(', ', array_column($failing, 'name')),
            'detail' => mb_substr(implode(' | ', array_map(fn ($r) => "{$r['name']}: {$r['detail']}", $failing)), 0, 1000),
        ]);
        Cache::forever(Tenancy::cacheKey(self::CACHE_KEY), ['rows' => $rows, 'at' => now()->toIso8601String(), 'seconds' => round(microtime(true) - $started, 1)]);
        Alerts::track('invariants', collect($failing)->mapWithKeys(fn ($r) => [$r['label'] => $r['detail']])->all(),
            'Database invariant check FAILED', 'All clear: the database invariant checks pass again');

        return $rows;
    }

    /** @return array<int, string> spec §18: the sealed seed still opens its commitment, and every pick follows the map */
    private static function hunts(): array
    {
        if (! Schema::hasTable('verity_hunts')) {
            return [];
        }
        $bad = [];
        foreach (Hunt::query()->with('competition')->get() as $h) {
            $ref = (string) $h->competition?->ref;
            if (HuntMap::commitment($h->hunt_seed) !== $h->commitment || ($h->revealed_seed !== null && $h->revealed_seed !== $h->hunt_seed)) {
                $bad[] = "{$ref}: the hunt seed doesn't match its commitment";

                continue;
            }
            if (HuntMap::prizesHash($ref, $h->symbol_key, $h->prizes) !== $h->prizes_hash || count($h->prizes) !== $h->size) {
                $bad[] = "{$ref}: the hunt prize list doesn't match its fingerprint";
            }
            $map = HuntMap::map($h->hunt_seed, $ref, $h->size);
            foreach ($h->picks()->get() as $p) {
                if (($map[$p->number - 1] ?? null) !== $p->prize) {
                    $bad[] = "{$ref}: hunt number {$p->number} is recorded as prize {$p->prize}, the map says ".($map[$p->number - 1] ?? '?');
                }
            }
        }

        return $bad;
    }

    /** @return array<int, string> */
    private static function ticket_numbers(): array
    {
        $bad = [];
        foreach (DB::table('verity_entries as e')->join('verity_competitions as c', 'c.id', '=', 'e.competition_id')
            ->groupBy('e.competition_id', 'c.ref', 'e.number')->havingRaw('COUNT(*) > 1')
            ->limit(self::EXAMPLES * 10)->get(['c.ref', 'e.number', DB::raw('COUNT(*) as n')]) as $r) {
            $bad[] = "{$r->ref} ticket #{$r->number} is held {$r->n} times";
        }
        foreach (DB::table('verity_entries as e')->join('verity_competitions as c', 'c.id', '=', 'e.competition_id')
            ->where(fn ($q) => $q->where('e.number', '<', 1)->orWhereColumn('e.number', '>', 'c.max_tickets'))
            ->limit(self::EXAMPLES * 10)->get(['c.ref', 'e.number']) as $r) {
            $bad[] = "{$r->ref} ticket #{$r->number} is outside 1 to the ticket count";
        }
        // VERITY-1/2: one entry per label per competition.
        foreach (DB::table('verity_entries as e')->join('verity_competitions as c', 'c.id', '=', 'e.competition_id')
            ->whereNotNull('e.label')->where('c.spec', '<>', 'VERITY-3')
            ->groupBy('e.competition_id', 'c.ref', 'e.label')->havingRaw('COUNT(*) > 1')
            ->limit(self::EXAMPLES * 10)->get(['c.ref', DB::raw('COUNT(*) as n')]) as $r) {
            $bad[] = "{$r->ref}: a ticket label is entered {$r->n} times";
        }
        // VERITY-3: a label's entries are #1 … #n, each number once.
        foreach (DB::table('verity_entries as e')->join('verity_competitions as c', 'c.id', '=', 'e.competition_id')
            ->whereNotNull('e.label')->where('c.spec', 'VERITY-3')
            ->groupBy('e.competition_id', 'c.ref', 'e.label')
            ->havingRaw('COUNT(*) <> COUNT(DISTINCT e.label_seq) OR MAX(e.label_seq) < COUNT(*)')
            ->limit(self::EXAMPLES * 10)->get(['c.ref']) as $r) {
            $bad[] = "{$r->ref}: a ticket label's entries aren't numbered once each";
        }

        return $bad;
    }

    /** @return array<int, string> */
    private static function entry_counts(): array
    {
        $bad = [];
        // tickets_sold counts every entry ever allocated (it never goes down): the sum of the groups' quantities.
        $groups = DB::table('verity_entry_groups')->selectRaw('competition_id, SUM(quantity) as q')->groupBy('competition_id');
        foreach (DB::table('verity_competitions as c')->leftJoinSub($groups, 'g', 'g.competition_id', '=', 'c.id')
            ->whereRaw('c.tickets_sold <> COALESCE(g.q, 0)')->limit(self::EXAMPLES * 10)->get(['c.ref', 'c.tickets_sold', DB::raw('COALESCE(g.q, 0) as q')]) as $r) {
            $bad[] = "{$r->ref}: tickets_sold is {$r->tickets_sold} but its entry groups add up to {$r->q}";
        }
        foreach (DB::table('verity_competitions')->whereColumn('tickets_sold', '>', 'max_tickets')->limit(self::EXAMPLES * 10)->get(['ref', 'tickets_sold', 'max_tickets']) as $r) {
            $bad[] = "{$r->ref}: {$r->tickets_sold} sold of {$r->max_tickets}";
        }
        // A group's entries are its quantity, unless withdrawn (none left).
        $entries = DB::table('verity_entries')->selectRaw('entry_group_id, COUNT(*) as n')->groupBy('entry_group_id');
        foreach (DB::table('verity_entry_groups as g')->leftJoinSub($entries, 'e', 'e.entry_group_id', '=', 'g.id')
            ->whereRaw('COALESCE(e.n, 0) <> CASE WHEN g.withdrawn_at IS NULL THEN g.quantity ELSE 0 END')
            ->limit(self::EXAMPLES * 10)->get(['g.reference', 'g.quantity', DB::raw('COALESCE(e.n, 0) as n')]) as $r) {
            $bad[] = "{$r->reference}: {$r->quantity} entries allocated, {$r->n} held";
        }
        // Frozen at close: the entry list hashed then is the entry list now.
        $tickets = DB::table('verity_entries')->selectRaw('competition_id, COUNT(*) as n')->groupBy('competition_id');
        foreach (DB::table('verity_competitions as c')->leftJoinSub($tickets, 't', 't.competition_id', '=', 'c.id')
            ->whereIn('c.status', ['closed', 'drawn', 'carried'])->whereRaw('COALESCE(c.entries_count, -1) <> COALESCE(t.n, 0)')
            ->limit(self::EXAMPLES * 10)->get(['c.ref', 'c.entries_count', DB::raw('COALESCE(t.n, 0) as n')]) as $r) {
            $bad[] = "{$r->ref}: closed with ".($r->entries_count ?? 'no')." entries, has {$r->n} now";
        }
        foreach (DB::table('verity_competitions as c')->joinSub($tickets, 't', 't.competition_id', '=', 'c.id')->where('c.status', 'void')
            ->limit(self::EXAMPLES * 10)->get(['c.ref', 't.n']) as $r) {
            $bad[] = "{$r->ref} is void (no entries) but has {$r->n}";
        }

        return $bad;
    }

    /**
     * Spec §17: every sealed addition's table re-derives from its round, excluded numbers and window, matches its hash, and
     * sits on numbers that were not issued before it was sealed; a committed addition is sealed within 10 minutes.
     *
     * @return array<int, string>
     */
    private static function instant_additions(): array
    {
        if (! Schema::hasTable('verity_instant_additions')) {
            return [];
        }
        $bad = [];
        foreach (InstantAddition::query()->with('competition')->orderBy('id')->get() as $a) {
            $ref = (string) $a->competition?->ref;
            if ($a->status === 'committed') {
                if ($a->committed_at && $a->committed_at->lt(now()->subMinutes(10))) {
                    $bad[] = "{$ref}: prize addition {$a->number} committed {$a->committed_at->diffForHumans()} and not sealed";
                }

                continue;
            }
            if ($a->status !== 'sealed') {
                continue;
            }
            $stored = $a->tickets()->join('verity_instant_prizes as p', 'p.id', '=', 'verity_instant_tickets.instant_prize_id')
                ->orderBy('verity_instant_tickets.slot')->get(['verity_instant_tickets.ticket_number', 'p.key'])
                ->map(fn ($r) => ['ticket' => (int) $r->ticket_number, 'prize' => (string) $r->key])->values()->all();
            $derived = array_map(fn ($r) => ['ticket' => $r['ticket'], 'prize' => $r['prize']],
                InstantAdditionTable::table((string) $a->beacon_randomness, $ref, (int) $a->number, (int) $a->max_tickets, $a->excluded(), $a->window(),
                    array_map(fn ($p) => ['key' => $p['key'], 'quantity' => (int) $p['quantity']], $a->prizes)));
            if ($stored !== $derived || ! hash_equals((string) $a->table_hash, InstantAdditionTable::tableHash($ref, (int) $a->number, (int) $a->max_tickets, $stored))) {
                $bad[] = "{$ref}: prize addition {$a->number} doesn't re-derive from its round";
            }
            if (! hash_equals((string) $a->excluded_hash, InstantAdditionTable::listHash($a->excluded()))) {
                $bad[] = "{$ref}: prize addition {$a->number}'s excluded numbers don't match their hash";
            }
            $early = DB::table('verity_entries')->join('verity_entry_groups as g', 'g.id', '=', 'verity_entries.entry_group_id')
                ->where('verity_entries.competition_id', $a->competition_id)->whereIn('verity_entries.number', array_column($stored, 'ticket'))
                ->where('g.created_at', '<', $a->sealed_at)->count();
            if ($early) {
                $bad[] = "{$ref}: prize addition {$a->number} has {$early} number(s) issued before it was sealed";
            }
        }

        return $bad;
    }

    /** @return array<int, string> */
    private static function instant_tables(): array
    {
        $bad = [];
        Competition::query()->whereNotNull('instant_table_hash')->where('status', '<>', 'draft')
            ->chunkById(200, function ($cs) use (&$bad) {
                foreach ($cs as $c) {
                    if (! hash_equals((string) $c->instant_table_hash, DrawReverify::storedTableHash($c))) {
                        $bad[] = "{$c->ref}: the stored instant-win table doesn't match the hash published at launch";
                    }
                }
            });
        foreach (DB::table('verity_competitions')->whereNull('instant_table_hash')->where('status', '<>', 'draft')
            ->whereExists(fn ($q) => $q->from('verity_instant_tickets')->whereColumn('verity_instant_tickets.competition_id', 'verity_competitions.id')
                ->when(Schema::hasColumn('verity_instant_tickets', 'addition_id'), fn ($q) => $q->whereNull('verity_instant_tickets.addition_id')))
            ->limit(self::EXAMPLES * 10)->pluck('ref') as $ref) {
            $bad[] = "{$ref} has instant wins but no published table hash";
        }

        return $bad;
    }

    /** @return array<int, string> */
    private static function draws_reverify(bool $checkBls): array
    {
        $bad = [];
        Competition::query()->where('status', 'drawn')->chunkById(50, function ($cs) use (&$bad, $checkBls) {
            foreach ($cs as $c) {
                foreach (DrawReverify::problems($c, $checkBls) as $why) {
                    $bad[] = "{$c->ref}: {$why}";
                }
            }
        });
        // The seed is hidden until the draw.
        foreach (DB::table('verity_competitions')->where('status', '<>', 'drawn')->whereNotNull('revealed_seed')->limit(self::EXAMPLES * 10)->pluck('ref') as $ref) {
            $bad[] = "{$ref}: the seed was revealed before the draw";
        }
        // A drawn end draw has its winners recorded (one per position); an R2 replacement takes a forfeited place.
        $winners = DB::table('verity_winners')->selectRaw('competition_id, COUNT(*) as n')->where('type', 'main')->whereNull('redraw_id')->groupBy('competition_id');
        foreach (DB::table('verity_competitions as c')->leftJoinSub($winners, 'w', 'w.competition_id', '=', 'c.id')->where('c.status', 'drawn')
            ->whereRaw('COALESCE(w.n, 0) <> c.winner_count')->limit(self::EXAMPLES * 10)->get(['c.ref', 'c.winner_count', DB::raw('COALESCE(w.n, 0) as n')]) as $r) {
            $bad[] = "{$r->ref}: {$r->winner_count} winners drawn, {$r->n} recorded";
        }
        // Instant wins are recorded for revealed winning entries only, and for their owner.
        foreach (DB::table('verity_winners as w')->join('verity_entries as e', 'e.id', '=', 'w.entry_id')->join('verity_entry_groups as g', 'g.id', '=', 'e.entry_group_id')
            ->where('w.type', 'instant')->where(fn ($q) => $q->whereNull('e.revealed_at')->orWhereNull('e.instant_ticket_id')->orWhereColumn('w.owner_ref', '<>', 'g.owner_ref'))
            ->limit(self::EXAMPLES * 10)->pluck('w.id') as $id) {
            $bad[] = "instant win {$id} is on an entry that hasn't revealed a win for that owner";
        }
        // Every win's owner is its entry's owner.
        foreach (DB::table('verity_winners as w')->join('verity_entries as e', 'e.id', '=', 'w.entry_id')->join('verity_entry_groups as g', 'g.id', '=', 'e.entry_group_id')
            ->where('w.type', 'main')->whereColumn('w.owner_ref', '<>', 'g.owner_ref')->limit(self::EXAMPLES * 10)->pluck('w.id') as $id) {
            $bad[] = "winner {$id} isn't recorded for its entry's owner";
        }

        return $bad;
    }

    /**
     * Closes and draws as the audit chain recorded them: a competition marked closed by hand has no
     * matching competition.closed (or one whose drand round was already public), and a draw given an
     * extra winner by hand has more places than draw.completed. Each R2 redraw is a redraws row matching
     * its draw.redrawn, and its replacement is the only winner tied to it.
     *
     * @return array<int, string>
     */
    private static function draws_committed(): array
    {
        $bad = [];
        $since = DB::table('verity_markers')->where('key', 'redraw_r2_since')->value('value');
        Competition::query()->whereIn('status', ['closed', 'drawn'])->chunkById(200, function ($cs) use (&$bad, $since) {
            $events = AuditEvent::query()->whereIn('competition_id', $cs->pluck('id'))
                ->whereIn('type', ['competition.closed', 'draw.completed', 'draw.redrawn'])->orderBy('seq')->get()->groupBy('competition_id');
            foreach ($cs as $c) {
                $mine = $events->get($c->id, collect());
                $closed = $mine->where('type', 'competition.closed')->last();
                if ($why = DrawService::closeProblem($c, $closed)) {
                    $bad[] = "{$c->ref}: {$why}";

                    continue;
                }
                // A late close is on the chain with how late (G-11); a closing time moved afterwards would hide it (G-12).
                if (isset($closed->payload['closed_late_seconds']) && (int) $closed->payload['closed_late_seconds'] !== DrawService::closedLateSeconds($c)) {
                    $bad[] = "{$c->ref}: the audit chain says it closed {$closed->payload['closed_late_seconds']} seconds late, but its closing time now says otherwise";
                }
                if ($c->status !== 'drawn' || (int) $c->winner_count === 0) {
                    continue;
                }
                $drawn = $mine->where('type', 'draw.completed')->last();
                $r1 = $mine->where('type', 'draw.redrawn')->filter(fn ($e) => ! isset($e->payload['protocol']));
                if ($since && $r1->contains(fn ($e) => (string) $e->occurred_at >= $since)) {
                    $bad[] = "{$c->ref}: a redraw after {$since} wasn't made under protocol R2";
                }
                $places = $drawn ? count((array) ($drawn->payload['winning_tickets'] ?? [])) + $r1->count() : 0;
                if (! $drawn || ($drawn->payload['draw_seed'] ?? null) !== $c->draw_seed || $places !== (int) $c->winner_count) {
                    $bad[] = "{$c->ref}: {$c->winner_count} winners, but the audit chain records {$places}";
                }
                $r2 = $mine->where('type', 'draw.redrawn')->filter(fn ($e) => ($e->payload['protocol'] ?? null) === RedrawR2::PROTOCOL)
                    ->mapWithKeys(fn ($e) => [(int) $e->payload['redraw'] => (int) $e->payload['winning_ticket']])->all();
                $rows = Redraw::query()->where('competition_id', $c->id)->where('protocol', RedrawR2::PROTOCOL)->where('status', 'done')
                    ->pluck('winning_ticket', 'number')->map(fn ($t) => (int) $t)->all();
                $tied = DB::table('verity_winners')->where('competition_id', $c->id)->whereNotNull('redraw_id')->count();
                ksort($r2);
                ksort($rows);
                if ($r2 !== $rows || $tied !== count($rows)) {
                    $bad[] = "{$c->ref}: its R2 redraws don't match their draw.redrawn records (".count($rows).' drawn, '.count($r2)." on the chain, {$tied} winners tied to one)";
                }
            }
        });

        return $bad;
    }

    /** @return array<int, string> */
    private static function audit_chain(): array
    {
        $bad = [];
        $r = AuditLog::verifyChain();
        if (! $r['valid']) {
            $bad[] = "the chain is broken at seq {$r['broken_at']}: {$r['reason']}";
        }
        foreach (OwnerHash::ownerMismatches() as $ref) {
            $bad[] = "{$ref} no longer belongs to the owner it was entered for";
        }
        foreach (OwnerHash::labelMismatches() as $ref) {
            $bad[] = "{$ref} no longer carries the ticket label it was entered with";
        }
        // Every group, and every entry in it, went through EntryAllocator::add(), which records order.paid with
        // its ticket numbers: a group or an entry written into the database by hand isn't on the chain.
        $numbers = [];
        AuditEvent::query()->where('type', 'order.paid')->select(['id', 'payload'])->each(function (AuditEvent $e) use (&$numbers) {
            $p = $e->payload;
            $numbers[(string) ($p['order'] ?? '')] = array_flip(array_map('intval', (array) ($p['tickets'] ?? [])));
        }, 2000);
        DB::table('verity_entry_groups')->orderBy('id')->select(['id', 'reference'])->chunk(2000, function ($groups) use (&$bad, $numbers) {
            foreach ($groups as $g) {
                if (! isset($numbers[$g->reference])) {
                    $bad[] = "{$g->reference} isn't on the audit chain (no order.paid)";
                }
            }
        });
        DB::table('verity_entries')->join('verity_entry_groups as g', 'g.id', '=', 'verity_entries.entry_group_id')->orderBy('verity_entries.id')
            ->select(['verity_entries.id', 'verity_entries.number', 'g.reference'])->chunk(5000, function ($entries) use (&$bad, $numbers) {
                foreach ($entries as $e) {
                    if (isset($numbers[$e->reference]) && ! isset($numbers[$e->reference][(int) $e->number])) {
                        $bad[] = "{$e->reference}: ticket #{$e->number} isn't one the group was given";
                    }
                }
            });

        return $bad;
    }

    /** @return array<int, string> */
    private static function carry_overs(): array
    {
        $bad = [];
        Competition::query()->where('status', 'carried')->chunkById(100, function ($cs) use (&$bad) {
            foreach ($cs as $c) {
                $p = AuditEvent::query()->where('competition_id', $c->id)->where('type', 'competition.carried')->orderByDesc('seq')->first()?->payload;
                if (! $p || ($p['entries_hash'] ?? null) !== $c->entries_hash || (int) ($p['entries_count'] ?? -1) !== (int) $c->entries_count) {
                    $bad[] = "{$c->ref} is carried over, but not as recorded on the audit chain";

                    continue;
                }
                if (! $c->min_entries || (int) $c->entries_count >= (int) $c->min_entries) {
                    $bad[] = "{$c->ref} reached its minimum but was carried over";
                }
                $to = $c->carried_into ? Competition::query()->find($c->carried_into) : null;
                if ($c->carry_done_at && (! $to || $to->ref !== ($p['carried_to'] ?? null) || (int) $to->ticket_price_pence !== (int) $c->ticket_price_pence
                    || $to->closes_at->lte($c->closes_at))) {
                    $bad[] = "{$c->ref} carried into a competition that isn't its next round at the same price";
                }
                if ($c->carry_done_at && $to) {
                    foreach (DrawReverify::carryProblems($to) as $why) {
                        $bad[] = "{$to->ref}: {$why}";
                    }
                }
            }
        });

        return array_values(array_unique($bad));
    }
}
