<?php

namespace App\Orders;

use App\Customers\Wallet;
use App\Models\Operator;
use App\Models\Tenant\CreditTransaction;
use App\Models\Tenant\Order;
use App\Payments\Gateways;
use App\Payments\PaymentStatus;
use App\Pricing\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Asks the order's payment provider how it stands and acts on it: fulfil, release, or wait. */
class ConfirmPayment
{
    public function __construct(private Gateways $gateways, private FulfilOrder $fulfil, private ReleaseOrder $release, private Wallet $wallet) {}

    public function __invoke(Order $order, Operator $operator): Order
    {
        if (! $order->isPending()) {
            return $this->isClosedUnpaid($order) ? $this->settleLatePayment($order, $operator) : $order;
        }
        $status = $this->gateways->forOrder($operator, (string) $order->gateway)->check($order, $operator);

        return match ($status) {
            PaymentStatus::Paid => ($this->fulfil)($order),
            PaymentStatus::Failed => ($this->release)($order, 'failed', 'The payment was declined or cancelled.'),
            PaymentStatus::Pending => $order,
        };
    }

    /** Cancelled or failed with nothing taken (as far as we knew), and not already settled as a late payment. */
    private function isClosedUnpaid(Order $order): bool
    {
        return in_array($order->status, ['cancelled', 'failed'], true) && $order->fulfilled_at === null && $order->paid_at === null
            && $order->total_pence > 0 && $order->updated_at?->gt(now()->subDays(30));
    }

    /**
     * The payment went through after the order had been closed (the customer took too long, or a notification
     * was missed). The tickets are no longer held, so the customer keeps every penny as site credit and the
     * order says what happened. Never enters tickets: availability and times have moved on.
     */
    private function settleLatePayment(Order $order, Operator $operator): Order
    {
        if ($this->gateways->forOrder($operator, (string) $order->gateway)->check($order, $operator) !== PaymentStatus::Paid) {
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
