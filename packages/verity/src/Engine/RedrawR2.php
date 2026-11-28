<?php

namespace RaffleLabs\Verity\Engine;

/**
 * Redraw protocol R2 (docs/verity/SPEC.md §5.6). Used for every redraw from now on,
 * whatever the competition's spec. R1 (the next position of the main draw's own shuffle) is kept
 * only to verify redraws published before R2.
 *
 * Under R1 anyone could compute who a redraw would pick once the draw was published. Under R2 the
 * forfeit commits to a drand round still in the future (round()), and the replacement comes from
 * a fresh HMAC_DRBG stream seeded with that round:
 *
 *   entropy_input   = draw_seed || "redraw" || uint32_be(n) || forfeit_hash || eligible_hash || beacon
 *   nonce           = SHA-256("VERITY-R2|redraw-nonce|{ref}|{n}")
 *   personalization = "VERITY-R2|redraw|{ref}|{n}"
 *   index           = below(M) on that stream; the replacement is eligible[index]
 *
 * where eligible is the frozen entry list without every ticket that has won a place so far.
 */
final class RedrawR2
{
    public const PROTOCOL = 'R2';

    /** The protocol of a redraw published before R2 existed (a draw.redrawn event with no protocol field). */
    public const LEGACY = 'R1';

    public const MAX_N = 4294967295;

    /**
     * The eligible list: the canonical entry list without the entries whose ticket has won.
     *
     * @param  array<int, array{ticket:int, owner:string}>  $entries
     * @param  array<int, int>  $won
     * @return array<int, array{ticket:int, owner:string}>
     */
    public static function eligible(array $entries, array $won): array
    {
        $won = array_flip(array_map('intval', $won));

        return array_values(array_filter(EntrySnapshot::normalise($entries), fn ($e) => ! isset($won[$e['ticket']])));
    }

    /** eligible_hash = SHA-256("VERITY-R2|eligible|{ref}|{n}\n" + "{ticket}|{owner}" lines, ascending ticket). */
    public static function eligibleHash(string $competitionRef, int $n, array $eligible): string
    {
        self::assertN($n);
        $lines = array_map(fn ($e) => $e['ticket'].'|'.$e['owner'], EntrySnapshot::normalise($eligible));

        return Verity::sha256('VERITY-R2|eligible|'.$competitionRef.'|'.$n."\n".implode("\n", $lines));
    }

    /** The redraw stream's [entropy_input, nonce, personalization], as raw bytes. */
    public static function seedMaterial(string $competitionRef, string $drawSeed, int $n, string $forfeitHash, string $eligibleHash, string $beaconRandomness): array
    {
        self::assertN($n);
        foreach (['Draw seed' => $drawSeed, 'Forfeit hash' => $forfeitHash, 'Eligible hash' => $eligibleHash, 'Beacon randomness' => $beaconRandomness] as $name => $hex) {
            if (! preg_match('/^[0-9a-f]{64}$/', $hex)) {
                throw new VerityException("{$name} must be 64 lowercase hex characters.");
            }
        }

        return [
            hex2bin($drawSeed).'redraw'.pack('N', $n).hex2bin($forfeitHash).hex2bin($eligibleHash).hex2bin($beaconRandomness),
            hash('sha256', 'VERITY-R2|redraw-nonce|'.$competitionRef.'|'.$n, true),
            'VERITY-R2|redraw|'.$competitionRef.'|'.$n,
        ];
    }

    /**
     * @param  array<int, array{ticket:int, owner:string}>  $entries  the frozen entry list
     * @param  array<int, int>  $won  every ticket that has won a place so far (the forfeited one included)
     * @return array{protocol:string, redraw:int, eligible_count:int, eligible_hash:string, redraw_seed:string,
     *     index:int, counter:int, ticket:int, owner:string}
     */
    public static function run(string $competitionRef, string $drawSeed, int $n, string $forfeitHash, array $entries, array $won, string $beaconRandomness): array
    {
        $eligible = self::eligible($entries, $won);
        if (! $eligible) {
            throw new VerityException('No entries left to redraw from.');
        }
        $eligibleHash = self::eligibleHash($competitionRef, $n, $eligible);
        [$entropy, $nonce, $personalisation] = self::seedMaterial($competitionRef, $drawSeed, $n, $forfeitHash, $eligibleHash, $beaconRandomness);
        $pick = Sampler::below(new HmacDrbg($entropy, $nonce, $personalisation), count($eligible));
        $chosen = $eligible[$pick['value']];

        return [
            'protocol' => self::PROTOCOL,
            'redraw' => $n,
            'eligible_count' => count($eligible),
            'eligible_hash' => $eligibleHash,
            'redraw_seed' => Verity::sha256($entropy.$nonce.$personalisation),
            'index' => $pick['value'],
            'counter' => $pick['discarded'],
            'ticket' => $chosen['ticket'],
            'owner' => $chosen['owner'],
        ];
    }

    /**
     * The round a forfeit at $scheduledAt commits to, with the close's margins (§4.3): the round
     * $closeDelay seconds on, unless drand's own latest round ($latest, read $sinceLatest seconds
     * earlier) shows that isn't safely in the future; then the first round that is (late).
     * Non-decreasing in $scheduledAt, and always after it.
     *
     * @return array{planned:int, round:int, late:bool}
     */
    public static function round(int $scheduledAt, int $closeDelay, int $ahead, ?int $latest = null, float $sinceLatest = 0): array
    {
        $ahead = max(3, $ahead);
        $planned = Drand::roundAt($scheduledAt + max(0, $closeDelay));
        $earliest = Drand::roundAt($scheduledAt + $ahead);
        if ($latest !== null) {
            $earliest = max($earliest, $latest + 1 + (int) ceil(($ahead + max(0, $sinceLatest)) / Drand::PERIOD));
        }
        $late = $planned < $earliest;

        return ['planned' => $planned, 'round' => $late ? $earliest : $planned, 'late' => $late];
    }

    private static function assertN(int $n): void
    {
        if ($n < 1 || $n > self::MAX_N) {
            throw new VerityException('Redraw number must be 1 to 2^32 - 1.');
        }
    }
}
