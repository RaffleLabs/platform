<?php

namespace RaffleLabs\Verity\Engine;

/**
 * Spec VERITY-3 (docs/verity/SPEC.md, part C). VERITY-2's construction (HMAC_DRBG-SHA256,
 * Simple Discard, forward Fisher–Yates) under its own labels, with one change to the entry list:
 * every entry says where it came from, so entries carried over from a draw that didn't reach its
 * minimum (spec §13.3) are in the list with the draw they were bought in and the ticket they had there.
 *
 *   entry line = "{ticket}|{owner}|{origin}|{from}"
 *     origin = the ref of the draw the entry was bought in (this draw's own ref for its own entries)
 *     from   = "-" for an entry bought in this draw, else "{ref}:{ticket}" of the entry it was
 *              carried from (the draw immediately before, which closed below its minimum)
 *   entries_hash = SHA-256("VERITY-3|entries|{ref}\n" + lines, ascending ticket, joined by "\n")
 *
 *   draw stream    = HMAC_DRBG(server_seed, beacon || entries_hash, "VERITY-3|main|{ref}")
 *   instant stream = HMAC_DRBG(server_seed, SHA-256("VERITY-3|instant-nonce|{ref}"), "VERITY-3|instant|{ref}")
 *   instant_table_hash = SHA-256("VERITY-3|instant-table|{ref}|{max_tickets}\n" + "{ticket}|{prize}" lines)
 *
 * A ticket label (§13.1) never enters the list: several entries under one label are several ticket numbers.
 */
final class VerityThree
{
    public const SPEC = 'VERITY-3';

    /** Bought in this draw. */
    public const OWN = '-';

    private const REF = '/^[A-Za-z0-9-]{1,64}$/';

    private const FROM = '/^([A-Za-z0-9-]{1,64}):([1-9][0-9]{0,14})$/';

    /**
     * The canonical entry list: {ticket, owner, origin, from}, ascending ticket. An entry with no
     * origin or from is this draw's own (origin = $competitionRef, from = "-").
     *
     * @param  array<int, array{ticket:int, owner:string, origin?:?string, from?:?string}>  $entries
     * @return array<int, array{ticket:int, owner:string, origin:string, from:string}>
     */
    public static function normalise(string $competitionRef, array $entries): array
    {
        if (! preg_match(self::REF, $competitionRef)) {
            throw new VerityException('Malformed competition ref.');
        }
        $seen = [];
        foreach ($entries as $e) {
            $t = (int) $e['ticket'];
            if (isset($seen[$t])) {
                throw new VerityException("Duplicate ticket number {$t} in entry list.");
            }
            $origin = (string) ($e['origin'] ?? $competitionRef);
            $from = (string) ($e['from'] ?? self::OWN);
            if ($t < 1 || ! preg_match('/^[0-9a-f]{1,64}$/', (string) $e['owner']) || ! preg_match(self::REF, $origin)) {
                throw new VerityException("Malformed entry for ticket {$t}.");
            }
            // An own entry was bought here; a carried one came from another draw and was bought before this one.
            $own = $from === self::OWN;
            if ($own ? $origin !== $competitionRef
                : (! preg_match(self::FROM, $from, $m) || $m[1] === $competitionRef || $origin === $competitionRef)) {
                throw new VerityException("Malformed origin for ticket {$t}.");
            }
            $seen[$t] = ['ticket' => $t, 'owner' => (string) $e['owner'], 'origin' => $origin, 'from' => $from];
        }
        ksort($seen, SORT_NUMERIC);

        return array_values($seen);
    }

    /** @param  array<int, array{ticket:int, owner:string, origin?:?string, from?:?string}>  $entries */
    public static function entriesHash(string $competitionRef, array $entries): string
    {
        $lines = array_map(fn ($e) => "{$e['ticket']}|{$e['owner']}|{$e['origin']}|{$e['from']}", self::normalise($competitionRef, $entries));

        return Verity::sha256(self::SPEC.'|entries|'.$competitionRef."\n".implode("\n", $lines));
    }

    /**
     * The carry-over check (spec §13.4): the entries of $next carried from $prevRef are exactly the whole
     * of $prev's list, ticket for ticket (from = "{prevRef}:{ticket}"), with the same owner and origin.
     * Null when they are; otherwise what's wrong.
     *
     * @param  array<int, array{ticket:int, owner:string, origin?:?string, from?:?string}>  $prev
     * @param  array<int, array{ticket:int, owner:string, origin?:?string, from?:?string}>  $next
     */
    public static function carryProblem(string $prevRef, array $prev, string $nextRef, array $next): ?string
    {
        $want = [];
        foreach (self::normalise($prevRef, $prev) as $e) {
            $want[$e['ticket']] = [$e['owner'], $e['origin']];
        }
        $got = [];
        foreach (self::normalise($nextRef, $next) as $e) {
            if (str_starts_with($e['from'], $prevRef.':')) {
                $t = (int) substr($e['from'], strlen($prevRef) + 1);
                if (isset($got[$t])) {
                    return "{$prevRef} ticket {$t} is carried twice";
                }
                if (! isset($want[$t])) {
                    return "{$prevRef} has no ticket {$t} to carry";
                }
                if ($want[$t] !== [$e['owner'], $e['origin']]) {
                    return "{$prevRef} ticket {$t} was carried with another owner or origin";
                }
                $got[$t] = true;
            }
        }
        $missing = count($want) - count($got);

        return $missing > 0 ? "{$missing} of {$prevRef}'s ".count($want).' entries were not carried' : null;
    }

