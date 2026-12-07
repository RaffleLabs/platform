<?php

use App\Models\Addon;
use App\Models\Package;
use App\Pricing\Catalog;
use App\Pricing\DefaultCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * December 2026, second thoughts: the build packages from the live site (Starter, Growth, Bespoke) stay our main
 * offer, and pay-monthly sits beside them. Packages get a kind ("build" or "platform"). The build packages switched
 * off on 1 December come back on; any price edited in super-admin since is left alone. META RMG licensing is
 * £1,000, as on the live site, unless someone has already changed it from the old £500.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('packages', 'kind')) {
            Schema::table('packages', function (Blueprint $table) {
                $table->string('kind', 20)->default('platform')->after('key');
            });
        }

        foreach (DefaultCatalog::BUILD_PACKAGES as $row) {
            $package = Package::firstOrCreate(['key' => $row['key']], $row + ['is_active' => true, 'was_price_pence' => null]);
            // They were switched off, so their wording comes back as on the live site; prices are left as they are.
            $package->forceFill(['kind' => 'build', 'is_active' => true, 'sort_order' => $row['sort_order'], 'name' => $row['name'], 'description' => $row['description'], 'includes' => $row['includes']])->save();
        }
        foreach (DefaultCatalog::PACKAGES as $row) {
            Package::where('key', $row['key'])->update(['kind' => 'platform', 'sort_order' => $row['sort_order']]);
        }

        Addon::where('key', 'rmg_licensing')->where('price_pence', 50000)->update(['price_pence' => DefaultCatalog::RMG_LICENSING_PENCE]);

        Catalog::flush();
    }

    public function down(): void
    {
        // Switching packages off again is a pricing decision, made in super-admin.
    }
};
