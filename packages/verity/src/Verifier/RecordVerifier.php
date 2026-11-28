<?php

namespace RaffleLabs\Verity\Verifier;

use RaffleLabs\Verity\Engine\AuditChain;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\RedrawR2;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityThree;
use RaffleLabs\Verity\Support\HuntMap;
use RaffleLabs\Verity\Support\InstantAdditionTable as AdditionEngine;

/**
 * Verifies one published verification record (spec §7) from the JSON alone, with the engine's pure
 * classes and nothing else: no database, no framework. The PHP counterpart of resources/js/verify-record.js
 * and verifiers/python (php verifiers/php/verify.php record.json).
 *
 * Fails closed: a check the record can't support is a failure. Each row: [status, check, detail], status
 * PASS | FAIL | WARN | SKIP | PENDING. A draw that didn't use drand can't be verified independently (WARN).
 */
final class RecordVerifier
{
    /** @var array<int, array{0:string, 1:string, 2:string}> */
    private array $rows = [];

    /**
     * @param  array<string, mixed>  $record  a verification record (optionally wrapped in {"data": …})
     * @param  array<string, array<string, mixed>>  $others  other records by ref (the competitions carried into this one)
     * @return array<int, array{0:string, 1:string, 2:string}>
     */
    public static function verify(array $record, bool $bls = true, array $others = []): array
    {
        $v = new self;
        $v->run($record['data'] ?? $record, $bls, $others);

        return $v->rows;
    }

    /** @param  array<int, array{0:string, 1:string, 2:string}>  $rows */
    public static function failed(array $rows): bool
    {
        return (bool) array_filter($rows, fn ($r) => $r[0] === 'FAIL');
    }

    private function add(string $status, string $check, string $detail = ''): void
    {
        $this->rows[] = [$status, $check, $detail];
    }

