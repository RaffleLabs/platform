<?php

namespace App\Storefront;

use App\Models\Tenant\Competition;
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

    /** @param list<int> $numbers */
    public function put(int $competitionId, int $quantity, array $numbers = []): void
    {
        $lines = $this->raw();
        if ($quantity <= 0) {
            unset($lines[$competitionId]);
        } else {
            $lines[$competitionId] = ['quantity' => $quantity, 'numbers' => array_values(array_map('intval', $numbers))];
        }
        $this->session->put(self::KEY, array_slice($lines, -self::MAX_LINES, null, true));
    }

    public function remove(int $competitionId): void
    {
        $this->put($competitionId, 0);
    }

    public function clear(): void
    {
        $this->session->forget(self::KEY);
    }

    public function count(): int
    {
        return count($this->raw());
    }

    /**
     * The basket with its competitions, dropping any that are no longer on sale.
     *
     * @return Collection<int, array{competition:Competition, quantity:int, numbers:list<int>, total_pence:int}>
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
                'total_pence' => (int) $line['quantity'] * $competitions[$id]->ticket_price_pence,
            ])->values();
    }

    public function subtotal(): int
    {
        return (int) $this->lines()->sum('total_pence');
    }
}
