<?php

namespace App\Pricing;

final class Money
{
    /** "£1,995", "£2.49", "25p"; null shows as the "not set" label. */
    public static function format(?int $pence, string $unset = 'Price coming soon'): string
    {
        if ($pence === null) {
            return $unset;
        }
        if ($pence < 100 && $pence > 0) {
            return $pence.'p';
        }
        $pounds = $pence / 100;

        return '£'.number_format($pounds, $pence % 100 === 0 ? 0 : 2);
    }

    /** Parses what an admin types ("1995", "£1,995.00", "0.49") into pence. Empty means not set. */
    public static function parse(null|string|int|float $input): ?int
    {
        if ($input === null || trim((string) $input) === '') {
            return null;
        }
        $clean = str_replace(['£', ',', ' '], '', (string) $input);
        if (! is_numeric($clean) || (float) $clean < 0) {
            throw new \InvalidArgumentException("Not a valid amount: {$input}");
        }

        return (int) round(((float) $clean) * 100);
    }
}
