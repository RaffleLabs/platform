<?php

namespace App\Storefront;

use App\Competitions\CompetitionPresenter;
use App\Models\Tenant\Competition;
use App\Models\Tenant\CompetitionPrize;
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

    public function price(): string
    {
        return $this->competition->ticket_price_pence === 0 ? 'FREE' : Money::format($this->competition->ticket_price_pence);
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
        return array_values(array_filter([5, 10, 25, 50], fn ($n) => $n <= $this->maxPerOrder())) ?: [1];
    }
}
