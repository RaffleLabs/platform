<?php

namespace App\Billing;

use App\Models\Invoice;
use App\Models\Operator;
use App\Models\PlatformFee;
use Carbon\CarbonImmutable;

/**
 * Works out what an operator owes for a month (UK time) and raises the invoice:
 *  - the plan's monthly price, from the day the site went live (the first month is charged for the days it was
 *    live; nothing before it goes live);
 *  - the per-order fee for every paid order (recorded as PlatformFee when the order was fulfilled).
 * Safe to run again: one invoice per site per month.
 */
class Invoicer
{
    /** @return array{monthly_pence: int, orders_count: int, per_order_pence: int, order_fees_pence: int, total_pence: int} */
    public function amounts(Operator $operator, CarbonImmutable $monthStart, ?CarbonImmutable $upTo = null): array
    {
        $zone = config('platform.timezone');
        $start = $monthStart->setTimezone($zone)->startOfMonth();
        $end = $start->endOfMonth();
        $until = $upTo ? min($upTo->setTimezone($zone), $end) : $end;
        $terms = Terms::for($operator);

        $monthly = 0;
        $live = $operator->went_live_at?->setTimezone($zone);
        if ($live !== null && $live->lte($end) && $terms->monthlyPence) {
            $days = $start->daysInMonth;
            $liveDays = $live->lt($start) ? $days : $days - $live->startOfDay()->diffInDays($start, true);
            $monthly = (int) round($terms->monthlyPence * min($days, max(0, $liveDays)) / $days);
        }

        $fees = PlatformFee::where('operator_id', $operator->id)
            ->whereBetween('charged_at', [$start->utc(), $until->utc()])
            ->selectRaw('count(*) as n, coalesce(sum(fee_pence), 0) as pence')->first();
        $orderFees = $terms->orderFees((int) ($fees->n ?? 0), (int) ($fees->pence ?? 0));

        return [
            'monthly_pence' => $monthly,
            'orders_count' => (int) ($fees->n ?? 0),
            'per_order_pence' => $terms->perOrderPence,
            'order_fees_pence' => $orderFees,
            'total_pence' => $monthly + $orderFees,
        ];
    }

    /** Raises the invoice for the month starting $monthStart, or returns the one already raised (null if nothing is owed). */
    public function raise(Operator $operator, CarbonImmutable $monthStart): ?Invoice
    {
        $start = $monthStart->setTimezone(config('platform.timezone'))->startOfMonth();
        $existing = Invoice::where('operator_id', $operator->id)->whereDate('period_start', $start->toDateString())->first();
        if ($existing) {
            return $existing;
        }
        $amounts = $this->amounts($operator, $start);
        if ($amounts['total_pence'] <= 0) {
            return null;
        }

        return Invoice::create($amounts + [
            'operator_id' => $operator->id,
            'number' => sprintf('RL-%s-%04d', $start->format('Ym'), $operator->id),
            'period_start' => $start->toDateString(),
            'period_end' => $start->endOfMonth()->toDateString(),
            'status' => 'due',
            'due_at' => now(),
            'next_attempt_at' => now(),
        ]);
    }
}
