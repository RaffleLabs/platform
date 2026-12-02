<?php

namespace App\Customers;

use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerNote;
use App\Models\Tenant\Order;
use App\Pricing\Money;
use Illuminate\Support\Carbon;

/**
 * Signs that a customer might be spending in a way that harms them (Voluntary Code of Good Practice for Prize
 * Draw Operators, 1.6). Each sign is worked out from what's already in the operator's database: spending against
 * their own limit, how fast spending is rising, how many cards they use, failed payments, late-night entries and
 * recent use of breaks. Nothing here blocks anyone by itself: it tells the operator who to check on, and the
 * operator decides what to do (1.7), with every step recorded as a customer note.
 */
class HarmSignals
{
    /** Spending in the last 30 days at or above this is always worth a look. */
    public const HIGH_SPEND_PENCE = 50000;

    /** @return list<array{key: string, label: string, detail: string}> */
    public function for(Customer $customer, ?Carbon $now = null): array
    {
        $now ??= now();
        $signs = [];
        $paid = fn () => Order::where('customer_id', $customer->id)->whereIn('status', ['paid', 'fulfilled']);

        if ($customer->monthly_limit_pence !== null && $customer->monthly_limit_pence > 0
            && $customer->spentThisMonth() >= (int) round($customer->monthly_limit_pence * 0.9)) {
            $signs[] = $this->sign('limit', 'Close to their own limit', 'Spent '.Money::format($customer->spentThisMonth()).' of their '.Money::format($customer->monthly_limit_pence).' monthly limit.');
        }

        $last30 = (int) $paid()->where('paid_at', '>=', $now->copy()->subDays(30))->sum('total_pence');
        $before = (int) $paid()->whereBetween('paid_at', [$now->copy()->subDays(120), $now->copy()->subDays(30)])->sum('total_pence');
        if ($last30 >= self::HIGH_SPEND_PENCE) {
            $signs[] = $this->sign('high_spend', 'High spending', Money::format($last30).' in the last 30 days.');
        }
        if ($last30 >= 10000 && $before > 0 && $last30 >= 3 * ($before / 3)) {
            $signs[] = $this->sign('rising', 'Spending rising fast', Money::format($last30).' in the last 30 days, against about '.Money::format((int) round($before / 3)).' a month before.');
        }

        // Counted in PHP, so the same code works on SQLite (local) and MySQL (production).
        $cards = $paid()->where('paid_at', '>=', $now->copy()->subDays(30))->whereNotNull('card_last4')
            ->get(['card_bin', 'card_last4'])->map(fn (Order $o) => $o->card_bin.'-'.$o->card_last4)->unique()->count();
        if ($cards >= 3) {
            $signs[] = $this->sign('cards', 'Several cards', "Paid with {$cards} different cards in the last 30 days.");
        }

        $failed = Order::where('customer_id', $customer->id)->where('status', 'failed')->where('created_at', '>=', $now->copy()->subDays(7))->count();
        if ($failed >= 5) {
            $signs[] = $this->sign('failed', 'Failed payments', "{$failed} failed payments in the last 7 days.");
        }

        $late = $paid()->where('paid_at', '>=', $now->copy()->subDays(30))->pluck('paid_at')
            ->filter(fn ($at) => $at && (int) $at->copy()->setTimezone(config('platform.timezone'))->format('G') < 5)->count();
        if ($late >= 5) {
            $signs[] = $this->sign('late', 'Late-night entries', "{$late} orders between midnight and 5am in the last 30 days.");
        }

        $breaks = CustomerNote::where('customer_id', $customer->id)->where('kind', 'break')->where('created_at', '>=', $now->copy()->subDays(90))->count();
        if ($breaks > 0 && ! $customer->isTakingABreak()) {
            $signs[] = $this->sign('break', 'Back from a break', 'Took '.($breaks === 1 ? 'a break' : "{$breaks} breaks").' in the last 90 days.');
        }

        return $signs;
    }

    /** @return array{key: string, label: string, detail: string} */
    private function sign(string $key, string $label, string $detail): array
    {
        return ['key' => $key, 'label' => $label, 'detail' => $detail];
    }
}
