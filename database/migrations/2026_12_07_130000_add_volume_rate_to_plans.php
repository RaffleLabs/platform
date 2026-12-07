<?php

use App\Pricing\Catalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An optional lower per-order fee for busy sites: orders past volume_threshold_orders in a month are charged
 * volume_fee_pence instead. Both blank (the default): one rate for every order, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $t) {
            $t->unsignedInteger('volume_threshold_orders')->nullable();
            $t->unsignedInteger('volume_fee_pence')->nullable();
        });
        Catalog::flush();
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $t) => $t->dropColumn(['volume_threshold_orders', 'volume_fee_pence']));
    }
};
