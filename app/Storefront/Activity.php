<?php

namespace App\Storefront;

use App\Models\Tenant\OrderLine;
use App\Models\Tenant\Winner;
use Illuminate\Support\Facades\Cache;

/**
 * What's happening on the site, for the live activity feed and "just entered" pop-ups. Only real, paid entries and
 * real instant wins, never made-up ones, and only a first name and surname initial ("Jo B."). Runs in the
 * operator's database; cached for a few seconds so busy pages don't query on every poll.
 */
final class Activity
{
    public const HOURS = 72;

    /** @return list<array{kind: string, name: string, title: string, url: string, quantity: int, prize: ?string, at: string, ago: int}> */
    public static function recent(int $operatorId, int $limit = 20): array
    {
        return Cache::remember("sf-activity:{$operatorId}:{$limit}", 15, function () use ($limit) {
            $since = now()->subHours(self::HOURS);

            $entries = OrderLine::query()
                ->where('order_lines.status', 'entered')->where('order_lines.created_at', '>=', $since)
                ->join('orders', 'orders.id', '=', 'order_lines.order_id')
                ->join('customers', 'customers.id', '=', 'orders.customer_id')
                ->join('competitions', 'competitions.id', '=', 'order_lines.competition_id')
                ->latest('order_lines.created_at')->limit($limit)
                ->get(['order_lines.quantity', 'order_lines.created_at', 'customers.first_name', 'customers.last_name', 'competitions.title', 'competitions.slug'])
                ->map(fn ($r) => [
                    'kind' => 'entry', 'name' => self::name($r->first_name, $r->last_name), 'title' => (string) $r->title,
                    'url' => url('/competitions/'.$r->slug), 'quantity' => (int) $r->quantity, 'prize' => null, 'at' => $r->created_at,
                ]);

            $wins = Winner::with('customer:id,first_name,last_name', 'competition:id,title,slug')
                ->where('kind', 'instant')->where('won_at', '>=', $since)->latest('won_at')->limit($limit)->get()
                ->map(fn (Winner $w) => [
                    'kind' => 'win', 'name' => $w->publicName(), 'title' => (string) $w->competition?->title,
                    'url' => $w->competition ? url('/competitions/'.$w->competition->slug) : url('/winners'),
                    'quantity' => 1, 'prize' => $w->prize_name, 'at' => $w->won_at,
                ]);

            return $entries->concat($wins)->sortByDesc(fn ($a) => $a['at']->getTimestamp())->take($limit)->values()
                ->map(fn ($a) => [...$a, 'ago' => max(0, now()->getTimestamp() - $a['at']->getTimestamp()), 'at' => $a['at']->toIso8601String()])
                ->all();
        });
    }

    /** "Jo B.": first name and surname initial only. */
    public static function name(?string $first, ?string $last): string
    {
        $first = trim((string) $first);
        $initial = mb_strtoupper(mb_substr(trim((string) $last), 0, 1));

        return $first === '' ? 'Someone' : $first.($initial !== '' ? " {$initial}." : '');
    }
}
