<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-operator settings for the selling tools: upsells in the basket and checkout (App\Storefront\Upsells),
 * which automatic customer emails are on (App\Storefront\Emails), and the cash wallet (App\Customers\CashWallet).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operators', function (Blueprint $t) {
            $t->json('upsell')->nullable();
            $t->json('emails')->nullable();
            $t->boolean('cash_wallet')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('operators', fn (Blueprint $t) => $t->dropColumn(['upsell', 'emails', 'cash_wallet']));
    }
};
