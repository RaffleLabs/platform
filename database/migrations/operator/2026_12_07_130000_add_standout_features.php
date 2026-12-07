<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Influencer and affiliate links (App\Growth\Affiliates), mystery-box competitions, push subscriptions for the
 * installable app (App\Storefront\Push), the members' club (App\Growth\Membership) and outgoing webhooks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('code', 30)->unique();
            $t->string('email')->nullable();
            $t->string('commission_type', 10)->default('percent'); // percent | fixed
            $t->unsignedInteger('commission_value')->default(10); // percent, or pence per order
            $t->unsignedSmallInteger('window_days')->default(30); // orders by customers they brought, for this long after sign-up
            $t->unsignedInteger('clicks')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('affiliate_payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('affiliate_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('amount_pence');
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('affiliate_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('affiliate_commission_pence')->default(0);
        });
        Schema::table('customers', function (Blueprint $t) {
            $t->foreignId('affiliate_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('competitions', function (Blueprint $t) {
            $t->boolean('is_mystery_box')->default(false); // every ticket wins one prize from the pool
        });

        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('endpoint', 500)->unique();
            $t->string('p256dh', 120);
            $t->string('auth', 60);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('membership_plans', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->string('description', 300)->nullable();
            $t->unsignedInteger('price_pence'); // charged every month
            $t->unsignedInteger('credit_pence'); // site credit added every month
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('memberships', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('membership_plan_id')->constrained();
            $t->string('status', 12)->default('pending'); // pending | active | past_due | cancelled
            $t->string('gateway', 20);
            $t->text('gateway_data')->nullable(); // encrypted: the provider's references for repeat payments
            $t->string('card_last4', 4)->nullable();
            $t->timestamp('current_period_ends_at')->nullable();
            $t->timestamp('cancel_at_period_end')->nullable();
            $t->unsignedTinyInteger('failed_attempts')->default(0);
            $t->timestamps();
            $t->index(['status', 'current_period_ends_at']);
        });
        Schema::create('membership_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('amount_pence');
            $t->string('status', 12); // paid | failed
            $t->string('reference')->nullable();
            $t->timestamps();
        });

        Schema::create('webhooks', function (Blueprint $t) {
            $t->id();
            $t->string('url', 500);
            $t->string('secret', 64);
            $t->json('events');
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_success_at')->nullable();
            $t->timestamp('last_failure_at')->nullable();
            $t->string('last_error', 300)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhooks');
        Schema::dropIfExists('membership_payments');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('membership_plans');
        Schema::dropIfExists('push_subscriptions');
        Schema::table('competitions', fn (Blueprint $t) => $t->dropColumn('is_mystery_box'));
        Schema::table('customers', fn (Blueprint $t) => $t->dropConstrainedForeignId('affiliate_id'));
        Schema::table('orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('affiliate_id');
            $t->dropColumn('affiliate_commission_pence');
        });
        Schema::dropIfExists('affiliate_payouts');
        Schema::dropIfExists('affiliates');
    }
};
