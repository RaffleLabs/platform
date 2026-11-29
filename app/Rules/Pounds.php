<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** An amount typed in pounds: "99", "2.49", "£1,995". Store it with App\Pricing\Money::parse(). */
class Pounds implements ValidationRule
{
    public function __construct(private int $maxPence = 100_000_000_00) {}

    public static function looksLikePounds(mixed $value): bool
    {
        return is_scalar($value) && (bool) preg_match('/^£?\s*(\d{1,3}(,\d{3})+|\d+)(\.\d{1,2})?$/u', trim((string) $value));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (! self::looksLikePounds($value)) {
            $fail('Enter an amount in pounds, e.g. 99 or 2.49.');

            return;
        }
        if ((float) str_replace(['£', ',', ' '], '', (string) $value) * 100 > $this->maxPence) {
            $fail('That amount is too large.');
        }
    }
}