    /**
     * The draw stream's seed material, as raw bytes.
     *
     * @return array{0:string, 1:string, 2:string} entropy input, nonce, personalisation string
     */
    public static function drawSeedMaterial(string $competitionRef, #[\SensitiveParameter] string $serverSeed, string $beaconRandomness, string $entriesHash): array
    {
        Verity::assertSeed($serverSeed);
        if (! preg_match('/^(?:[0-9a-f]{2}){16,64}$/', $beaconRandomness)) {
            throw new VerityException('Beacon randomness must be lowercase hex (16 to 64 bytes).');
        }
        if (! preg_match('/^[0-9a-f]{64}$/', $entriesHash)) {
            throw new VerityException('Entries hash must be 64 lowercase hex characters.');
        }

        return [self::bytes($serverSeed), self::bytes($beaconRandomness).self::bytes($entriesHash), self::SPEC.'|main|'.$competitionRef];
    }

    /**
     * @param  array<int, array{ticket:int, owner:string, origin?:?string, from?:?string}>  $entries
     * @return array{spec:string, competition_ref:string, commitment:string, entries_hash:string, entry_count:int,
     *     beacon:string, draw_seed:string, winners: array<int, array{position:int, ticket:int, owner:string, origin:string, from:string, index:int, counter:int}>}
     */
    public static function run(string $competitionRef, #[\SensitiveParameter] string $serverSeed, array $entries, string $beaconRandomness, int $winnerCount = 1): array
    {
        Verity::assertSeed($serverSeed);
        $pool = self::normalise($competitionRef, $entries);
        if (count($pool) === 0) {
            throw new VerityException('No entries to draw from.');
        }
        if ($winnerCount < 1 || $winnerCount > count($pool)) {
            throw new VerityException('Invalid number of winners.');
        }
        $entriesHash = self::entriesHash($competitionRef, $pool);
        [$entropy, $nonce, $personalisation] = self::drawSeedMaterial($competitionRef, $serverSeed, $beaconRandomness, $entriesHash);
        $drbg = new HmacDrbg($entropy, $nonce, $personalisation);

        $winners = [];
        foreach (Sampler::firstK($drbg, count($pool), $winnerCount) as $i => $s) {
            $chosen = $pool[$s['value']];
            $winners[] = [
                'position' => $i + 1,
                'ticket' => $chosen['ticket'],
                'owner' => $chosen['owner'],
                'origin' => $chosen['origin'],
                'from' => $chosen['from'],
                'index' => $s['value'],     // position in the entry list sorted by ticket number (0-based)
                'counter' => $s['discarded'], // attempts discarded by the Simple Discard Method for this pick
            ];
        }

        return [
            'spec' => self::SPEC,
            'competition_ref' => $competitionRef,
            'commitment' => Verity::commitment($serverSeed),
            'entries_hash' => $entriesHash,
            'entry_count' => count($pool),
            'beacon' => $beaconRandomness,
            'draw_seed' => Verity::sha256($entropy.$nonce.$personalisation),
            'winners' => $winners,
        ];
    }

    /**
     * @param  array<int, array{prize:string, quantity:int}>  $prizes
     * @return array<int, array{ticket:int, prize:string, slot:int}> sorted by ticket
     */
    public static function allocate(string $competitionRef, #[\SensitiveParameter] string $serverSeed, int $maxTickets, array $prizes): array
    {
        Verity::assertSeed($serverSeed);
        $slots = [];
        foreach ($prizes as $p) {
            for ($q = 0; $q < (int) $p['quantity']; $q++) {
                $slots[] = (string) $p['prize'];
            }
        }
        if ($maxTickets < 1 || count($slots) > $maxTickets) {
            throw new VerityException('More instant-win prizes than tickets.');
        }
        $drbg = new HmacDrbg(
            self::bytes($serverSeed),
            hash('sha256', self::SPEC.'|instant-nonce|'.$competitionRef, true),
            self::SPEC.'|instant|'.$competitionRef,
        );
        $out = [];
        foreach (Sampler::firstK($drbg, $maxTickets, count($slots)) as $i => $s) {
            $out[] = ['ticket' => $s['value'] + 1, 'prize' => $slots[$i], 'slot' => $i + 1];
        }
        usort($out, fn ($x, $y) => $x['ticket'] <=> $y['ticket']);

        return $out;
    }

    /** @param  array<int, array{ticket:int, prize:string}>  $table */
    public static function tableHash(string $competitionRef, array $table, int $maxTickets): string
    {
        $lines = array_map(fn ($r) => $r['ticket'].'|'.$r['prize'], $table);

        return Verity::sha256(self::SPEC.'|instant-table|'.$competitionRef.'|'.$maxTickets."\n".implode("\n", $lines));
    }

    /** Lowercase hex (already checked) to raw bytes. */
    private static function bytes(string $hex): string
    {
        $b = hex2bin($hex);
        if ($b === false) {
            throw new VerityException('Expected lowercase hex.');
        }

        return $b;
    }
}
