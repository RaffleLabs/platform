<?php

namespace App\Orders;

use App\Models\Tenant\Competition;

/**
 * What tickets cost on the site: the published price, or a sale price while one runs, with multi-buy bundles
 * ("10 for £8") applied in the cheapest combination. Only ever cheaper than the published price.
 */
final class TicketPricing
{
    public static function unitPence(Competition $c): int
    {
        $base = $c->ticket_price_pence;
        if ($c->sale_price_pence !== null && $c->sale_price_pence < $base && ($c->sale_ends_at === null || $c->sale_ends_at->isFuture())) {
            return $c->sale_price_pence;
        }

        return $base;
    }

    public static function onSale(Competition $c): bool
    {
        return self::unitPence($c) < $c->ticket_price_pence;
    }

    /** @return list<array{quantity:int, price_pence:int}> bundles that are actually a saving, smallest first */
    public static function bundles(Competition $c): array
    {
        $unit = self::unitPence($c);

        return collect((array) ($c->bundles ?? []))
            ->filter(fn ($b) => isset($b['quantity'], $b['price_pence']) && (int) $b['quantity'] >= 2 && (int) $b['price_pence'] < (int) $b['quantity'] * $unit)
            ->map(fn ($b) => ['quantity' => (int) $b['quantity'], 'price_pence' => (int) $b['price_pence']])
            ->sortBy('quantity')->values()->all();
    }

    /** The cheapest price for $quantity tickets, using any mix of bundles and single tickets. */
    public static function linePence(Competition $c, int $quantity): int
    {
        $unit = self::unitPence($c);
        $bundles = self::bundles($c);
        if ($quantity <= 0) {
            return 0;
        }
        if ($bundles === []) {
            return $quantity * $unit;
        }
        $best = [0];
        for ($n = 1; $n <= $quantity; $n++) {
            $cost = $best[$n - 1] + $unit;
            foreach ($bundles as $b) {
                if ($b['quantity'] <= $n) {
                    $cost = min($cost, $best[$n - $b['quantity']] + $b['price_pence']);
                }
            }
            $best[$n] = $cost;
        }

        return $best[$quantity];
    }
}
