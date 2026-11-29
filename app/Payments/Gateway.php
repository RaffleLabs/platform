<?php

namespace App\Payments;

use App\Models\Operator;
use App\Models\Tenant\Order;

/**
 * A card payment provider. The flow is always: start() sends the customer to pay, then the order is only
 * fulfilled after check() confirms the payment server-side (from the provider's notification or the
 * customer's return), never from the browser redirect alone (Verity INTEGRATION.md §8).
 */
interface Gateway
{
    /** Create the payment with the provider and return the URL to send the customer to. */
    public function start(Order $order, Operator $operator, string $returnUrl): string;

    /** Ask the provider, server to server, how the order's payment stands. */
    public function check(Order $order, Operator $operator): PaymentStatus;
}
