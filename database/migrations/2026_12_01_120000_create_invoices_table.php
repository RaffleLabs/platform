<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly invoices to operators (App\Billing): the plan's monthly price for the time the site was live, plus the
 * per-order fee for every paid order. The card used to pay them is saved with RaffleLabs' own Cashflows account
 * as a recurring payment, so only Cashflows' reference and the last four digits are kept here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('operator_id')->constrained()->cascadeOnDelete();
            $t->string('number', 20)->unique();
            $t->date('period_start');
            $t->date('period_end');
            $t->integer('monthly_pence')->default(0);
            $t->unsignedInteger('orders_count')->default(0);
            $t->integer('per_order_pence')->default(0);
            $t->integer('order_fees_pence')->default(0);
            $t->integer('total_pence')->default(0);
            $t->string('status', 12)->default('due'); // due | paid | failed | void
            $t->dateTime('due_at')->nullable();
            $t->dateTime('paid_at')->nullable();
            $t->string('paid_by', 20)->nullable(); // card | manual
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->dateTime('next_attempt_at')->nullable();
            $t->string('payment_job', 100)->nullable();
            $t->string('payment_reference', 100)->nullable();
            $t->string('last_error')->nullable();
            $t->timestamps();
            $t->unique(['operator_id', 'period_start']);
            $t->index(['status', 'next_attempt_at']);
        });

        Schema::table('operators', function (Blueprint $t) {
            $t->string('billing_card_job', 100)->nullable();
            $t->string('billing_card_pending_job', 100)->nullable();
            $t->string('billing_card_last4', 4)->nullable();
            $t->dateTime('billing_card_added_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::table('operators', fn (Blueprint $t) => $t->dropColumn(['billing_card_job', 'billing_card_pending_job', 'billing_card_last4', 'billing_card_added_at']));
    }
};
