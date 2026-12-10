<?php

namespace App\Storefront;

use App\Models\Tenant\Competition;
use App\Models\Tenant\DiscountCode;
use App\Models\Tenant\Order;
use App\Models\Tenant\SavedBasket;
use App\Orders\TicketPricing;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;

/**
 * The basket, kept in the session. Sessions are per host, so each operator's site has its own basket.
 * Lines are competition id → quantity (and picked numbers for chosen-number competitions).
 */
class Basket
{
    private const KEY = 'basket';

    public const MAX_LINES = 20;

    public function __construct(private Session $session) {}

    /** @return array<int, array{quantity:int, numbers:list<int>}> */
    public function raw(): array
    {
        return (array) $this->session->get(self::KEY, []);
    }

    /**
     * @param  list<int>  $numbers
     * @param  string|null  $via  the upsell place it was added from (App\Storefront\Upsells), kept until checkout
     */
    public function put(int $competitionId, int $quantity, array $numbers = [], ?string $via = null): void
    {
        $lines = $this->raw();
        if ($quantity <= 0) {
            unset($lines[$competitionId]);
        } else {
            $via ??= $lines[$competitionId]['via'] ?? null;
            $lines[$competitionId] = ['quantity' => $quantity, 'numbers' => array_values(array_map('intval', $numbers))] + ($via ? ['via' => $via] : []);
        }
        $this->session->put(self::KEY, array_slice($lines, -self::MAX_LINES, null, true));
        $this->remember();
    }

    /** Keeps a signed-in customer's basket for the basket reminder email (App\Storefront\Emails). */
    private function remember(): void
    {
        $customer = auth('customer')->user();
        if ($customer === null) {
            return;
        }
        $lines = $this->raw();
        $lines === []
            ? SavedBasket::where('customer_id', $customer->id)->delete()
            : SavedBasket::updateOrCreate(['customer_id' => $customer->id], ['lines' => $lines, 'reminded_at' => null]);
    }

    public function remove(int $competitionId): void
    {
        $this->put($competitionId, 0);
    }

    public function clear(): void
    {
        $this->session->forget([self::KEY, 'basket_discount']);
        if ($customer = auth('customer')->user()) {
            SavedBasket::where('customer_id', $customer->id)->delete();
        }
    }

    /** Puts a failed or abandoned order's tickets (and its discount code) back, so the customer can try again. */
    public function restoreFrom(Order $order): void
    {
        foreach ($order->lines()->get() as $line) {
            if (! isset($this->raw()[$line->competition_id])) {
                $this->put((int) $line->competition_id, (int) $line->quantity, (array) ($line->numbers ?? []), $line->via);
            }
        }
        if ($order->discount_code_id && $this->discountCode() === null) {
            $this->setDiscountCode(DiscountCode::whereKey($order->discount_code_id)->value('code'));
        }
    }

    public function discountCode(): ?string
    {
        return $this->session->get('basket_discount');
    }

    public function setDiscountCode(?string $code): void
    {
        $code === null ? $this->session->forget('basket_discount') : $this->session->put('basket_discount', $code);
    }

    public function count(): int
    {
        return count($this->raw());
    }

    /**
     * The basket with its competitions, dropping any that are no longer on sale.
     *
     * @return Collection<int, array{competition:Competition, quantity:int, numbers:list<int>, unit_price_pence:int, total_pence:int, full_price_pence:int}>
     */
    public function lines(): Collection
    {
        $raw = $this->raw();
        if ($raw === []) {
            return collect();
        }
        $competitions = Competition::with('verity')->listed()->whereIn('id', array_keys($raw))->get()->keyBy('id');

        return collect($raw)
            ->filter(fn ($line, $id) => $competitions->has($id))
            ->map(fn ($line, $id) => [
                'competition' => $competitions[$id],
                'quantity' => (int) $line['quantity'],
                'numbers' => $line['numbers'] ?? [],
                'via' => $line['via'] ?? null,
                'unit_price_pence' => TicketPricing::unitPence($competitions[$id]),
                'total_pence' => TicketPricing::linePence($competitions[$id], (int) $line['quantity']),
                'full_price_pence' => (int) $line['quantity'] * $competitions[$id]->ticket_price_pence,
            ])->values();
    }

    public function subtotal(): int
    {
        return (int) $this->lines()->sum('total_pence');
    }
}