    private function check(bool $ok, string $check, string $detail = ''): bool
    {
        $this->add($ok ? 'PASS' : 'FAIL', $check, $detail);

        return $ok;
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, array<string, mixed>>  $others
     */
    private function run(array $d, bool $bls, array $others): void
    {
        $c = (array) ($d['competition'] ?? []);
        $vt = (array) ($d['verity'] ?? []);
        $ref = (string) ($c['ref'] ?? '');
        $spec = $vt['spec'] ?? null;
        if (! is_string($spec) || ! in_array($spec, Specs::ALL, true)) {
            $this->add('FAIL', 'spec', 'unknown or missing spec');

            return;
        }
        $this->add('PASS', 'spec', $spec);
        /** @var list<array<string, mixed>>|null $audit */
        $audit = is_array($d['audit'] ?? null) ? array_values($d['audit']) : null;
        if ($audit !== null) {
            $this->audit($audit, $vt, $spec);
        }
        $this->hunt($d, $ref, $audit);
        $this->allocation($d);
        $this->prizeFormulas($d, $audit);
        $this->prizeChoice($d, $audit);
        $this->boosts($d, $audit);
        $status = (string) ($c['status'] ?? '');
        if ($status === 'carried') {
            $this->carried($d, $ref, $spec);

            return;
        }
        if ($status === 'void') {
            $this->check(($d['winning_tickets'] ?? []) === [] && empty($d['entries']), 'void: nothing drawn', 'no entries, no winners');

            return;
        }
        if ($status !== 'drawn') {
            $this->add('PENDING', 'status', "{$status}: not drawn yet, the seed isn't public");

            return;
        }

        // 1. The seed against the commitment published at launch.
        $seed = (string) ($vt['revealed_seed'] ?? '');
        $okSeed = (bool) preg_match('/^[0-9a-f]{64}$/', $seed);
        if (! $this->check($okSeed && hash_equals((string) ($vt['commitment'] ?? ''), Verity::sha256($seed)), 'seed matches the commitment')) {
            return;
        }

        // 2. The instant-win table.
        $prizes = (array) ($d['instant_prizes'] ?? []);
        if ($prizes || ($vt['instant_table_hash'] ?? null)) {
            $max = (int) ($c['max_tickets'] ?? 0);
            try {
                $table = Specs::allocate($spec, $ref, $seed, $max, array_map(fn ($p) => ['prize' => (string) $p['prize'], 'quantity' => (int) $p['quantity']], $prizes));
                $hash = Specs::tableHash($spec, $ref, $table, $max);
                $rows = array_map(fn ($r) => [(int) $r['ticket'], (string) $r['prize']], (array) ($d['instant_table'] ?? []));
                $this->check($hash === ($vt['instant_table_hash'] ?? null) && $rows === array_map(fn ($r) => [$r['ticket'], $r['prize']], $table),
                    'instant-win table re-derived from the seed', count($table).' winning tickets');
            } catch (\Throwable $e) {
                $this->add('FAIL', 'instant-win table', $e->getMessage());
            }
        }

        // 3. The entry list.
        /** @var array<int, array{ticket:int, owner:string, origin?:string, from?:string}>|null $entries */
        $entries = $d['entries'] ?? null;
        if (! is_array($entries)) {
            $this->add('FAIL', 'entries', 'no entry list published');

            return;
        }
        try {
            $eh = Specs::entriesHash($spec, $ref, $entries);
        } catch (\Throwable $e) {
            $this->add('FAIL', 'entries', $e->getMessage());

            return;
        }
        $this->check($eh === ($vt['entries_hash'] ?? null) && count($entries) === (int) ($vt['entries_count'] ?? -1), 'entries hash', count($entries).' entries');
        if (Specs::hasOrigins($spec)) {
            $this->carriedIn($d, $ref, $entries, $others);
        }

        // 3b. Instant prizes added after launch (spec §17).
        $this->additions($d, $ref, $entries, (array) ($d['instant_table'] ?? []), $bls);

        $winnerCount = (int) ($vt['winner_count'] ?? 0);
        $endPrizes = (array) ($c['end_prizes'] ?? []);
        if ($winnerCount === 0) {
            $this->check($endPrizes === [] && ($d['winning_tickets'] ?? []) === [], 'no end draw', 'instant wins only');

            return;
        }

        // Spec §16.2: drawn outside Verity on a livestream, from the list Verity sealed.
        if (($vt['draw_method'] ?? 'verity') === 'external') {
            $this->external($d, $vt, $ref, $entries, $bls);

            return;
        }

        // 4. The beacon: drand, published after the close, BLS-verified.
        $source = (string) ($vt['beacon_source'] ?? '');
        $round = (int) ($vt['beacon_round'] ?? 0);
        $randomness = (string) ($vt['beacon_randomness'] ?? '');
        if ($source !== 'drand-quicknet') {
            $this->add('WARN', 'beacon source', "{$source}: not independently verifiable");
        } else {
            $closedAt = strtotime((string) ($vt['closed_at'] ?? '')) ?: PHP_INT_MAX;
            $this->check(Drand::roundTime($round) > $closedAt, 'drand round published after entries closed', "round {$round}");
            if ($vt['draw_now'] ?? false) {
                // Spec §16.1: "close & draw now" commits to the first round safely after the close. It can't
                // be one chosen later: no more than commit_ahead_seconds (+ 30s for drand's latest round
                // and the relay) after the close.
                $ahead = max(3, (int) ($d['drand']['commit_ahead_seconds'] ?? 0));
                $this->check(Drand::roundTime($round) <= $closedAt + $ahead + 30, 'close & draw now used the next round', "round {$round}");
            } elseif (! ($vt['beacon_late'] ?? false)) {
                $this->check((int) ($vt['beacon_planned_round'] ?? 0) === $round, 'on-time close used the planned round');
            }
            if ($bls && Drand::available()) {
                $r = Drand::verifyRound($round, $randomness, (string) ($vt['beacon_signature'] ?? ''));
                $this->check($r['valid'], 'drand BLS signature', (string) ($r['reason'] ?? 'valid against the quicknet public key'));
            } else {
                $this->add('SKIP', 'drand BLS signature', 'ext-gmp not available');
            }
            // Independent witnesses of the close (threat model G-8): a timestamp authority's time for the close
            // must be before the drand round was published. (Its signature: openssl ts -verify on the token.)
            $times = self::tsaTimes((array) ($d['close_witnesses'] ?? []));
            if ($times !== [] && $round > 0) {
                $this->check(max($times) < Drand::roundTime($round), 'close timestamped before the drand round', "round {$round}");
            }
        }

        // 5. The draw, re-run.
        try {
            $run = Specs::run($spec, $ref, $seed, $entries, $randomness, $winnerCount);
            $this->check($run['draw_seed'] === ($vt['draw_seed'] ?? null), 'draw seed recomputed');
            $this->check(array_column($run['winners'], 'ticket') === array_map('intval', (array) ($d['winning_tickets'] ?? [])), 'winners re-drawn', implode(', ', array_column($run['winners'], 'ticket')));
            $this->redraws($d, $ref, $entries, array_column($run['winners'], 'ticket'), (string) $run['draw_seed'], $bls);
        } catch (\Throwable $e) {
            $this->add('FAIL', 'draw', $e->getMessage());
        }
    }

    /**
     * Spec §16.2. Verity can't re-run an external pick; it checks the winning ticket was in the list sealed
     * at the close, that the result on the audit chain matches, and any R2 redraws (from drand) as usual.
     *
     * @param  array<string, mixed>  $d
     * @param  array<string, mixed>  $vt
     * @param  array<int, array{ticket:int, owner:string, origin?:string, from?:string}>  $entries
     */
    private function external(array $d, array $vt, string $ref, array $entries, bool $bls): void
    {
        $tickets = array_map('intval', (array) ($d['winning_tickets'] ?? []));
        $ext = (array) ($vt['external'] ?? []);
        $url = (string) ($ext['livestream_url'] ?? '');
        $ticket = $tickets[0] ?? 0;
        $this->check(count($tickets) === 1 && in_array($ticket, array_map(fn ($e) => (int) $e['ticket'], $entries), true),
            'winning ticket is in the sealed entry list', "ticket {$ticket}");
        $this->check(preg_match('#^https://#i', $url) === 1, 'livestream link recorded', $url);
        // The random number tool, sealed with the entry fingerprint at the close (before the pick).
        $tool = (array) ($ext['tool'] ?? []);
        $name = (string) ($tool['name'] ?? '');
        $toolUrl = (string) ($tool['url'] ?? '');
        $seal = hash('sha256', "VERITY-EXTERNAL-SEAL|{$ref}|".($vt['entries_hash'] ?? '')."|{$name}|{$toolUrl}");
        $this->check($name !== '' && preg_match('#^https://#i', $toolUrl) === 1 && ($ext['seal'] ?? null) === $seal,
            'random number tool sealed with the entry list', "{$name} ({$toolUrl})");
        $seed = hash('sha256', "VERITY-EXTERNAL|{$ref}|".($vt['entries_hash'] ?? '')."|{$ticket}");
        $this->check(($vt['draw_seed'] ?? null) === $seed, 'redraw seed derived from the sealed list and the ticket');
        if (is_array($d['audit'] ?? null)) {
            $done = $closed = null;
            foreach ($d['audit'] as $e) {
                if (($e['type'] ?? '') === 'draw.completed') {
                    $done = (array) ($e['payload'] ?? []);
                }
                if (($e['type'] ?? '') === 'competition.closed') {
                    $closed = (array) ($e['payload'] ?? []);
                }
            }
            $this->check($closed !== null && ($closed['external_seal'] ?? null) === $seal && ($closed['external_tool'] ?? null) == $tool,
                'random number tool on the close record', 'sealed at the close, before the result');
            $this->check($done !== null && ($done['method'] ?? null) === 'external' && array_map('intval', (array) ($done['winning_tickets'] ?? [])) === $tickets
                && ($done['livestream_url'] ?? null) === $url && ($done['entries_hash'] ?? null) === ($vt['entries_hash'] ?? null)
                && ($done['external_seal'] ?? null) === $seal,
                'external result on the audit chain', 'ticket, livestream link and sealed entry fingerprint');
        }
        $this->add('WARN', 'external draw', 'Verity verified the sealed entry list and that the winning ticket was on it. The random selection was made externally on the linked livestream'." ({$url}, with {$name}).");
        $this->redraws($d, $ref, $entries, $tickets, $seed, $bls);
    }

    /**
     * @param  array<int, array<string, mixed>>  $audit
     * @param  array<string, mixed>  $vt
     */
    private function audit(array $audit, array $vt, string $spec): void
    {
        $bad = [];
        $byType = [];
        foreach ($audit as $e) {
            if (isset($e['payload']['withheld'])) {
                continue; // a field held back until the draw: re-checked once published
            }
            if (AuditChain::hash((string) $e['prev_hash'], (int) $e['seq'], (string) $e['type'], (array) $e['payload'], (string) $e['occurred_at']) !== $e['hash']) {
                $bad[] = "event {$e['seq']} ({$e['type']})";
            }
            $byType[$e['type']][] = $e;
        }
        $this->check($bad === [], 'audit events hash to their published hashes', $bad ? implode(', ', $bad) : count($audit).' events');
        $pub = $byType['competition.published'][0]['payload'] ?? null;
        $this->check($pub !== null && ($pub['commitment'] ?? null) === ($vt['commitment'] ?? null) && ($pub['spec'] ?? 'VERITY-1') === $spec,
            'launch record (commitment and spec) on the chain');
        if ($vt['entries_hash'] ?? null) {
            $closes = $byType['competition.closed'] ?? $byType['competition.carried'] ?? [];
            $closed = $closes ? $closes[count($closes) - 1] : null;
            $p = $closed['payload'] ?? [];
            $this->check($closed !== null && ($p['entries_hash'] ?? null) === $vt['entries_hash'] && (int) ($p['entries_count'] ?? -1) === (int) $vt['entries_count']
                && (int) ($p['beacon_round'] ?? 0) === (int) ($vt['beacon_round'] ?? 0), 'close record on the chain');
            $planned = null;
            foreach (array_reverse($audit) as $e) {
                if (in_array($e['type'], ['competition.published', 'competition.extended', 'competition.updated'], true) && isset($e['payload']['beacon_planned_round'])) {
                    $planned = (int) $e['payload']['beacon_planned_round'];
                    break;
                }
            }
            if ($planned !== null && ($vt['beacon_source'] ?? null) === 'drand-quicknet') {
                $this->check($planned === (int) ($vt['beacon_planned_round'] ?? 0), 'planned round on the chain');
            }
        }
    }

    /**
     * Spec §9: instant prizes only with random allocation. With sequential or chosen numbers, anyone who knew the
     * table could aim for a winning number, so such a record fails whatever else it shows.
     *
     * @param  array<string, mixed>  $d
     */
    private function allocation(array $d): void
    {
        $mode = (string) (((array) ($d['verity'] ?? []))['ticket_allocation'] ?? 'random');
        $instant = ! empty($d['instant_prizes']) || ! empty($d['instant_additions']) || ! empty($d['instant_table']);
        if (! in_array($mode, ['random', 'sequential', 'chosen'], true)) {
            $this->add('FAIL', 'ticket allocation', "unknown mode {$mode}");
        } elseif ($instant && $mode !== 'random') {
            $this->add('FAIL', 'ticket allocation', "{$mode} numbers with instant prizes: the numbers must be random");
        }
    }

    /**
     * Spec §20 (VERITY-PRIZE-1): a growing prize is worth min(cap, base + floor(entries × price × bp / 10000)),
     * from the frozen entry count; the base until the close. The formula must be the one published.
     *
     * @param  array<string, mixed>  $d
     * @param  list<array<string, mixed>>|null  $audit
     */
    private function prizeFormulas(array $d, ?array $audit): void
    {
        $c = (array) ($d['competition'] ?? []);
        $vt = (array) ($d['verity'] ?? []);
        $prizes = array_values(array_filter((array) ($c['end_prizes'] ?? []), fn ($p) => is_array($p['formula'] ?? null)));
        $events = $audit ?? [];
        $first = function (string $type) use ($events): ?array {
            foreach ($events as $e) {
                if (($e['type'] ?? '') === $type) {
                    return (array) ($e['payload'] ?? []);
                }
            }

            return null;
        };
        $published = $first('competition.published');
        $closed = null;
        foreach ($events as $e) {
            if (($e['type'] ?? '') === 'competition.closed') {
                $closed = (array) ($e['payload'] ?? []); // the last close
            }
        }
        if (! $prizes) {
            if ($closed !== null && ! empty($closed['prize_values'])) {
                $this->add('FAIL', 'growing prizes', 'the close fixed prize values but the record has no formula');
            }

            return;
        }
        $isClosed = ($vt['entries_count'] ?? null) !== null && ($vt['entries_hash'] ?? null) !== null;
        $entries = (int) ($vt['entries_count'] ?? 0);
        $price = (int) ($c['ticket_price_pence'] ?? 0);
        $ok = true;
        $expected = [];
        foreach ($prizes as $p) {
            $f = (array) $p['formula'];
            $base = $f['base_pence'] ?? null;
            $bp = $f['per_entry_bp'] ?? null;
            $cap = $f['cap_pence'] ?? null;
            if (! is_int($base) || $base < 0 || ! is_int($bp) || $bp < 1 || $bp > 10000 || ($cap !== null && (! is_int($cap) || $cap < $base))) {
                $this->add('FAIL', 'growing prizes', 'prize '.(int) ($p['position'] ?? 0).' has a malformed formula');

                return;
            }
            $value = $base;
            if ($isClosed) {
                $value = $base + intdiv($entries * $price * $bp, 10000);
                if ($cap !== null) {
                    $value = min($cap, $value);
                }
            }
            $expected[] = ['position' => (int) ($p['position'] ?? 0), 'value_pence' => $value];
            $ok = $ok && (int) ($p['value_pence'] ?? -1) === $value;
        }
        if ($published !== null) {
            $onChain = [];
            foreach ((array) ($published['end_prizes'] ?? []) as $p) {
                if (is_array($p['formula'] ?? null)) {
                    $onChain[(int) $p['position']] = [$p['formula']['base_pence'] ?? null, $p['formula']['per_entry_bp'] ?? null, $p['formula']['cap_pence'] ?? null];
                }
            }
            $mine = [];
            foreach ($prizes as $p) {
                $mine[(int) $p['position']] = [$p['formula']['base_pence'] ?? null, $p['formula']['per_entry_bp'] ?? null, $p['formula']['cap_pence'] ?? null];
            }
            ksort($onChain);
            ksort($mine);
            $ok = $ok && json_encode($onChain) === json_encode($mine);
        }
        if ($closed !== null && $isClosed) {
            $ok = $ok && json_encode(array_map(fn ($v) => ['position' => (int) $v['position'], 'value_pence' => (int) $v['value_pence']], (array) ($closed['prize_values'] ?? []))) === json_encode($expected);
        }
        $this->check($ok, 'growing prizes re-computed', $isClosed ? count($prizes).' fixed at the close from '.$entries.' entries' : count($prizes).' at their base until the close');
    }

    /**
     * Spec §21 (VERITY-CHOICE-1): in draw order, each winner gets the first option in their ranking with one left,
     * else the first option with one left. Rankings are the ones on the winners' order.paid events.
     *
     * @param  array<string, mixed>  $d
     * @param  list<array<string, mixed>>|null  $audit
     */
    private function prizeChoice(array $d, ?array $audit): void
    {
        $vt = (array) ($d['verity'] ?? []);
        $pc = is_array($vt['prize_choice'] ?? null) ? $vt['prize_choice'] : null;
        $events = $audit ?? [];
        $published = null;
        $done = null;
        foreach ($events as $e) {
            $type = $e['type'] ?? '';
            if ($type === 'competition.published' && $published === null) {
                $published = (array) ($e['payload'] ?? []);
            } elseif ($type === 'draw.completed' && $done === null) {
                $done = (array) ($e['payload'] ?? []);
            }
        }
        if ($pc === null) {
            if (($published['prize_choice'] ?? null) !== null || ($done['prize_allocation'] ?? null) !== null) {
                $this->add('FAIL', 'prize choice re-allocated', 'Prize Choice is on the chain but not in the record');
            }

            return;
        }
        $tuple = fn ($o) => [(int) ($o['option'] ?? 0), (string) ($o['name'] ?? ''), (int) ($o['value_pence'] ?? -1), (int) ($o['quantity'] ?? 0)];
        $options = array_values((array) ($pc['options'] ?? []));
        $names = array_map(fn ($o) => (string) ($o['name'] ?? ''), $options);
        $ok = $options !== [] && count(array_unique($names)) === count($names)
            && array_map(fn ($o) => (int) ($o['option'] ?? 0), $options) === range(1, max(1, count($options)))
            && ! array_filter($options, fn ($o) => (int) ($o['quantity'] ?? 0) < 1);
        if ($ok && $published !== null) {
            $ok = array_map($tuple, array_values((array) ($published['prize_choice']['options'] ?? []))) === array_map($tuple, $options);
        }
        $alloc = $pc['allocations'] ?? null;
        $detail = count($options).' options';
        if ($ok && is_array($alloc)) {
            $alloc = array_values($alloc);
            $rankings = [];
            foreach ($alloc as $a) {
                $r = array_values(array_map('intval', (array) ($a['ranking'] ?? [])));
                $ok = $ok && count(array_unique($r)) === count($r) && ! array_filter($r, fn ($x) => $x < 1 || $x > count($options));
                $rankings[] = $r;
            }
            $ok = $ok && array_map(fn ($a) => (int) ($a['ticket'] ?? 0), $alloc) === array_map('intval', (array) ($d['winning_tickets'] ?? []))
                && array_map(fn ($a) => (int) ($a['position'] ?? 0), $alloc) === ($alloc ? range(1, count($alloc)) : []);
            if ($ok) {
                $left = array_map(fn ($o) => (int) $o['quantity'], $options);
                foreach ($rankings as $i => $r) {
                    $pick = null;
                    foreach ($r as $o) {
                        if ($left[$o - 1] > 0) {
                            $pick = $o;
                            break;
                        }
                    }
                    if ($pick === null) {
                        foreach ($left as $j => $n) {
                            if ($n > 0) {
                                $pick = $j + 1;
                                break;
                            }
                        }
                    }
                    $ok = $ok && $pick !== null && $pick === (int) ($alloc[$i]['option'] ?? 0);
                    if ($pick !== null) {
                        $left[$pick - 1]--;
                    }
                }
            }
            if ($ok && $audit !== null) {
                // Each winner's ranking is the one on the last order.paid that issued their ticket.
                foreach ($alloc as $i => $a) {
                    $onChain = [];
                    foreach ($events as $e) {
                        if (($e['type'] ?? '') === 'order.paid' && in_array((int) $a['ticket'], array_map('intval', (array) ($e['payload']['tickets'] ?? [])), true)) {
                            $onChain = array_values(array_map('intval', (array) ($e['payload']['ranking'] ?? [])));
                        }
                    }
                    $ok = $ok && $onChain === $rankings[$i];
                }
                $ok = $ok && $done !== null && array_map(fn ($a) => [(int) ($a['position'] ?? 0), (int) ($a['ticket'] ?? 0), (int) ($a['option'] ?? 0)], (array) ($done['prize_allocation'] ?? []))
                    === array_map(fn ($a) => [(int) $a['position'], (int) $a['ticket'], (int) $a['option']], $alloc);
            }
            $detail = count($alloc).' winners from '.count($options).' options';
        }
        $this->check($ok, 'prize choice re-allocated', $detail);
    }

    /**
     * Spec §22 (VERITY-BOOST-1): every boost was announced on the chain no later than it started, as published, and
     * boosts on the same prize don't overlap.
     *
     * @param  array<string, mixed>  $d
     * @param  list<array<string, mixed>>|null  $audit
     */
    private function boosts(array $d, ?array $audit): void
    {
        $boosts = array_values((array) ($d['instant_boosts'] ?? []));
        $events = array_values(array_filter($audit ?? [], fn ($e) => ($e['type'] ?? '') === 'instant.boosted'));
        if ($boosts === [] && $events === []) {
            return;
        }
        $ok = $audit === null || count($events) === count($boosts);
        $time = fn ($t) => is_string($t) ? strtotime($t) : false;
        foreach ($boosts as $i => $b) {
            $mult = $b['multiplier_bp'] ?? null;
            $add = $b['add_pence'] ?? null;
            $starts = $time($b['starts_at'] ?? null);
            $ends = $time($b['ends_at'] ?? null);
            $ok = $ok && (int) ($b['boost'] ?? 0) === $i + 1 && ($mult === null) !== ($add === null)
                && ($mult === null || (is_int($mult) && $mult > 10000 && $mult <= 100000)) && ($add === null || (is_int($add) && $add >= 1))
                && $starts !== false && $ends !== false && $ends > $starts && (array) ($b['prizes'] ?? []) !== [];
            foreach (array_slice($boosts, 0, $i) as $other) {
                if (array_intersect((array) ($other['prizes'] ?? []), (array) ($b['prizes'] ?? []))
                    && $time($other['starts_at'] ?? null) < $ends && $starts < $time($other['ends_at'] ?? null)) {
                    $ok = false;
                }
            }
            if ($audit !== null) {
                $e = $events[$i] ?? null;
                $p = (array) ($e['payload'] ?? []);
                $ok = $ok && $e !== null && (int) ($p['boost'] ?? 0) === (int) $b['boost'] && (array) ($p['prizes'] ?? []) == (array) ($b['prizes'] ?? [])
                    && ($p['multiplier_bp'] ?? null) === $mult && ($p['add_pence'] ?? null) === $add
                    && ($p['starts_at'] ?? null) === ($b['starts_at'] ?? null) && ($p['ends_at'] ?? null) === ($b['ends_at'] ?? null)
                    && ($p['reason'] ?? null) === ($b['reason'] ?? null)
                    && ($announced = $time($e['occurred_at'] ?? null)) !== false && $announced <= $starts;
            }
        }
        $this->check($ok, 'instant-win boosts announced before they start', count($boosts).' boost'.(count($boosts) === 1 ? '' : 's'));
    }

    /**
     * Spec §18 (VERITY-HUNT-1). The hunt was committed on the chain before any ticket was issued, its prize list matches
     * its fingerprint, every pick is on the chain as published, one per number and per ticket, each on a ticket that won
     * the symbol; once revealed, the seed opens the commitment, the map re-derives and every pick is the prize behind its
     * number, and no pick came after the reveal.
     *
     * @param  array<string, mixed>  $d
     * @param  list<array<string, mixed>>|null  $audit
     */
    private function hunt(array $d, string $ref, ?array $audit): void
    {
        $h = $d['hunt'] ?? null;
        $events = $audit ?? [];
        $of = fn (string $type) => array_values(array_filter($events, fn ($e) => ($e['type'] ?? '') === $type));
        $committed = $of('hunt.committed');
        if (! is_array($h)) {
            if ($committed) {
                $this->add('FAIL', 'hunt', 'a hunt is on the chain but not in the record');
            }

            return;
        }
        $size = (int) ($h['size'] ?? 0);
        $prizes = array_values((array) ($h['prizes'] ?? []));
        $symbol = (string) ($h['symbol'] ?? '');
        $listed = array_map(fn ($p) => ['name' => (string) ($p['name'] ?? ''), 'value_pence' => (int) ($p['value_pence'] ?? 0)], $prizes);
        $numbered = array_keys($prizes) === array_map(fn ($p) => (int) ($p['prize'] ?? 0) - 1, $prizes);
        $this->check($size >= 1 && count($prizes) === $size && $numbered && HuntMap::prizesHash($ref, $symbol, $listed) === ($h['prizes_hash'] ?? null),
            'hunt prizes match their fingerprint', "{$size} numbers");

        $picks = array_values((array) ($h['picks'] ?? []));
        $numbers = array_map(fn ($p) => (int) ($p['number'] ?? 0), $picks);
        $tickets = array_map(fn ($p) => (int) ($p['ticket'] ?? 0), $picks);
        $okPicks = count(array_unique($numbers)) === count($picks) && count(array_unique($tickets)) === count($picks)
            && ! array_filter($picks, fn ($p) => (int) ($p['number'] ?? 0) < 1 || (int) ($p['number'] ?? 0) > $size || (int) ($p['prize'] ?? 0) < 1 || (int) ($p['prize'] ?? 0) > $size);
        $table = $d['instant_table'] ?? null;
        if (is_array($table)) {
            $symbolTickets = array_map(fn ($r) => (int) $r['ticket'], array_filter($table, fn ($r) => (string) ($r['prize'] ?? '') === $symbol));
            $okPicks = $okPicks && ! array_diff($tickets, $symbolTickets);
        }
        $this->check($okPicks, 'hunt picks', count($picks).' picked, one per number and per symbol win');

        if ($audit !== null) {
            $c0 = $committed[0]['payload'] ?? null;
            // Compared field by field: a MySQL JSON column doesn't keep key order.
            $tuples = fn (array $list) => array_map(fn ($p) => [(int) ($p['prize'] ?? 0), (string) ($p['name'] ?? ''), (int) ($p['value_pence'] ?? -1)], array_values($list));
            $firstOrder = $of('order.paid')[0]['seq'] ?? PHP_INT_MAX;
            $okChain = count($committed) === 1 && is_array($c0) && (int) ($committed[0]['seq'] ?? PHP_INT_MAX) < $firstOrder
                && ($c0['symbol'] ?? null) === $symbol && (int) ($c0['size'] ?? -1) === $size && ($c0['commitment'] ?? null) === ($h['commitment'] ?? '')
                && ($c0['prizes_hash'] ?? null) === ($h['prizes_hash'] ?? '') && $tuples((array) ($c0['prizes'] ?? [])) === $tuples($prizes);
            $this->check($okChain, 'hunt committed before any ticket', 'on the audit chain');
            $onChain = $of('hunt.picked');
            $byNumber = [];
            foreach ($onChain as $e) {
                $byNumber[(int) ($e['payload']['number'] ?? 0)] = $e['payload'];
            }
            $okSame = count($onChain) === count($picks) && count($byNumber) === count($picks);
            foreach ($picks as $p) {
                $e = $byNumber[(int) $p['number']] ?? null;
                $okSame = $okSame && $e && (int) $e['ticket'] === (int) $p['ticket'] && (int) $e['prize'] === (int) $p['prize'];
            }
            $revealedSeq = $of('hunt.revealed')[0]['seq'] ?? null;
            if ($revealedSeq !== null) {
                $okSame = $okSame && ! array_filter($onChain, fn ($e) => (int) $e['seq'] > (int) $revealedSeq);
            }
            $this->check($okSame, 'hunt picks on the chain', 'each recorded as it was made');
        }

        $seed = $h['seed'] ?? null;
        if ($seed === null) {
            $this->add('PENDING', 'hunt map', 'revealed when the hunt ends');

            return;
        }
        if (! $this->check(is_string($seed) && preg_match('/^[0-9a-f]{64}$/', $seed) === 1 && hash_equals((string) ($h['commitment'] ?? ''), HuntMap::commitment($seed))
            && ($audit === null || (($of('hunt.revealed')[0]['payload']['seed'] ?? null) === $seed)), 'hunt seed matches its commitment')) {
            return;
        }
        try {
            $map = HuntMap::map($seed, $ref, $size);
        } catch (\Throwable $e) {
            $this->add('FAIL', 'hunt map', $e->getMessage());

            return;
        }
        $okMap = $map === array_map('intval', (array) ($h['map'] ?? [])) && ! array_filter($picks, fn ($p) => ($map[(int) $p['number'] - 1] ?? null) !== (int) $p['prize']);
        $this->check($okMap, 'hunt map re-derived from the seed', 'every pick is the prize behind its number');
    }

    /**
     * Spec §17 (VERITY-ADD-1). Each addition: its prizes and inputs match the chain, the excluded numbers are exactly
     * the earlier winning numbers plus tickets on the entry list, the window is tickets on the list and nothing else,
     * the drand round was still to come at the commit, and the table re-derives. The chain and the record agree on
     * how many additions there were.
     *
     * @param  array<string, mixed>  $d
     * @param  array<int, array<string, mixed>>  $entries
     * @param  array<int, array<string, mixed>>  $original
     */
    private function additions(array $d, string $ref, array $entries, array $original, bool $bls): void
    {
        $adds = array_values((array) ($d['instant_additions'] ?? []));
        $audit = is_array($d['audit'] ?? null) ? array_values($d['audit']) : [];
        $ev = fn (string $type, int $n) => array_values(array_filter($audit, fn ($e) => $e['type'] === $type && (int) ($e['payload']['addition'] ?? 0) === $n))[0]['payload'] ?? null;
        $onChain = count(array_filter($audit, fn ($e) => $e['type'] === 'instant.prizes_committed'));
        if ($adds === [] && $onChain === 0) {
            return;
        }
        $this->check(count($adds) === $onChain, 'instant prize additions on the chain', count($adds).' in the record, '.$onChain.' on the chain');
        $tickets = array_fill_keys(array_map(fn ($e) => (int) $e['ticket'], $entries), true);
        $winning = array_map(fn ($r) => (int) $r['ticket'], $original);
        $ok = 0;
        foreach ($adds as $a) {
            $n = (int) ($a['addition'] ?? 0);
            $label = "instant prize addition {$n}";
            $committed = $ev('instant.prizes_committed', $n);
            $prizes = array_map(fn ($p) => ['key' => (string) $p['prize'], 'name' => (string) $p['name'], 'quantity' => (int) $p['quantity'], 'value_pence' => (int) $p['value_pence']], (array) ($a['prizes'] ?? []));
            if (! $this->check($committed !== null && $committed['prizes'] === $prizes && ($committed['excluded_hash'] ?? null) === ($a['excluded_hash'] ?? null)
                && (int) $committed['excluded_count'] === (int) ($a['excluded_count'] ?? -1) && ($committed['beacon_round'] ?? null) === ($a['beacon_round'] ?? null)
                && (int) $committed['max_tickets'] === (int) ($a['max_tickets'] ?? -1) && ($committed['reason'] ?? null) === ($a['reason'] ?? null), "{$label}: committed on the chain")) {
                continue;
            }
            if (($a['status'] ?? '') === 'abandoned') {
                $this->check($ev('instant.prizes_abandoned', $n) !== null && ($a['table'] ?? []) === [], "{$label}: abandoned, nothing added");

                continue;
            }
            $added = $ev('instant.prizes_added', $n);
            $excluded = array_map('intval', (array) ($a['excluded_numbers'] ?? []));
            $window = array_map('intval', (array) ($a['window_numbers'] ?? []));
            $table = array_map(fn ($r) => ['ticket' => (int) $r['ticket'], 'prize' => (string) $r['prize']], (array) ($a['table'] ?? []));
            $max = (int) $a['max_tickets'];
            $sortedEx = $excluded;
            sort($sortedEx);
            $inEx = array_fill_keys($excluded, true);
            $fails = [];
            if (($a['status'] ?? '') !== 'sealed' || $added === null || ($added['table_hash'] ?? null) !== ($a['table_hash'] ?? null) || ($added['window_hash'] ?? null) !== ($a['window_hash'] ?? null)
                || ($added['beacon_randomness'] ?? null) !== ($a['beacon_randomness'] ?? null) || (int) ($added['tickets'] ?? -1) !== count($table)) {
                $fails[] = 'not sealed on the chain as published';
            }
            if ($sortedEx !== $excluded || count($inEx) !== count($excluded) || AdditionEngine::listHash($excluded) !== $a['excluded_hash'] || count($excluded) !== (int) $a['excluded_count']) {
                $fails[] = 'the excluded numbers don\'t match their fingerprint';
            }
            if (AdditionEngine::listHash($window) !== ($a['window_hash'] ?? null) || count($window) !== (int) ($a['window_count'] ?? -1)) {
                $fails[] = 'the window doesn\'t match its fingerprint';
            }
            foreach ($winning as $w) {
                if (! isset($inEx[$w])) {
                    $fails[] = "winning number {$w} was not left out";
                    break;
                }
            }
            $isWinning = array_fill_keys($winning, true);
            foreach ($excluded as $x) {
                if (! isset($tickets[$x]) && ! isset($isWinning[$x])) {
                    $fails[] = "excluded number {$x} is neither a ticket nor a winning number";
                    break;
                }
            }
            foreach ($window as $w) {
                if (! isset($tickets[$w]) || isset($inEx[$w])) {
                    $fails[] = "window number {$w} is not a ticket sold after the commit";
                    break;
                }
            }
            $source = (string) ($a['beacon_source'] ?? '');
            if ($source === 'drand-quicknet') {
                $round = (int) $a['beacon_round'];
                $at = strtotime((string) ($a['committed_at'] ?? '')) ?: PHP_INT_MAX;
                if (Drand::roundTime($round) <= $at || ($a['drand_latest_round'] !== null && $round <= (int) $a['drand_latest_round'])) {
                    $fails[] = "round {$round} was not still to come at the commit";
                }
                if ($bls && Drand::available()) {
                    $r = Drand::verifyRound($round, (string) $a['beacon_randomness'], (string) ($a['beacon_signature'] ?? ''));
                    if (! $r['valid']) {
                        $fails[] = 'drand signature: '.$r['reason'];
                    }
                }
            } else {
                $this->add('WARN', "{$label}: beacon source", "{$source}: not independently verifiable");
            }
            try {
                $derived = AdditionEngine::table((string) $a['beacon_randomness'], $ref, $n, $max, $excluded, $window,
                    array_map(fn ($p) => ['key' => $p['key'], 'quantity' => $p['quantity']], $prizes));
                $rows = array_map(fn ($r) => ['ticket' => $r['ticket'], 'prize' => $r['prize']], $derived);
                usort($rows, fn ($x, $y) => $x['ticket'] <=> $y['ticket']);
                $published = $table;
                usort($published, fn ($x, $y) => $x['ticket'] <=> $y['ticket']);
                if ($rows !== $published || AdditionEngine::tableHash($ref, $n, $max, $rows) !== ($a['table_hash'] ?? null)) {
                    $fails[] = 'the table doesn\'t re-derive';
                }
            } catch (\Throwable $e) {
                $fails[] = $e->getMessage();
            }
            if ($this->check($fails === [], "{$label}: re-derived", $fails ? implode('; ', $fails) : count($table).' prizes on unsold numbers')) {
                $ok++;
            }
            // Later additions leave these out too.
            $winning = array_merge($winning, array_column($table, 'ticket'));
        }
        if ($ok === count(array_filter($adds, fn ($a) => ($a['status'] ?? '') === 'sealed')) && count($adds) === $onChain) {
            $this->add('PASS', 'instant prizes added ('.$ok.')', 'every addition re-derived from its drand round');
        }
    }

    /** @param  array<string, mixed>  $d */
    private function carried(array $d, string $ref, string $spec): void
    {
        $vt = (array) $d['verity'];
        $entries = (array) ($d['entries'] ?? []);
        try {
            $ok = Specs::entriesHash($spec, $ref, $entries) === ($vt['entries_hash'] ?? null);
        } catch (\Throwable) {
            $ok = false;
        }
        $this->check($ok, 'carried entry list hash', count($entries).' entries');
        $min = (int) ($vt['min_entries'] ?? 0);
        $this->check($min > 0 && count($entries) < $min, 'below its minimum, so not drawn', count($entries)." < {$min}");
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<int, array{ticket:int, owner:string, origin?:string, from?:string}>  $entries
     * @param  array<string, array<string, mixed>>  $others
     */
    private function carriedIn(array $d, string $ref, array $entries, array $others): void
    {
        foreach ((array) ($d['carried_in'] ?? []) as $p) {
            $prev = $others[$p['ref']] ?? null;
            if (! $prev) {
                $this->add('SKIP', "entries carried from {$p['ref']}", 'its record was not given');

                continue;
            }
            $prev = $prev['data'] ?? $prev;
            $why = VerityThree::carryProblem((string) $p['ref'], (array) $prev['entries'], $ref, $entries);
            $this->check($why === null && ($prev['verity']['entries_hash'] ?? null) === $p['entries_hash'], "entries carried from {$p['ref']}", (string) $why);
        }
    }

    /**
     * The times of the granted RFC 3161 witnesses in a record's list (unix seconds).
     *
     * @param  array<int, mixed>  $witnesses
     * @return array<int, int>
     */
    private static function tsaTimes(array $witnesses): array
    {
        $times = [];
        foreach ($witnesses as $w) {
            if (is_array($w) && ($w['kind'] ?? null) === 'rfc3161' && ! empty($w['ok']) && ! empty($w['witnessed_at'])) {
                $times[] = (int) strtotime((string) $w['witnessed_at']);
            }
        }

        return $times;
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<int, array{ticket:int, owner:string, origin?:string, from?:string}>  $entries
     * @param  array<int, int>  $drawn
     */
    private function redraws(array $d, string $ref, array $entries, array $drawn, string $drawSeed, bool $bls): void
    {
        $won = $drawn;
        foreach ((array) ($d['redraws'] ?? []) as $r) {
            $n = (int) $r['redraw'];
            if (($r['protocol'] ?? null) !== RedrawR2::PROTOCOL) {
                $this->add('FAIL', "redraw {$n}", 'not protocol R2');

                continue;
            }
            $eligible = RedrawR2::eligible($entries, $won);
            $this->check(RedrawR2::eligibleHash($ref, $n, $eligible) === $r['eligible_hash'] && count($eligible) === (int) $r['eligible_count'], "redraw {$n}: eligible list");
            if (($r['beacon_source'] ?? null) === 'drand-quicknet') {
                $at = (int) strtotime((string) $r['scheduled_at']);
                $rule = RedrawR2::round($at, (int) ($d['drand']['close_delay_seconds'] ?? 60), (int) ($d['drand']['commit_ahead_seconds'] ?? 9),
                    isset($r['drand_latest_round']) ? (int) $r['drand_latest_round'] : null, ((int) ($r['ms_since_latest'] ?? 0)) / 1000);
                $this->check((int) $r['beacon_round'] === $rule['round'] && Drand::roundTime((int) $r['beacon_round']) > $at, "redraw {$n}: round committed in the future", "round {$r['beacon_round']}");
                $times = self::tsaTimes((array) ($r['witnesses'] ?? []));
                if ($times !== []) {
                    $this->check(max($times) < Drand::roundTime((int) $r['beacon_round']), "redraw {$n}: schedule timestamped before its round");
                }
            }
            if (($r['status'] ?? null) !== 'done') {
                $this->add('PENDING', "redraw {$n}", 'scheduled: drawn once its round is out');
                break;
            }
            if ($bls && ($r['beacon_source'] ?? null) === 'drand-quicknet' && Drand::available()) {
                $v = Drand::verifyRound((int) $r['beacon_round'], (string) $r['beacon_randomness'], (string) $r['beacon_signature']);
                $this->check($v['valid'], "redraw {$n}: drand BLS signature", (string) ($v['reason'] ?? 'valid'));
            }
            $pick = RedrawR2::run($ref, $drawSeed, $n, (string) $r['forfeit_hash'], $entries, $won, (string) $r['beacon_randomness']);
            $this->check($pick['ticket'] === (int) $r['winning_ticket'] && $pick['redraw_seed'] === $r['redraw_seed'] && $pick['index'] === (int) $r['index'],
                "redraw {$n}: replacement re-drawn", "ticket {$pick['ticket']}");
            $won[] = (int) $r['winning_ticket'];
        }
    }
}
