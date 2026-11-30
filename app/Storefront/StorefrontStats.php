<?php

namespace App\Storefront;

use App\Models\Tenant\OrderLine;
use App\Models\Tenant\Winner;
use App\Support\LocalTime;

/** Small live numbers the storefront shows, worked out once per request (scoped). Runs in the operator's database. */
final class StorefrontStats
{
    /** @var \WeakMap<object, int>|null Per request: tests send several requests through one app. */
    private ?\WeakMap $instantToday = null;

    /** Instant wins since midnight UK time. */
    public function instantWinsToday(): int
    {
        $this->instantToday ??= new \WeakMap;

        return $this->instantToday[request()] ??= Winner::where('kind', 'instant')
            ->where('won_at', '>=', now()->setTimezone(LocalTime::zone())->startOfDay()->utc())->count();
    }

    /** @var \WeakMap<object, array<int, int>>|null */
    private ?\WeakMap $recentSales = null;

    /**
     * Tickets sold per competition in the last 24 hours.
     *
     * @return array<int, int> competition id => tickets
     */
    public function ticketsLastDay(): array
    {
        $this->recentSales ??= new \WeakMap;

        return $this->recentSales[request()] ??= OrderLine::where('status', 'entered')->where('created_at', '>=', now()->subDay())
            ->groupBy('competition_id')->selectRaw('competition_id, sum(quantity) as n')
            ->pluck('n', 'competition_id')->map(fn ($n) => (int) $n)->all();
    }

    /** "Selling fast": at least 25 tickets, or 5% of the competition, sold in the last day. */
    public function isSellingFast(int $competitionId, int $maxTickets): bool
    {
        $sold = $this->ticketsLastDay()[$competitionId] ?? 0;

        return $sold >= 25 || ($maxTickets > 0 && $sold >= max(5, (int) ceil($maxTickets * 0.05)));
    }
}
