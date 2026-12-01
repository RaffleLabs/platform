<?php

namespace App\Payments\Cards;

/** What a payment provider told us about the card used. Never the full number: at most the first six and last four digits. */
final class CardDetails
{
    public const FUNDING = ['credit', 'debit', 'prepaid', 'charge'];

    public function __construct(
        public readonly ?string $funding = null,
        public readonly ?string $bin = null,
        public readonly ?string $last4 = null,
        public readonly ?string $scheme = null,
    ) {}

    /** Credit and charge cards both lend the customer money, so both count as credit cards. */
    public function isCredit(): bool
    {
        return in_array($this->funding, ['credit', 'charge'], true);
    }

    public function withFunding(?string $funding): self
    {
        return new self($funding, $this->bin, $this->last4, $this->scheme);
    }

    /** "credit", "Credit Card", "DEBIT", "deferred_debit" … to credit | debit | prepaid | charge | null. */
    public static function normaliseFunding(mixed $value): ?string
    {
        $v = strtolower(trim((string) $value));

        return match (true) {
            $v === '' => null,
            str_contains($v, 'deferred') || str_contains($v, 'charge') => 'charge',
            str_contains($v, 'prepaid') => 'prepaid',
            str_contains($v, 'debit') => 'debit',
            str_contains($v, 'credit') => 'credit',
            default => null,
        };
    }

    /**
     * Pulls the first six and last four digits out of a masked number such as "400000******0002" or
     * "************9909". Anything that isn't a masked number gives nothing.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function fromMasked(?string $masked): array
    {
        $m = preg_replace('/\s+/', '', (string) $masked);
        if (! preg_match('/^(\d{0,8})[*xX•.]{2,}(\d{4})$/', $m, $parts)) {
            return [null, null];
        }

        return [strlen($parts[1]) >= 6 ? substr($parts[1], 0, 6) : null, $parts[2]];
    }
}
