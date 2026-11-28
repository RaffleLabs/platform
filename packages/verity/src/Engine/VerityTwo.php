<?php

namespace RaffleLabs\Verity\Engine;

/**
 * Spec VERITY-2 (docs/verity/SPEC.md, part B). The same commitments and the
 * same canonical entry list as VERITY-1, with the random stream moved to a named
 * standard construction:
 *
 *   draw stream    = HMAC_DRBG-SHA256(entropy_input = server_seed (32 bytes),
 *                                     nonce = beacon randomness || entries_hash (raw bytes),
 *                                     personalization = "VERITY-2|main|{ref}")
 *   instant stream = HMAC_DRBG-SHA256(entropy_input = server_seed,
 *                                     nonce = SHA-256("VERITY-2|instant-nonce|{ref}"),
 *                                     personalization = "VERITY-2|instant|{ref}")
 *
 * Winners: the first winner_count positions of a Fisher–Yates shuffle of the entry
 * list (sorted by ticket number), drawn from the draw stream. A redraw is the next
 * position of the same shuffle, so earlier winners never change.
 * Instant wins: the first (number of instant prizes) positions of a Fisher–Yates
 * shuffle of the ticket numbers 1 .. max_tickets, drawn from the instant stream;
 * slot s (prize-list order, then copy) takes position s.
 */
final class VerityTwo
{
    public const SPEC = 'VERITY-2';

    /** entries_hash = SHA-256("VERITY-2|entries|{ref}\n" + "{ticket}|{owner}" lines, ascending ticket, joined by "\n") */
    public static function entriesHash(string $competitionRef, array $entries): string
    {
        $lines = array_map(fn ($e) => $e['ticket'].'|'.$e['owner'], EntrySnapshot::normalise($entries));

        return Verity::sha256(self::SPEC.'|entries|'.$competitionRef."\n".implode("\n", $lines));
    }

    /** The draw stream's seed material, as raw bytes. */
    public static function drawSeedMaterial(string $competitionRef, #[\SensitiveParameter] string $serverSeed, string $beaconRandomness, string $entriesHash): array
    {
        Verity::assertSeed($serverSeed);
        if (! preg_match('/^(?:[0-9a-f]{2}){16,64}$/', $beaconRandomness)) {
            throw new VerityException('Beacon randomness must be lowercase hex (16 to 64 bytes).');
        }
        if (! preg_match('/^[0-9a-f]{64}$/', $entriesHash)) {
            throw new VerityException('Entries hash must be 64 lowercase hex characters.');
        }

        return [hex2bin($serverSeed), hex2bin($beaconRandomness).hex2bin($entriesHash), self::SPEC.'|main|'.$competitionRef];
    }

    /**
     * @param  array<int, array{ticket:int, owner:string}>  $entries
     * @return array{spec:string, competition_ref:string, commitment:string, entries_hash:string, entry_count:int,
     *     beacon:string, draw_seed:string, winners: array<int, array{position:int, ticket:int, owner:string, index:int, counter:int}>}
     */
    public static function run(string $competitionRef, #[\SensitiveParameter] string $serverSeed, array $entries, string $beaconRandomness, int $winnerCount = 1): array
    {
        Verity::assertSeed($serverSeed);
        $pool = EntrySnapshot::normalise($entries);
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
            // A public fingerprint of the stream's inputs (not a key): SHA-256 of the seed material.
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
            hex2bin($serverSeed),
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

    /**
     * instant_table_hash = SHA-256("VERITY-2|instant-table|{ref}|{max_tickets}\n" + "{ticket}|{prize}" lines, ascending ticket).
     * max_tickets is in the hash because the table's range depends on it: the commitment fixes it too.
     */
    public static function tableHash(string $competitionRef, array $table, int $maxTickets): string
    {
        $lines = array_map(fn ($r) => $r['ticket'].'|'.$r['prize'], $table);

        return Verity::sha256(self::SPEC.'|instant-table|'.$competitionRef.'|'.$maxTickets."\n".implode("\n", $lines));
    }
}
