<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The card a payment was made with (type, first six and last four digits: never the full number), what the
 * payment provider needs for the payment page on the operator's own site, and whether a refund is still owed.
 * Card type drives the credit card rules (App\Payments\CardPolicy).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->string('card_funding', 12)->nullable()->after('gateway_payment_reference');
            $t->string('card_bin', 8)->nullable()->after('card_funding');
            $t->string('card_last4', 4)->nullable()->after('card_bin');
            $t->text('gateway_data')->nullable()->after('card_last4');
            $t->string('refund_status', 12)->nullable()->after('failure_reason');
            $t->index(['customer_id', 'card_funding', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['customer_id', 'card_funding', 'paid_at']);
            $t->dropColumn(['card_funding', 'card_bin', 'card_last4', 'gateway_data', 'refund_status']);
        });
    }
};
