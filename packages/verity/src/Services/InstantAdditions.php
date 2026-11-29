<?php

namespace RaffleLabs\Verity\Services;

use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Entry;
use RaffleLabs\Verity\Models\InstantAddition;
use RaffleLabs\Verity\Models\InstantPrize;
use RaffleLabs\Verity\Models\InstantTicket;
use RaffleLabs\Verity\Support\InstantAdditionTable as Engine;

/**
 * Extra instant prizes for a live competition (spec §17, VERITY-ADD-1). Only ever adds: the original table,
 * its prizes and every ticket already sold are untouched (the guards refuse anything else).
 *
 *  1. commit(): with the competition locked (the lock every ticket issue takes), fixes the excluded numbers
 *     (every ticket issued and every winning number so far), the prize list and a drand round still in the
 *     future, and puts them on the audit chain (instant.prizes_committed). Committed before anyone can know
 *     the round's randomness, so the result can't be chosen by retrying.
 *  2. seal(): once the round is out (BLS-verified), with the competition locked again: the numbers issued
 *     since the commit (the window) are left out, the table is derived (Engine\InstantAdditions), written,
 *     and put on the chain (instant.prizes_added). From then on a ticket issued on an added number wins it
 *     like any other instant prize (EntryAllocator links it, InstantWins::play reveals it).
 *
 * Sales carry on between the two: nobody's ticket waits. Safe to repeat: seal() on a sealed addition does
 * nothing, and verity:process-due seals any committed addition whose round is out.
 */
final class InstantAdditions
{
    public const COMMITTED = 'committed';

    public const SEALED = 'sealed';

    public const ABANDONED = 'abandoned';

    public function __construct(private Beacon $beacon) {}

    /**
     * Commit and, waiting up to $waitSeconds for the round, seal. Returns the addition (sealed, or still committed
     * if the round wasn't out in time: verity:process-due seals it).
     *
     * @param  array<int, array<string, mixed>>  $prizes  name, quantity, value_pence (meta optional), biggest first
     */
    public function add(Competition $competition, array $prizes, string $reason, string $by = '', int $waitSeconds = 30): InstantAddition
    {
        $addition = $this->commit($competition, $prizes, $reason, $by);
        $deadline = microtime(true) + $waitSeconds;
        while (true) {
            try {
                return $this->seal($addition);
            } catch (BeaconNotReady $e) {
                if (microtime(true) + 1 > $deadline) {
                    return $addition->fresh() ?? $addition;
                }
                usleep((int) (min(max($e->secondsToWait, 1), 3) * 1e6));
            }
        }
    }

