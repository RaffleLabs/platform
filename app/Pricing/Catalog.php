<?php

namespace App\Pricing;

use App\Models\Addon;
use App\Models\Package;
use App\Models\Plan;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;

/**
 * The single source of truth for everything RaffleLabs sells.
 * The pricing page, sign-up, operator billing and super-admin all read from here,
 * so a price changed in super-admin shows everywhere straight away.
 */
class Catalog
{
    private const KEY = 'pricing_catalog:v2';

    public static function flush(): void
    {
        Cache::forget(self::KEY);
    }

    /** @return array{plans: array, packages: array, addons: array, vat_inclusive: bool} */
    public function public(): array
    {
        return Cache::rememberForever(self::KEY, fn () => [
            'plans' => Plan::where('is_active', true)->orderBy('sort_order')->get()->map(fn (Plan $p) => [
                'key' => $p->key, 'name' => $p->name, 'description' => $p->description,
                'monthly_price_pence' => $p->monthly_price_pence, 'per_order_fee_pence' => $p->per_order_fee_pence,
                'monthly_price' => Money::format($p->monthly_price_pence),
                'per_order_fee' => Money::format($p->per_order_fee_pence),
                'volume_threshold_orders' => $p->volume_threshold_orders,
                'volume_fee_pence' => $p->volume_fee_pence,
                'volume_fee' => $p->volume_fee_pence !== null ? Money::format($p->volume_fee_pence) : null,
                'features' => $p->features ?? [],
            ])->all(),
            'packages' => Package::where('is_active', true)->orderBy('sort_order')->get()->map(fn (Package $p) => [
                'key' => $p->key, 'kind' => $p->kind ?? 'platform', 'name' => $p->name, 'description' => $p->description,
                'setup_price_pence' => $p->setup_price_pence, 'was_price_pence' => $p->was_price_pence,
                'setup_price' => Money::format($p->setup_price_pence, 'Let’s talk'),
                'was_price' => $p->was_price_pence ? Money::format($p->was_price_pence) : null,
                'hosting_monthly_pence' => $p->hosting_monthly_pence,
                'hosting_monthly' => Money::format($p->hosting_monthly_pence),
                'per_order_fee' => $p->per_order_fee_pence ? Money::format($p->per_order_fee_pence) : '0p',
                'includes' => $p->includes ?? [],
            ])->all(),
            'addons' => Addon::where('is_active', true)->orderBy('sort_order')->get()->map(fn (Addon $a) => [
                'key' => $a->key, 'name' => $a->name, 'description' => $a->description, 'billing' => $a->billing,
                'price_pence' => $a->price_pence,
                'price' => ($a->price_is_from && $a->price_pence !== null ? 'From ' : '').Money::format($a->price_pence, 'Quoted').($a->billing === 'monthly' && $a->price_pence !== null ? '/month' : ''),
            ])->all(),
            'vat_inclusive' => (bool) PlatformSetting::get('prices_include_vat', true),
        ]);
    }
}
