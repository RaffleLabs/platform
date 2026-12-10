<?php

namespace App\Orders;

use App\Customers\Wallet;
use App\Models\Operator;
use App\Models\Tenant\CreditTransaction;
use App\Models\Tenant\Order;
use App\Payments\CardPolicy;
use App\Payments\Cards\BinLookup;
use App\Payments\Cards\CardDetails;
use App\Payments\Gateway;
use App\Payments\Gateways;
use App\Payments\PaymentStatus;
use App\Pricing\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Asks the order's payment provider how it stands and acts on it: fulfil, release, or wait.
 *
 * A paid or authorised payment first goes through the credit card rules (CardPolicy). When the provider only
 * authorised it, a refused card is cancelled so the customer is never charged; otherwise it is captured and
 * the order fulfilled. A payment the provider had already taken in full is refunded if the card is refused.
 */
class ConfirmPayment
{
    public function __construct(
        private Gateways $gateways,
        private FulfilOrder $fulfil,
        private ReleaseOrder $release,
        private Wallet $wallet,
        private CardPolicy $policy,
        private BinLookup $bins,
    ) {}

    public function __invoke(Order $order, Operator $operator): Order
    {
        // The customer's return and the provider's notification can arrive together: only one may act.
        return $this->locked($order, $operator, fn () => $this->check($order->fresh() ?? $order, $operator));
    }

    /**
     * An order left unpaid too long: a last check with the provider, then (still unpaid) it is closed and any
     * reserved credit returned, all under the same lock, so a payment confirmed at that moment can't be lost.
     */
    public function expire(Order $order, Operator $operator, string $reason): Order
    {
        return $this->locked($order, $operator, function () use ($order, $operator, $reason) {
            $order = $this->check($order->fresh() ?? $order, $operator);

            return $order->isPending() ? ($this->release)($order, 'cancelled', $reason) : $order;
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function locked(Order $order, Operator $operator, callable $callback): mixed
    {
        return Cache::lock("confirm-payment:{$operator->id}:{$order->id}", 60)->block(15, $callback);
    }

    private function check(Order $order, Operator $operator): Order
    {
        $gateway = $this->gateways->forOrder($operator, (string) $order->gateway);
        if (! $order->isPending()) {
            return $this->isClosedUnpaid($order) ? $this->settleLatePayment($order, $operator, $gateway) : $order;
        }

        return match ($gateway->check($order, $operator)) {
            PaymentStatus::Authorised => $this->decide($order, $operator, $gateway, authorised: true),
            PaymentStatus::Paid => $this->decide($order, $operator, $gateway, authorised: false),
            PaymentStatus::Failed => ($this->release)($order, 'failed', 'The payment was declined or cancelled.'),
            PaymentStatus::Pending => $order,
        };
    }

    private function decide(Order $order, Operator $operator, Gateway $gateway, bool $authorised): Order
    {
        $card = $this->cardFor($order, $operator, $gateway);
        $order->forceFill(['card_funding' => $card->funding, 'card_bin' => $card->bin, 'card_last4' => $card->last4])->save();

        $refusal = $this->policy->refusal($operator, $order, $card);
        if ($refusal !== null) {
            return $this->refuse($order, $operator, $gateway, $authorised, $refusal);
        }
        if ($authorised && ! $gateway->capture($order, $operator)) {
            Log::warning('Authorised payment not captured yet', ['order' => $order->reference]);

            return $order; // still pending: the next check tries again
        }

        return ($this->fulfil)($order);
    }

    private function cardFor(Order $order, Operator $operator, Gateway $gateway): CardDetails
    {
        $card = $gateway->card($order, $operator);
        if ($card->funding === null && $card->bin !== null) {
            $card = $card->withFunding($this->bins->funding($card->bin));
        }

        return $card;
    }

    private function refuse(Order $order, Operator $operator, Gateway $gateway, bool $authorised, string $refusal): Order
    {
        if ($authorised && $gateway->cancel($order, $operator)) {
            $note = ' You haven’t been charged.';
            $refund = null;
        } elseif ($gateway->refund($order, $operator, $order->total_pence, 'Card not accepted for this order')) {
            $note = ' Your payment has been refunded to your card.';
            $refund = 'refunded';
        } else {
            $note = ' Your payment will be refunded to your card.';
            $refund = 'due';
            Log::error('Refused card payment could not be cancelled or refunded: refund it by hand', ['order' => $order->reference, 'pence' => $order->total_pence]);
        }
        $order->forceFill(['refund_status' => $refund])->save();

        return ($this->release)($order, 'failed', $refusal.$note);
    }

    /** Cancelled or failed with nothing taken (as far as we knew), and not already settled as a late payment. */
    private function isClosedUnpaid(Order $order): bool
    {
        return in_array($order->status, ['cancelled', 'failed'], true) && $order->fulfilled_at === null && $order->paid_at === null
            && $order->refund_status === null && $order->total_pence > 0 && $order->updated_at?->gt(now()->subDays(30));
    }

    /**
     * The payment went through after the order had been closed (the customer took too long, or a notification
     * was missed). An authorisation is simply released. Money already taken goes to the customer as site credit
     * and the order says what happened: tickets are never entered, as availability and times have moved on.
     */
    private function settleLatePayment(Order $order, Operator $operator, Gateway $gateway): Order
    {
        $status = $gateway->check($order, $operator);
        if ($status === PaymentStatus::Authorised) {
            $gateway->cancel($order, $operator);

            return $order;
        }
        if ($status !== PaymentStatus::Paid) {
            return $order;
        }

        return DB::transaction(function () use ($order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->with('customer')->firstOrFail();
            $reference = 'late:'.$order->reference;
            if (! $this->isClosedUnpaid($order) || CreditTransaction::where('reference', $reference)->exists()) {
                return $order;
            }
            $this->wallet->credit($order->customer, $order->total_pence, 'refund', $reference, 'Payment for order '.$order->reference.' arrived after it closed');
            $order->forceFill([
                'paid_at' => now(),
                'failure_reason' => 'The payment arrived after this order had closed, so '.Money::format($order->total_pence).' was added to your site credit.',
            ])->save();
            Log::warning('Late payment turned into site credit', ['order' => $order->reference, 'pence' => $order->total_pence]);

            return $order;
        });
    }
}
