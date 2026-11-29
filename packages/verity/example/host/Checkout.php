<?php

namespace Example\Host;

use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Facades\Verity;

/**
 * The host's checkout, reduced to what matters for the engine. The host takes the payment its own way;
 * once its payment provider confirms it (never on the redirect alone), fulfil() marks the order paid and
 * allocates the entries in ONE transaction, with host_ref = the order, so a retried webhook allocates
 * nothing twice and an order is never paid without entries (or entered without being paid).
 */
final class Checkout
{
    public static function placeOrder(int $customerId, string $competitionRef, int $quantity): int
    {
        $c = Verity::competition($competitionRef);

        return (int) DB::table('host_orders')->insertGetId([
            'customer_id' => $customerId,
            'competition_ref' => $c->ref,
            'quantity' => $quantity,
            'total_pence' => $quantity * (int) $c->ticket_price_pence,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Called by the payment webhook once the provider says the order is paid. Safe to call twice. */
    public static function fulfil(int $orderId): string
    {
        return DB::transaction(function () use ($orderId) {
            $order = DB::table('host_orders')->where('id', $orderId)->lockForUpdate()->first();
            if (! $order) {
                throw new \RuntimeException("No order {$orderId}");
            }
            $group = Verity::addEntries($order->competition_ref, 'customer:'.$order->customer_id, (int) $order->quantity, [
                'host_ref' => 'order:'.$order->id,
                'total_pence' => (int) $order->total_pence,
                'ordered_at' => $order->created_at, // committed before the close: still entered if fulfilled just after it
            ]);
            DB::table('host_orders')->where('id', $orderId)->update(['status' => 'fulfilled', 'entry_group' => $group->reference, 'updated_at' => now()]);

            return $group->reference;
        });
    }

    /** A free postal entry the host has checked (name, address, one per envelope…). */
    public static function postal(int $customerId, string $competitionRef): string
    {
        return Verity::addPostalEntry($competitionRef, 'customer:'.$customerId)->reference;
    }
}
