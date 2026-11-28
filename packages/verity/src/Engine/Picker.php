<?php

namespace RaffleLabs\Verity\Engine;

/**
 * Deterministic, unbiased integer sampling from an HMAC stream.
 *
 * sample(key, label, n): for counter c = 0, 1, 2 ...
 *     h = HMAC-SHA256(key, "{label}|{c}")
 *     x = first 12 hex chars of h as an integer (0 .. 2^48-1)
 *     limit = floor(2^48 / n) * n
 *     if x < limit: return x mod n            (otherwise reject and try c+1)
 */
final class Picker
{
    public static function sample(#[\SensitiveParameter] string $key, string $label, int $n): array
    {
        if ($n < 1 || $n > Verity::SAMPLE_SPACE) {
            throw new VerityException('Cannot sample from an empty range.');
        }
        $limit = intdiv(Verity::SAMPLE_SPACE, $n) * $n;
        for ($c = 0; $c < 1000; $c++) {
            $h = Verity::hmac($key, $label.'|'.$c);
            $x = hexdec(substr($h, 0, 12));
            if ($x < $limit) {
                return ['value' => $x % $n, 'counter' => $c, 'hmac' => $h];
            }
        }
        // Probability of reaching here is < 2^-1000 for any sane n.
        throw new VerityException('Sampling did not converge.');
    }
}