    /** @param array<int, array<string, mixed>> $prizes */
    public function commit(Competition $competition, array $prizes, string $reason, string $by = ''): InstantAddition
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 300) {
            throw new VerityException('Adding prizes needs a public reason (10 to 300 characters).');
        }
        $clean = [];
        foreach (array_values($prizes) as $p) {
            $name = trim((string) ($p['name'] ?? ''));
            $qty = (int) ($p['quantity'] ?? 0);
            $value = (int) ($p['value_pence'] ?? 0);
            if ($name === '' || mb_strlen($name) > 120 || $qty < 1 || $value < 0) {
                throw new VerityException('Every added prize needs a name and a quantity of at least 1.');
            }
            $clean[] = ['name' => $name, 'quantity' => $qty, 'value_pence' => $value, 'meta' => $p['meta'] ?? null];
        }
        if (! $clean) {
            throw new VerityException('No prizes to add.');
        }
        $latest = $this->beacon->latestPublished();

        return DB::transaction(function () use ($competition, $clean, $reason, $by, $latest) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if (! in_array($competition->status, ['live', 'paused'], true) || ($competition->closes_at && $competition->closes_at->isPast())) {
                throw new VerityException('Prizes can only be added to a competition that is still on sale.');
            }
            if ($competition->instant_table_hash === null) {
                throw new VerityException('Prizes can only be added to a competition published with instant wins.');
            }
            if (InstantAddition::query()->where('competition_id', $competition->id)->where('status', self::COMMITTED)->exists()) {
                throw new VerityException('Prizes are already being added to this competition: wait for them to be sealed.');
            }
            $number = (int) InstantAddition::query()->where('competition_id', $competition->id)->max('number') + 1;
            $excluded = self::taken($competition);
            $k = array_sum(array_column($clean, 'quantity'));
            if ($k > (int) $competition->max_tickets - count($excluded)) {
                throw new VerityException('Only '.((int) $competition->max_tickets - count($excluded)).' ticket numbers are free for '.$k.' prizes.');
            }
            $beacon = $this->beacon->commitNow($competition, $latest);
            $listed = [];
            foreach ($clean as $i => $p) {
                $listed[] = ['key' => 'a'.$number.'p'.($i + 1), 'name' => $p['name'], 'quantity' => $p['quantity'], 'value_pence' => $p['value_pence']] + ($p['meta'] !== null ? ['meta' => $p['meta']] : []);
            }
            $addition = InstantAddition::query()->create([
                'competition_id' => $competition->id, 'number' => $number, 'status' => self::COMMITTED, 'reason' => $reason,
                'committed_by' => $by !== '' ? mb_substr($by, 0, 120) : null, 'committed_at' => now(), 'prizes' => $listed,
                'max_tickets' => (int) $competition->max_tickets, 'excluded_numbers' => implode(',', $excluded), 'excluded_count' => count($excluded),
                'excluded_hash' => Engine::listHash($excluded), 'beacon_source' => $beacon['source'], 'beacon_round' => $beacon['round'],
                'drand_latest_round' => $beacon['latest'], 'beacon_randomness' => $beacon['source'] === 'local-demo' ? $beacon['randomness'] : null,
            ]);
            AuditLog::record('instant.prizes_committed', [
                'competition' => $competition->ref, 'addition' => $number, 'reason' => $reason, 'spec' => Engine::SPEC,
                'prizes' => array_map(fn ($p) => ['key' => $p['key'], 'name' => $p['name'], 'quantity' => $p['quantity'], 'value_pence' => $p['value_pence']], $listed),
                'max_tickets' => (int) $competition->max_tickets, 'excluded_count' => count($excluded), 'excluded_hash' => $addition->excluded_hash,
                'beacon_source' => $beacon['source'], 'beacon_round' => $beacon['round'], 'drand_latest_round' => $beacon['latest'],
            ], $competition);

            return $addition;
        });
    }

    /**
     * @throws BeaconNotReady when the committed round isn't out yet
     */
    public function seal(InstantAddition $addition): InstantAddition
    {
        $addition = $addition->fresh() ?? $addition;
        if ($addition->status !== self::COMMITTED) {
            return $addition;
        }
        $randomness = $addition->beacon_randomness;
        $signature = null;
        if ($addition->beacon_source === 'drand-quicknet') {
            $wait = Drand::roundTime((int) $addition->beacon_round) - now()->getTimestamp();
            if ($wait > 0) {
                throw new BeaconNotReady($wait);
            }
            $b = $this->beacon->fetchVerified((int) $addition->beacon_round);
            [$randomness, $signature] = [$b['randomness'], $b['signature']];
        }
        if (! is_string($randomness)) {
            throw new VerityException('No randomness for this addition.');
        }

        return DB::transaction(function () use ($addition, $randomness, $signature) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($addition->competition_id);
            $addition = InstantAddition::query()->lockForUpdate()->findOrFail($addition->id);
            if ($addition->status !== self::COMMITTED) {
                return $addition;
            }
            if (! in_array($competition->status, ['live', 'paused'], true) || ($competition->closes_at && $competition->closes_at->isPast())) {
                // Closed (or past its closing time) before the round came out: nothing is added, and the chain says so.
                $addition->forceFill(['status' => self::ABANDONED, 'sealed_at' => now()])->save();
                AuditLog::record('instant.prizes_abandoned', ['competition' => $competition->ref, 'addition' => (int) $addition->number,
                    'reason' => 'The competition closed before the round was out.'], $competition);

                return $addition;
            }
            $excluded = $addition->excluded();
            $taken = array_fill_keys($excluded, true);
            $window = array_values(array_filter(self::issued($competition), fn ($n) => ! isset($taken[$n])));
            $table = Engine::table($randomness, $competition->ref, (int) $addition->number, (int) $addition->max_tickets, $excluded, $window,
                array_map(fn ($p) => ['key' => $p['key'], 'quantity' => (int) $p['quantity']], $addition->prizes));
            $ids = [];
            foreach ($addition->prizes as $i => $p) {
                $ids[$p['key']] = InstantPrize::query()->create([
                    'competition_id' => $competition->id, 'addition_id' => $addition->id, 'key' => $p['key'], 'name' => $p['name'],
                    'value_pence' => (int) $p['value_pence'], 'quantity' => (int) $p['quantity'], 'sort' => 1000 * (int) $addition->number + $i, 'meta' => $p['meta'] ?? null,
                ])->id;
            }
            foreach ($table as $row) {
                InstantTicket::query()->create(['competition_id' => $competition->id, 'addition_id' => $addition->id,
                    'instant_prize_id' => $ids[$row['prize']], 'ticket_number' => $row['ticket'], 'slot' => $row['slot']]);
            }
            if (Entry::query()->where('competition_id', $competition->id)->whereIn('number', array_column($table, 'ticket'))->exists()) {
                throw new VerityException('An added prize landed on an issued ticket: nothing was added.'); // never: the guards refuse it too
            }
            $tableHash = Engine::tableHash($competition->ref, (int) $addition->number, (int) $addition->max_tickets, $table);
            $addition->forceFill(['status' => self::SEALED, 'beacon_randomness' => $randomness, 'beacon_signature' => $signature,
                'window_numbers' => implode(',', $window), 'window_count' => count($window), 'window_hash' => Engine::listHash($window),
                'table_hash' => $tableHash, 'sealed_at' => now()])->save();
            AuditLog::record('instant.prizes_added', [
                'competition' => $competition->ref, 'addition' => (int) $addition->number, 'beacon_round' => $addition->beacon_round,
                'beacon_randomness' => $randomness, 'window_count' => count($window), 'window_hash' => $addition->window_hash,
                'tickets' => count($table), 'table_hash' => $tableHash,
            ], $competition);

            return $addition;
        });
    }

    /** Seal every committed addition whose round is out (verity:process-due). @return int how many were sealed or abandoned */
    public function sealDue(): int
    {
        $n = 0;
        foreach (InstantAddition::query()->where('status', self::COMMITTED)->get() as $a) {
            try {
                if ($this->seal($a)->status !== self::COMMITTED) {
                    $n++;
                }
            } catch (BeaconNotReady) {
                // not yet
            }
        }

        return $n;
    }

    /** @return list<int> every number issued in the competition, ascending */
    public static function issued(Competition $c): array
    {
        return Entry::query()->where('competition_id', $c->id)->orderBy('number')->pluck('number')->map(fn ($n) => (int) $n)->unique()->values()->all();
    }

    /** @return list<int> every issued number and every winning number (original and added), ascending */
    public static function taken(Competition $c): array
    {
        $all = array_merge(self::issued($c), DB::table('verity_instant_tickets')->where('competition_id', $c->id)->pluck('ticket_number')->map(fn ($n) => (int) $n)->all());
        $all = array_values(array_unique($all));
        sort($all);

        return $all;
    }
}
