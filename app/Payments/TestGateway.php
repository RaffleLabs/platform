<?php

namespace App\Payments;

use App\Models\Operator;
use App\Models\Tenant\Order;

/**
 * The built-in test checkout: no money moves. The customer lands on a page on the operator's own site with
 * "Pay" and "Decline" buttons (TestPaymentController), which records the outcome on the order. Only
 * available while the operator's payment provider is "test".
 */
class TestGateway implements Gateway
{
    public const PAID = 'test-paid';

    public const DECLINED = 'test-declined';

    public function start(Order $order, Operator $operator, string $returnUrl): string
    {
        $order->forceFill(['gateway' => 'test', 'gateway_reference' => 'test-'.$order->reference])->save();

        return url('/checkout/test-payment/'.$order->reference);
    }

    public function check(Order $order, Operator $operator): PaymentStatus
    {
        return match ($order->gateway_payment_reference) {
            self::PAID => PaymentStatus::Paid,
            self::DECLINED => PaymentStatus::Failed,
            default => PaymentStatus::Pending,
        };
    }
}
