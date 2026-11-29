<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Discount codes, sale prices and bundles, referrals, and customers' own spending controls. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // stored upper case
            $table->string('description')->nullable();
            $table->string('type'); // percent | fixed
            $table->unsignedInteger('value'); // percent: whole percent · fixed: pence
            $table->unsignedInteger('min_spend_pence')->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->boolean('once_per_customer')->default(true);
            $table->foreignId('competition_id')->nullable()->constrained()->nullOnDelete(); // only for this competition
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('discount_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discount_code_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained();
            $table->unsignedInteger('amount_pence');
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('discount_code_id')->nullable()->after('subtotal_pence')->constrained()->nullOnDelete();
            $table->unsignedInteger('discount_pence')->default(0)->after('discount_code_id');
        });

        Schema::table('competitions', function (Blueprint $table) {
            // What the operator charges. The published ticket price (Verity's terms) never changes; these only
            // ever make tickets cheaper.
            $table->unsignedInteger('sale_price_pence')->nullable()->after('cash_alternative_pence');
            $table->timestamp('sale_ends_at')->nullable()->after('sale_price_pence');
            $table->json('bundles')->nullable()->after('sale_ends_at'); // [{quantity, price_pence}] e.g. 10 for £8
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('referral_code')->nullable()->unique()->after('marketing_opt_in');
            $table->foreignId('referred_by_id')->nullable()->after('referral_code')->constrained('customers')->nullOnDelete();
            $table->unsignedInteger('monthly_limit_pence')->nullable()->after('referred_by_id'); // their own spending limit
            $table->timestamp('limit_change_after')->nullable()->after('monthly_limit_pence'); // raising a limit waits 24h
            $table->unsignedInteger('pending_limit_pence')->nullable()->after('limit_change_after');
            $table->timestamp('excluded_until')->nullable()->after('pending_limit_pence'); // "take a break"
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['referral_code', 'referred_by_id', 'monthly_limit_pence', 'limit_change_after', 'pending_limit_pence', 'excluded_until']));
        Schema::table('competitions', fn (Blueprint $t) => $t->dropColumn(['sale_price_pence', 'sale_ends_at', 'bundles']));
        Schema::table('orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('discount_code_id');
            $t->dropColumn('discount_pence');
        });
        Schema::dropIfExists('discount_redemptions');
        Schema::dropIfExists('discount_codes');
    }
};
