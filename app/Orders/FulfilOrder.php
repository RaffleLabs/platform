<?php

namespace App\Orders;

use App\Customers\Wallet;
use App\Mail\OrderConfirmed;
use App\Models\Tenant\Order;
use App\Storefront\Mailer;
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

            $refund = 0;
            foreach ($order->lines as $line) {
                if ($line->status !== 'pending') {
                    continue;
                }
                $options = ['host_ref' => $line->hostRef(), 'total_pence' => $line->total_pence, 'ordered_at' => $order->created_at];
                if ($line->numbers) {
                    $options['numbers'] = $line->numbers;
                }
                try {
                    $group = Verity::addEntries($line->competition->verity_ref, $order->customer->ownerRef(), $line->quantity, $options);
                    $line->update(['status' => 'entered', 'entry_reference' => $group->reference, 'owner_tag' => $group->owner_tag]);
                } catch (VerityException $e) {
                    $line->update(['status' => 'refused', 'refused_reason' => $e->getMessage()]);
                    $refund += $line->total_pence;
                }
            }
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
            $this->mailer->send($fulfilled->customer->email, new OrderConfirmed($fulfilled->load('lines.competition')));

            return $fulfilled;
        }

        return $order->refresh();
    }
}
