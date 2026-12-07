<?php

namespace App\Billing;

use App\Models\Operator;

/**
 * What an operator pays RaffleLabs each month: the plan's monthly price and per-order fee. Sites still on an
 * older done-for-you deal without a plan pay that package's hosting and per-order fee instead.
 */
final class Terms
{
    public function __construct(
        public readonly ?int $monthlyPence,
        public readonly int $perOrderPence,
        public readonly ?int $volumeThreshold = null,
        public readonly ?int $volumeFeePence = null,
    ) {}

    /** The month's per-order fees: the plan's rate, then the volume rate for orders past the threshold. */
    public function orderFees(int $orders, int $atRecordedRates): int
    {
        if ($this->volumeThreshold === null || $this->volumeFeePence === null || $orders <= $this->volumeThreshold) {
            return $atRecordedRates;
        }
        $first = $orders > 0 ? intdiv($atRecordedRates * $this->volumeThreshold, $orders) : 0;

        return $first + ($orders - $this->volumeThreshold) * $this->volumeFeePence;
    }

    public static function for(Operator $operator): self
    {
        $operator->loadMissing(['plan', 'package']);
        if ($operator->plan) {
            return new self($operator->plan->monthly_price_pence, (int) ($operator->plan->per_order_fee_pence ?? 0),
                $operator->plan->volume_threshold_orders, $operator->plan->volume_fee_pence);
        }

        return new self($operator->package?->hosting_monthly_pence, (int) ($operator->package?->per_order_fee_pence ?? 0));
    }
}
