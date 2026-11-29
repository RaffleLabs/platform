<?php

namespace App\Orders;

use App\Models\Operator;
use App\Models\Tenant\Order;
use App\Payments\Gateways;
use App\Payments\PaymentStatus;

/** Asks the order's payment provider how it stands and acts on it: fulfil, release, or wait. */
class ConfirmPayment
{
    public function __construct(private Gateways $gateways, private FulfilOrder $fulfil, private ReleaseOrder $release) {}

    public function __invoke(Order $order, Operator $operator): Order
    {
        if (! $order->isPending()) {
            return $order;
        }
        $status = $this->gateways->forOrder($operator, (string) $order->gateway)->check($order, $operator);

        return match ($status) {
            PaymentStatus::Paid => ($this->fulfil)($order),
            PaymentStatus::Failed => ($this->release)($order, 'failed', 'The payment was declined or cancelled.'),
            PaymentStatus::Pending => $order,
        };
    }
}
