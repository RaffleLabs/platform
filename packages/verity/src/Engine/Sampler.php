<?php

namespace RaffleLabs\Verity\Engine;

/**
 * VERITY-2 integer sampling and shuffling from an HMAC_DRBG stream.
 *
 * below(n): NIST SP 800-90A Rev. 1 Appendix A.5.1, the Simple Discard Method.
 *     m = number of bits in n - 1;  b = ceil(m / 8)
 *     repeat: c = the leftmost m bits of Generate(b bytes), as a big-endian integer
 *             if c < n: return c          (otherwise discard c and repeat)
 * Every c in 0 .. 2^m - 1 is equally likely and only c < n is kept, so every value
 * in 0 .. n - 1 has probability exactly 1/n (no modulo bias). Since 2^(m-1) < n <= 2^m,
 * each attempt is kept with probability n / 2^m > 1/2. n = 1 needs no randomness: 0.
 *
 * firstK(N, k): the first k positions of a Fisher–Yates (Durstenfeld) shuffle of
 * 0 .. N-1, run forwards: for i = 0 .. k-1: j = i + below(N - i); swap a[i], a[j].
 * Stopping after k steps gives exactly the first k entries of the full shuffle, so
 * every ordered choice of k distinct values is equally likely (N! / (N-k)! outcomes).
 */
final class Sampler
{
    /** Largest range: 2^48, the same as VERITY-1 (6 bytes per attempt at most). */
    public const MAX_N = 281474976710656;

    /** Attempts before giving up. Each is kept with probability > 1/2, so failing is < 2^-256. */
    public const MAX_ATTEMPTS = 256;

    /** @return array{value:int, discarded:int} */
    public static function below(HmacDrbg $drbg, int $n): array
    {
        if ($n < 1 || $n > self::MAX_N) {
            throw new VerityException('Cannot sample from an empty range.');
        }
        if ($n === 1) {
            return ['value' => 0, 'discarded' => 0];
        }
        $m = self::bitLength($n - 1);
        $bytes = intdiv($m + 7, 8);
        $shift = 8 * $bytes - $m;
        for ($a = 0; $a < self::MAX_ATTEMPTS; $a++) {
            $c = 0;
            foreach (unpack('C*', $drbg->generate($bytes)) as $byte) {
                $c = $c * 256 + $byte;
            }
            $c >>= $shift; // keep the leftmost m bits
            if ($c < $n) {
                return ['value' => $c, 'discarded' => $a];
            }
        }
        throw new VerityException('Sampling did not converge.');
    }

    /**
     * The first $k values of a Fisher–Yates shuffle of 0 .. $n-1 (a sparse map, so a
     * million-ticket range costs only k steps).
     *
     * @return array<int, array{value:int, discarded:int}>
     */
    public static function firstK(HmacDrbg $drbg, int $n, int $k): array
    {
        if ($k < 0 || $k > $n) {
            throw new VerityException('Cannot choose more values than there are.');
        }
        $swapped = []; // position => value, where it differs from the identity
        $out = [];
        for ($i = 0; $i < $k; $i++) {
            $s = self::below($drbg, $n - $i);
            $j = $i + $s['value'];
            $atI = $swapped[$i] ?? $i;
            $atJ = $swapped[$j] ?? $j;
            $swapped[$j] = $atI;
            $swapped[$i] = $atJ;
            $out[] = ['value' => $atJ, 'discarded' => $s['discarded']];
        }

        return $out;
    }

    public static function bitLength(int $x): int
    {
        $bits = 0;
        while ($x > 0) {
            $bits++;
            $x = intdiv($x, 2);
        }

        return $bits;
    }
}
