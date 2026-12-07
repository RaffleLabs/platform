<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\Package;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Pricing\DefaultCatalog;
use Illuminate\Database\Seeder;

/**
 * Starting catalogue. Every price here can be changed in super-admin (Plans & add-ons);
 * null means "not decided yet". Safe to re-run: it never overwrites a price someone has edited.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        Plan::firstOrCreate(['key' => DefaultCatalog::PLAN['key']], DefaultCatalog::PLAN);
        foreach ([...DefaultCatalog::BUILD_PACKAGES, ...DefaultCatalog::PACKAGES] as $row) {
            Package::firstOrCreate(['key' => $row['key']], $row + ['is_active' => true, 'hosting_monthly_pence' => null, 'per_order_fee_pence' => 0, 'was_price_pence' => null]);
        }

        foreach ([
            ['key' => 'rmg_licensing', 'name' => 'META RMG licensing', 'price_pence' => DefaultCatalog::RMG_LICENSING_PENCE, 'billing' => 'one_off'],
            ['key' => 'priority_build', 'name' => 'Priority build', 'price_pence' => null, 'billing' => 'one_off'],
            ['key' => 'chargeback_tool', 'name' => 'Chargeback assistance tool', 'price_pence' => 20000, 'billing' => 'one_off'],
            ['key' => 'extra_game', 'name' => 'Extra instant-win game', 'price_pence' => 35000, 'billing' => 'one_off'],
            ['key' => 'custom_game', 'name' => 'Custom game build', 'price_pence' => 50000, 'billing' => 'one_off'],
            ['key' => 'advanced_reporting', 'name' => 'Advanced reporting', 'price_pence' => 50000, 'billing' => 'one_off'],
            ['key' => 'fully_managed', 'name' => 'Fully managed', 'price_pence' => 50000, 'billing' => 'monthly'],
            ['key' => 'marketing_support', 'name' => 'Marketing support', 'price_pence' => 49900, 'billing' => 'monthly', 'price_is_from' => true],
        ] as $i => $row) {
            Addon::firstOrCreate(['key' => $row['key']], $row + ['sort_order' => $i + 1]);
        }

        if (PlatformSetting::find('prices_include_vat') === null) {
            PlatformSetting::put('prices_include_vat', true);
        }
    }
}
