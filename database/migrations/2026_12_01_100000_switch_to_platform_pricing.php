<?php

use App\Models\Operator;
use App\Models\Package;
use App\Models\Plan;
use App\Pricing\DefaultCatalog;
use Illuminate\Database\Migrations\Migration;

/**
 * December 2026 pricing: every site is on one plan (£80 a month plus 10p per paid order), and the package is only
 * the one-off setup choice: do it yourself (free), we build it from the template (£1,750), bespoke design (£3,999)
 * or bespoke features (quoted). The old plans and packages are switched off, never deleted or re-priced, so sites
 * already on them keep their terms. firstOrCreate: prices edited in super-admin are never overwritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        $plan = Plan::firstOrCreate(['key' => DefaultCatalog::PLAN['key']], DefaultCatalog::PLAN);
        Plan::whereKeyNot($plan->id)->where('is_active', true)->get()->each(fn (Plan $p) => $p->update(['is_active' => false]));

        $keys = [];
        foreach (DefaultCatalog::PACKAGES as $row) {
            Package::firstOrCreate(['key' => $row['key']], $row + ['is_active' => true, 'hosting_monthly_pence' => null, 'per_order_fee_pence' => 0, 'was_price_pence' => null]);
            $keys[] = $row['key'];
        }
        Package::whereNotIn('key', $keys)->where('is_active', true)->get()->each(fn (Package $p) => $p->update(['is_active' => false]));

        // Sites without a plan go on the new one; sites on an older deal keep it until it's changed in super-admin.
        Operator::whereNull('plan_id')->get()->each(fn (Operator $o) => $o->forceFill(['plan_id' => $plan->id])->save());
    }

    public function down(): void
    {
        // Switching plans back on is a pricing decision, made in super-admin.
    }
};
