<?php

namespace App\Storefront;

use App\Competitions\CompetitionPresenter;
use App\Models\Tenant\Competition;
use App\Models\Tenant\CompetitionPrize;
use App\Orders\TicketPricing;
use App\Pricing\Money;
use App\Support\LocalTime;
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

    /** Closes within the next 24 hours (cards get the red "ending soon" strip). */
    public static function isEndingSoon(self $l): bool
    {
        $closes = $l->competition->closes_at;

        return $l->isOnSale() && $closes !== null && $closes->isFuture() && $closes->lt(now()->addDay());
    }

    /** "Today 9pm", "Tomorrow 8pm", "Tue 15th 9pm" in UK time. */
    public function drawLabel(): string
    {
        $at = $this->competition->closes_at?->copy()->setTimezone(LocalTime::zone());
        if ($at === null) {
            return 'To be announced';
        }
        $time = $at->format($at->minute ? 'g:ia' : 'ga');
        $now = now()->setTimezone(LocalTime::zone());

        return match (true) {
            $at->isSameDay($now) => "Today {$time}",
            $at->isSameDay($now->copy()->addDay()) => "Tomorrow {$time}",
            default => $at->format('D jS').' '.$time,
        };
    }

    /** Space-separated filter keys the home page's filter tiles use. */
    public function kinds(): string
    {
        $k = ['all'];
        if ($this->instantWinCount() > 0) {
            $k[] = 'instant';
        } else {
            $k[] = 'end_only';
        }
        if (self::isEndingSoon($this)) {
            $k[] = 'ending';
        }
        if ($this->unitPence() > 0 && $this->unitPence() <= 25) {
            $k[] = 'penny';
        }
        if ($this->competition->is_featured) {
            $k[] = 'featured';
        }
        if ($slug = $this->competition->category?->slug) {
            $k[] = 'category:'.$slug;
        }

        return implode(' ', $k);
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

    /**
     * Ticket buttons on the competition page: a ladder that suits the price (1, 2, 3… for pounds, 100, 200, 300…
     * for pennies), plus any multi-buy bundles, kept under the per-person and per-order limits.
     *
     * @return list<int>
     */
    public function quickPicks(): array
    {
        $p = $this->unitPence();
        $ladder = match (true) {
            $p >= 100 => [1, 2, 3, 5, 10, 15, 20, 25, 50],
            $p >= 25 => [5, 10, 15, 20, 25, 50, 75, 100, 150],
            $p >= 10 => [10, 20, 30, 50, 75, 100, 150, 200, 300],
            default => [100, 200, 300, 400, 500, 700, 1000, 2000, 3000],
        };
        $picks = array_values(array_unique([...array_column($this->bundles(), 'quantity'), ...$ladder]));
        sort($picks);
        $picks = array_values(array_filter($picks, fn ($n) => $n <= $this->maxPerOrder()));

        return array_slice($picks, 0, 8) ?: [1];
    }

    /** The button marked "most popular" and picked to start with: a bundle if there is one, else the second rung. */
    public function popularPick(): int
    {
        $picks = $this->quickPicks();
        $bundle = array_values(array_intersect(array_column($this->bundles(), 'quantity'), $picks));

        return $bundle[0] ?? ($picks[1] ?? $picks[0]);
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
