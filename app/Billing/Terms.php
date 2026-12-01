<?php

namespace App\Billing;

use App\Models\Operator;

/**
 * What an operator pays RaffleLabs each month: the plan's monthly price and per-order fee. Sites still on an
 * older done-for-you deal without a plan pay that package's hosting and per-order fee instead.
 */
final class Terms
{
    public function __construct(public readonly ?int $monthlyPence, public readonly int $perOrderPence) {}

    public static function for(Operator $operator): self
    {
        $operator->loadMissing(['plan', 'package']);
        if ($operator->plan) {
            return new self($operator->plan->monthly_price_pence, (int) ($operator->plan->per_order_fee_pence ?? 0));
        }

        return new self($operator->package?->hosting_monthly_pence, (int) ($operator->package?->per_order_fee_pence ?? 0));
    }
}
