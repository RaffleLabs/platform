<?php

namespace App\Storefront;

use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use Illuminate\Support\Facades\DB;

/**
 * VIP levels: the operator's tiers (name, minimum spend, perk) and where a customer sits, by what they've paid for
 * entries over all time (card and site credit). Shown on the customer's account page.
 */
final class VipLevel
{
    /** @return array{tier: array{name: string, min_pence: int, perk: string}, next: array{name: string, min_pence: int, perk: string}|null, spent_pence: int, progress: int, tiers: list<array{name: string, min_pence: int, perk: string}>} */
    public static function for(Customer $customer, Theme $theme): array
    {
        $tiers = array_values($theme->get('vip_tiers'));
        $spent = (int) Order::where('customer_id', $customer->id)->where('status', 'fulfilled')
            ->sum(DB::raw('total_pence + credit_applied_pence'));

        $current = $tiers[0];
        $next = null;
        foreach ($tiers as $i => $t) {
            if ($spent >= $t['min_pence']) {
                $current = $t;
                $next = $tiers[$i + 1] ?? null;
            }
        }
        $progress = $next ? (int) floor(100 * ($spent - $current['min_pence']) / max(1, $next['min_pence'] - $current['min_pence'])) : 100;

        return ['tier' => $current, 'next' => $next, 'spent_pence' => $spent, 'progress' => max(0, min(100, $progress)), 'tiers' => $tiers];
    }
}
