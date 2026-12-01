<?php

namespace App\Payments;

use App\Models\Operator;
use App\Models\Tenant\Order;
use App\Payments\Cards\CardDetails;

/**
 * The built-in test checkout: no money moves. The customer lands on a page on the operator's own site with
 * buttons to pay by debit card, pay by credit card or decline (CheckoutController::testPayment), which records
 * the outcome on the order. Payments are authorised first, like a real provider, so the credit card rules
 * can be tried out. Only available while the operator's payment provider is "test".
 */
class TestGateway implements Gateway
{
    public const PAID = 'test-paid';

    public const PAID_CREDIT = 'test-paid-credit';

    public const DECLINED = 'test-declined';

    public function start(Order $order, Operator $operator, string $returnUrl): string
    {
        $order->forceFill(['gateway' => 'test', 'gateway_reference' => 'test-'.$order->reference])->save();

        return url('/checkout/test-payment/'.$order->reference);
    }

    public function check(Order $order, Operator $operator): PaymentStatus
    {
        $state = ($order->gateway_data ?? [])['state'] ?? null;

        return match (true) {
            $state === 'captured' => PaymentStatus::Paid,
            $state === 'cancelled' || $state === 'refunded' => PaymentStatus::Failed,
            in_array($order->gateway_payment_reference, [self::PAID, self::PAID_CREDIT], true) => PaymentStatus::Authorised,
            $order->gateway_payment_reference === self::DECLINED => PaymentStatus::Failed,
            default => PaymentStatus::Pending,
        };
    }

    public function card(Order $order, Operator $operator): CardDetails
    {
        return $order->gateway_payment_reference === self::PAID_CREDIT
            ? new CardDetails('credit', '400000', '0002', 'Visa')
            : new CardDetails('debit', '424242', '4242', 'Visa');
    }

    public function capture(Order $order, Operator $operator): bool
    {
        return $this->mark($order, 'captured');
    }

    public function cancel(Order $order, Operator $operator): bool
    {
        return $this->mark($order, 'cancelled');
    }

    public function refund(Order $order, Operator $operator, int $pence, string $reason): bool
    {
        return $this->mark($order, 'refunded');
    }

    private function mark(Order $order, string $state): bool
    {
        $order->forceFill(['gateway_data' => ['state' => $state] + ($order->gateway_data ?? [])])->save();

        return true;
    }
}
