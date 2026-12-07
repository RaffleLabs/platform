<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Upsell figures, baskets kept for reminder emails, the cash wallet and its withdrawals, a record of automatic
 * emails sent (so nobody gets the same one twice), and who's on the site right now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_lines', function (Blueprint $t) {
            $t->string('via', 20)->nullable(); // upsell place it was added from: basket | checkout | order
        });

        Schema::create('upsell_stats', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->string('place', 20);
            $t->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('impressions')->default(0);
            $t->unsignedInteger('clicks')->default(0);
            $t->unsignedInteger('purchases')->default(0);
            $t->unsignedInteger('revenue_pence')->default(0);
            $t->unique(['day', 'place', 'competition_id']);
        });

        Schema::create('saved_baskets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $t->json('lines');
            $t->timestamp('reminded_at')->nullable();
            $t->timestamps();
        });

        Schema::table('customers', function (Blueprint $t) {
            $t->integer('cash_pence')->default(0);
        });

        Schema::create('cash_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->integer('amount_pence');
            $t->string('reason'); // instant_win | withdrawal | withdrawal_returned | to_credit | adjustment
            $t->string('reference')->nullable();
            $t->integer('balance_after_pence');
            $t->string('note')->nullable();
            $t->timestamps();
            $t->index(['customer_id', 'created_at']);
        });

        Schema::create('withdrawals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('amount_pence');
            $t->string('status', 12)->default('requested'); // requested | paid | rejected
            $t->text('payout_details')->nullable(); // encrypted; removed once paid or rejected
            $t->string('note')->nullable();
            $t->unsignedBigInteger('handled_by')->nullable();
            $t->timestamp('handled_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });

        Schema::create('customer_emails', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 30); // welcome | closing_soon | draw_result | basket_reminder
            $t->string('key', 64)->default('');
            $t->timestamp('sent_at');
            $t->unique(['customer_id', 'kind', 'key']);
        });

        Schema::table('competitions', function (Blueprint $t) {
            $t->timestamp('results_emailed_at')->nullable();
        });

        Schema::create('site_presence', function (Blueprint $t) {
            $t->string('visitor', 40)->primary();
            $t->string('path', 191)->nullable();
            $t->timestamp('seen_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_presence');
        Schema::table('competitions', fn (Blueprint $t) => $t->dropColumn('results_emailed_at'));
        Schema::dropIfExists('customer_emails');
        Schema::dropIfExists('withdrawals');
        Schema::dropIfExists('cash_transactions');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('cash_pence'));
        Schema::dropIfExists('saved_baskets');
        Schema::dropIfExists('upsell_stats');
        Schema::table('order_lines', fn (Blueprint $t) => $t->dropColumn('via'));
    }
};
