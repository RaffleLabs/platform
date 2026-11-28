<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\Package;
use App\Models\Plan;
use App\Models\PlatformSetting;
use Illuminate\Database\Seeder;

/**
 * Starting catalogue. Every price here can be changed in super-admin (Plans & add-ons);
 * null means "not decided yet". Safe to re-run: it never overwrites a price someone has edited.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['key' => 'starter', 'name' => 'Starter', 'sort_order' => 1, 'features' => ['Storefront in your colours', 'Unlimited competitions', 'Live and auto draws', 'Wallets and withdrawals']],
            ['key' => 'growth', 'name' => 'Growth', 'sort_order' => 2, 'features' => ['Everything in Starter', 'Instant wins and all games', 'Club, loyalty and affiliates', 'Advanced reports']],
            ['key' => 'scale', 'name' => 'Scale', 'sort_order' => 3, 'features' => ['Everything in Growth', 'Lowest per-order fee', 'Priority support']],
        ] as $row) {
            Plan::firstOrCreate(['key' => $row['key']], $row + ['monthly_price_pence' => null, 'per_order_fee_pence' => null]);
        }

        foreach ([
            ['key' => 'starter', 'name' => 'Starter', 'sort_order' => 1, 'setup_price_pence' => 199500, 'hosting_monthly_pence' => 9900,
                'includes' => ['Template design & build', 'Live draw winner reveal', 'Auto draws', 'Discount codes', 'Responsible-play controls', 'Admin dashboard & basic reporting', 'Payment gateway setup', 'Facebook (Meta) RMG licence application']],
            ['key' => 'growth', 'name' => 'Growth', 'sort_order' => 2, 'setup_price_pence' => 249500, 'was_price_pence' => 299900, 'hosting_monthly_pence' => 9900,
                'includes' => ['Everything in Starter', 'Instant wins', 'Site credit & player wallets', 'Instant-win mini games']],
            ['key' => 'bespoke', 'name' => 'Bespoke', 'sort_order' => 3, 'setup_price_pence' => null, 'hosting_monthly_pence' => 9900,
                'includes' => ['Everything in Growth', 'Fully bespoke design & layouts', 'Specialised feature development', 'Custom game types', 'Advanced reporting & analytics', 'Priority onboarding & dedicated support', 'Marketing & compliance guidance']],
        ] as $row) {
            Package::firstOrCreate(['key' => $row['key']], $row + ['per_order_fee_pence' => 0]);
        }

        foreach ([
            ['key' => 'rmg_licensing', 'name' => 'META RMG licensing', 'price_pence' => 50000, 'billing' => 'one_off'],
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
