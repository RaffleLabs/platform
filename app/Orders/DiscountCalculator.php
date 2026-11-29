<?php

namespace App\Orders;

use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\DiscountCode;
use App\Models\Tenant\DiscountRedemption;
use App\Pricing\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Whether a discount code can be used on a basket, and how much it takes off. */
class DiscountCalculator
{
    public function find(?string $code): ?DiscountCode
    {
        $code = Str::upper(trim((string) $code));

        return $code === '' ? null : DiscountCode::where('code', $code)->first();
    }

    /**
     * @param  Collection<int, array{competition:Competition, total_pence:int}>  $lines
     *
     * @throws ValidationException
     */
    public function amount(DiscountCode $code, Collection $lines, ?Customer $customer): int
    {
        $fail = fn (string $m) => throw ValidationException::withMessages(['discount' => $m]);

        if (! $code->is_active || ($code->starts_at && $code->starts_at->isFuture())) {
            $fail('That code isn’t valid.');
        }
        if ($code->ends_at && $code->ends_at->isPast()) {
            $fail('That code has expired.');
        }
        if ($code->max_uses !== null && $code->uses >= $code->max_uses) {
            $fail('That code has been used up.');
        }
        if ($customer && $code->once_per_customer && DiscountRedemption::where('discount_code_id', $code->id)->where('customer_id', $customer->id)->exists()) {
            $fail('You’ve already used that code.');
        }
        $applicable = $code->competition_id
            ? (int) $lines->filter(fn ($l) => $l['competition']->id === $code->competition_id)->sum('total_pence')
            : (int) $lines->sum('total_pence');
        if ($code->competition_id && $applicable === 0) {
            $fail('That code is for '.($code->competition?->title ?? 'another competition').'.');
        }
        if ($applicable < $code->min_spend_pence) {
            $fail('Spend '.Money::format($code->min_spend_pence).' or more to use that code.');
        }

        $amount = $code->type === 'percent' ? intdiv($applicable * min(100, $code->value), 100) : $code->value;

        return max(0, min($amount, $applicable));
    }
}
