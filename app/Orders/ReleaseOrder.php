<?php

namespace App\Orders;

use App\Customers\Wallet;
use App\Models\Tenant\Order;
use Illuminate\Support\Facades\DB;

/** A payment that failed or was abandoned: the order is closed and any site credit it reserved goes back. */
class ReleaseOrder
{
    public function __construct(private Wallet $wallet) {}

    public function __invoke(Order $order, string $status = 'failed', ?string $reason = null): Order
    {
        return DB::transaction(function () use ($order, $status, $reason) {
            $order = Order::whereKey($order->id)->lockForUpdate()->with('customer')->firstOrFail();
            if (! $order->isPending()) {
                return $order;
            }
            if ($order->credit_applied_pence > 0) {
                $this->wallet->credit($order->customer, $order->credit_applied_pence, 'refund', $order->reference, 'Order not completed');
            }
            $order->forceFill(['status' => $status, 'failure_reason' => $reason])->save();

            return $order;
        });
    }
}
