<?php

namespace App\Orders;

use App\Billing\Terms;
use App\Customers\Wallet;
use App\Growth\Affiliates;
use App\Growth\MarketingSync;
use App\Growth\Webhooks;
use App\Mail\OrderConfirmed;
use App\Models\PlatformFee;
use App\Models\Tenant\CreditTransaction;
use App\Models\Tenant\DiscountCode;
use App\Models\Tenant\DiscountRedemption;
use App\Models\Tenant\Order;
use App\Storefront\Mailer;
use App\Storefront\Trustpilot;
use App\Storefront\Upsells;
use App\Tenancy\CurrentOperator;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Facades\Verity;

/**
 * A confirmed payment becomes entries: every line goes to Verity in the same transaction that marks the order
 * fulfilled (INTEGRATION.md §8). Safe to call twice (a retried webhook and the customer's return): the order
 * is locked and each line's host_ref stops Verity entering it twice.
 *
 * A line Verity refuses (closed or sold out in the meantime, over the per-person limit) is refunded to the
 * customer's site credit and shown on the order.
 */
class FulfilOrder
{
    public function __construct(private Wallet $wallet, private Mailer $mailer) {}

    public function __invoke(Order $order): Order
    {
        $fulfilled = DB::transaction(function () use ($order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->fulfilled_at !== null) {
                return null;
            }
            if (! in_array($order->status, ['pending', 'paid'], true)) {
                return null; // cancelled or failed: never enter (a late payment is refunded by the operator)
            }
            $order->load('lines.competition', 'customer');

            $refused = [];
            foreach ($order->lines as $line) {
                if ($line->status !== 'pending') {
                    continue;
                }
                $options = ['host_ref' => $line->hostRef(), 'total_pence' => $line->total_pence, 'ordered_at' => $order->created_at];
                if ($line->numbers) {
                    $options['numbers'] = $line->numbers;
                }
                if ($line->competition->cancelled_at !== null) {
                    // Paid for just as the competition was cancelled: never entered, refunded as credit below.
                    $line->update(['status' => 'refused', 'refused_reason' => 'The competition was cancelled']);
                    $refused[] = $line->id;

                    continue;
                }
                try {
                    $group = Verity::addEntries($line->competition->verity_ref, $order->customer->ownerRef(), $line->quantity, $options);
                    $line->update(['status' => 'entered', 'entry_reference' => $group->reference, 'owner_tag' => $group->owner_tag]);
                } catch (VerityException $e) {
                    $line->update(['status' => 'refused', 'refused_reason' => $e->getMessage()]);
                    $refused[] = $line->id;
                }
            }
            if ($order->discount_code_id) {
                DiscountRedemption::firstOrCreate(['order_id' => $order->id], [
                    'discount_code_id' => $order->discount_code_id, 'customer_id' => $order->customer_id, 'amount_pence' => $order->discount_pence,
                ]);
                DiscountCode::whereKey($order->discount_code_id)->increment('uses');
            }
            // What the customer actually paid for those lines (after any discount), not their list price.
            $refund = $refused ? array_sum(app(RefundOrder::class)->amounts($order, $refused)) : 0;
            if ($refund > 0) {
                $this->wallet->credit($order->customer, $refund, 'refund', $order->reference, 'Tickets that couldn’t be entered');
            }
            $order->forceFill([
                'status' => 'fulfilled',
                'paid_at' => $order->paid_at ?? now(),
                'fulfilled_at' => now(),
            ])->save();

            return $order;
        });

        if ($fulfilled !== null) {
            $this->recordPlatformFee($fulfilled);
            app(Upsells::class)->purchased($fulfilled);
            app(Affiliates::class)->paid($fulfilled);
            app(Webhooks::class)->orderPaid($fulfilled);
            app(MarketingSync::class)->queue($fulfilled->customer, $fulfilled);
            $this->rewardReferrer($fulfilled);
            $this->mailer->send($fulfilled->customer->email, Trustpilot::invite(app(CurrentOperator::class)->get(), new OrderConfirmed($fulfilled->load('lines.competition')), 'order'));

            return $fulfilled;
        }

        return $order->refresh();
    }

    /** Refer a friend: the referrer gets site credit when their friend's first order completes. */
    private function rewardReferrer(Order $order): void
    {
        $reward = (int) (app(CurrentOperator::class)->get()?->referral_reward_pence ?? 0);
        $customer = $order->customer;
        if ($reward <= 0 || ! $customer->referred_by_id || $order->gateway === 'test') {
            return;
        }
        $first = ! Order::where('customer_id', $customer->id)->where('status', 'fulfilled')->whereKeyNot($order->id)->exists();
        $reference = 'referral:'.$customer->id;
        if ($first && ($referrer = $customer->referredBy) && ! CreditTransaction::where('reference', $reference)->exists()) {
            $this->wallet->credit($referrer, $reward, 'referral', $reference, 'Your friend '.$customer->first_name.' joined');
        }
    }

    /**
     * RaffleLabs' per-order fee, for monthly billing. Only orders a customer actually paid for count: not test
     * orders, not orders paid entirely with site credit, and not orders where no tickets could be entered.
     */
    private function recordPlatformFee(Order $order): void
    {
        $operator = app(CurrentOperator::class)->get();
        if ($operator === null || $order->gateway === 'test' || $order->total_pence <= 0 || ! $order->lines->contains('status', 'entered')) {
            return;
        }
        PlatformFee::firstOrCreate(
            ['operator_id' => $operator->id, 'order_reference' => $order->reference],
            ['order_total_pence' => $order->subtotal_pence, 'fee_pence' => Terms::for($operator)->perOrderPence, 'charged_at' => $order->fulfilled_at ?? now()],
        );
    }
}
