<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refunds made from the dashboard (App\Orders\RefundOrder) and competitions cancelled before their draw
 * (App\Competitions\CancelCompetition).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->unsignedInteger('refunded_pence')->default(0);
            $t->unsignedInteger('refunded_card_pence')->default(0);
            $t->unsignedInteger('refunded_credit_pence')->default(0);
        });
        Schema::table('order_lines', function (Blueprint $t) {
            // status gains 'withdrawn': refunded while the competition was open, so its tickets went back on sale.
            $t->timestamp('refunded_at')->nullable();
            $t->unsignedInteger('refunded_pence')->default(0);
            $t->string('refund_note')->nullable();
        });
        Schema::table('competitions', function (Blueprint $t) {
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason', 300)->nullable();
            $t->string('cancel_refund_method', 10)->nullable(); // original | credit
            $t->json('cancel_report')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('competitions', fn (Blueprint $t) => $t->dropColumn(['cancelled_at', 'cancel_reason', 'cancel_refund_method', 'cancel_report']));
        Schema::table('order_lines', fn (Blueprint $t) => $t->dropColumn(['refunded_at', 'refunded_pence', 'refund_note']));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['refunded_pence', 'refunded_card_pence', 'refunded_credit_pence']));
    }
};
