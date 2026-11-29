<?php

namespace App\Storefront;

use App\Competitions\CompetitionPresenter;
use App\Models\Tenant\Competition;
use App\Models\Tenant\CompetitionPrize;
use App\Orders\TicketPricing;
use App\Pricing\Money;
use Illuminate\Support\Collection;

/** A competition as the storefront shows it (cards, the competition page). */
final class Listing
{
    public function __construct(public readonly Competition $competition) {}

    /** @param iterable<Competition> $competitions @return Collection<int, self> */
    public static function many(iterable $competitions): Collection
    {
        return collect($competitions)->map(fn (Competition $c) => new self($c))->values();
    }

    public function url(): string
    {
        return url('/competitions/'.$this->competition->slug);
    }

    public function image(): ?string
    {
        return CompetitionPresenter::imageUrl($this->competition->image_path);
    }

    public function status(): string
    {
        return $this->competition->status();
    }

    public function isOnSale(): bool
    {
        return $this->status() === 'live';
    }

    public function unitPence(): int
    {
        return TicketPricing::unitPence($this->competition);
    }

    public function price(): string
    {
        return $this->unitPence() === 0 ? 'FREE' : Money::format($this->unitPence());
    }

    /** The published price, shown crossed out while a sale runs. */
    public function wasPrice(): ?string
    {
        return TicketPricing::onSale($this->competition) ? Money::format($this->competition->ticket_price_pence) : null;
    }

    /** @return list<array{quantity:int, price_pence:int}> */
    public function bundles(): array
    {
        return TicketPricing::bundles($this->competition);
    }

    public function sold(): int
    {
        return $this->competition->ticketsSold();
    }

    public function remaining(): int
    {
        return max(0, $this->competition->max_tickets - $this->sold());
    }

    public function soldPercent(): int
    {
        $max = $this->competition->max_tickets;

        return $max > 0 ? (int) min(100, floor($this->sold() * 100 / $max)) : 0;
    }

    public function closesIso(): ?string
    {
        return $this->competition->closes_at?->toIso8601String();
    }

    public function instantWinCount(): int
    {
        return (int) $this->competition->prizes->where('kind', CompetitionPrize::INSTANT)->sum('quantity');
    }

    public function topPrize(): ?CompetitionPrize
    {
        return $this->competition->prizes->where('kind', CompetitionPrize::END)->first()
            ?? $this->competition->prizes->sortByDesc('value_pence')->first();
    }

    public function maxPerOrder(): int
    {
        $max = min($this->remaining(), $this->competition->max_per_person ?? PHP_INT_MAX, 5000);

        return max(1, $max);
    }

    /** Quick-pick buttons: sensible bundles under the per-person limit. */
    public function quickPicks(): array
    {
        $bundleSizes = array_column($this->bundles(), 'quantity');
        $picks = array_values(array_unique([...$bundleSizes, 5, 10, 25, 50]));
        sort($picks);

        return array_slice(array_values(array_filter($picks, fn ($n) => $n <= $this->maxPerOrder())), 0, 4) ?: [1];
    }

    /** Prices for 1 … max tickets aren't sent; the page asks for bundle maths only for quick picks. @return array<int, int> */
    public function quickPickPrices(): array
    {
        return collect($this->quickPicks())->mapWithKeys(fn ($n) => [$n => TicketPricing::linePence($this->competition, $n)])->all();
    }

    /**
     * Artwork for a competition with no image (the designs' gradient posters): two colours picked from the title so
     * each competition looks different, the prize name and, where there is one, its value.
     *
     * @return array{from: string, to: string, glow: string, name: string, value: ?string}
     */
    public function art(): array
    {
        $palettes = [
            ['#ff2e93', '#ffb21e', '#4a0a3a'], ['#16e08a', '#0b7a4c', '#05261b'], ['#a855f7', '#ff4fd8', '#2a0a46'],
            ['#38bdf8', '#2563eb', '#071a3a'], ['#ff6a2b', '#ffd23d', '#3a1203'], ['#f43f5e', '#ff8a3d', '#3a0614'],
            ['#22d3ee', '#a3e635', '#062a2e'], ['#facc15', '#f97316', '#2e1a02'],
        ];
        [$from, $glow, $to] = $palettes[crc32($this->competition->title) % count($palettes)];
        $prize = $this->topPrize();
        $value = null;
        if ($prize && $prize->value_pence > 0) {
            $value = ($prize->prize_type === 'cash' ? 'Win ' : '').Money::format($prize->value_pence);
        }

        return ['from' => $from, 'to' => $to, 'glow' => $glow, 'name' => $prize->name ?? $this->competition->title, 'value' => $value];
    }
}
