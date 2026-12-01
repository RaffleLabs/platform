<?php

namespace App\Payments;

use App\Models\Operator;
use App\Models\Tenant\Order;
use App\Payments\Cards\CardDetails;

/**
 * A card payment provider. The flow is always: start() sends the customer to pay (on the operator's own site
 * where the provider allows it), then the order is only fulfilled after check() confirms the payment
 * server-side (from the provider's notification or the customer's return), never from the browser alone
 * (Verity INTEGRATION.md §8).
 *
 * Where the provider authorises first (check() says Authorised), ConfirmPayment looks at the card, applies the
 * credit card rules (CardPolicy), then capture()s or cancel()s, so a refused payment is never charged.
 */
interface Gateway
{
    /** Create the payment with the provider and return the URL to send the customer to. */
    public function start(Order $order, Operator $operator, string $returnUrl): string;

    /** Ask the provider, server to server, how the order's payment stands. */
    public function check(Order $order, Operator $operator): PaymentStatus;

    /** What the provider told us about the card used (never the full number). */
    public function card(Order $order, Operator $operator): CardDetails;

    /** Take the money for an authorised payment. */
    public function capture(Order $order, Operator $operator): bool;

    /** Release an authorised payment without taking any money. */
    public function cancel(Order $order, Operator $operator): bool;

    /** Give money back on a captured payment. */
    public function refund(Order $order, Operator $operator, int $pence, string $reason): bool;
}
