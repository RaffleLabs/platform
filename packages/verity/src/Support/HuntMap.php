<?php

namespace RaffleLabs\Verity\Support;

use RaffleLabs\Verity\Engine\HmacDrbg;
use RaffleLabs\Verity\Engine\Sampler;
use RaffleLabs\Verity\Engine\VerityException;

/**
 * VERITY-HUNT-1 (spec §18): which prize sits behind each number on a hunt board.
 *
 * A hunt has its own secret seed S (32 bytes, 64 lowercase hex), separate from the competition's server seed so the
 * map stays secret while players are still claiming after the draw. Before any ticket is issued the host commits to
 * SHA-256(S hex), the prize list and the board size N (= the number of symbol prizes in the instant-win table).
 *
 *   HMAC_DRBG(entropy = S, nonce = SHA-256("VERITY-HUNT-1|nonce|" ref), personalisation = "VERITY-HUNT-1|" ref)
 *   order = Sampler::firstK(drbg, N, N)                      a uniform shuffle of 0 … N-1
 *   number j (1 … N) holds prize order[j-1] + 1             prizes are numbered 1 … N in list order
 *
 * Pure: the same seed, ref and size always give the same map. Built only from the reviewed engine's HmacDrbg and
 * Sampler (src/Engine is unchanged). The host-facing service is Services\Hunts.
 */
final class HuntMap
{
    public const SPEC = 'VERITY-HUNT-1';

    /** @return list<int> index j-1 => the prize (1 … N) behind number j */
    public static function map(string $seedHex, string $ref, int $size): array
    {
        if (! preg_match('/^[0-9a-f]{64}$/', $seedHex)) {
            throw new VerityException('A hunt seed must be 64 lowercase hex characters.');
        }
        if ($size < 1 || $size > 10000) {
            throw new VerityException('A hunt board has 1 to 10,000 numbers.');
        }
        $drbg = new HmacDrbg((string) hex2bin($seedHex), hash('sha256', self::SPEC.'|nonce|'.$ref, true), self::SPEC.'|'.$ref);

        return array_map(fn ($p) => (int) $p['value'] + 1, Sampler::firstK($drbg, $size, $size));
    }

    /**
     * The prize list's fingerprint: "{index}|{value_pence}|{name}" per prize, in list order, joined by "\n".
     *
     * @param  list<array{name:string, value_pence:int}>  $prizes
     */
    public static function prizesHash(string $ref, string $symbol, array $prizes): string
    {
        $lines = [];
        foreach (array_values($prizes) as $i => $p) {
            $lines[] = ($i + 1).'|'.(int) $p['value_pence'].'|'.(string) $p['name'];
        }

        return hash('sha256', self::SPEC.'|prizes|'.$ref.'|'.$symbol.'|'.count($prizes)."\n".implode("\n", $lines));
    }

    public static function commitment(string $seedHex): string
    {
        return hash('sha256', $seedHex);
    }
}
