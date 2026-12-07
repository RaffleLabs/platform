<?php

namespace App\Storefront;

use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Add these too": up to three competitions offered in the basket, at checkout and on the order page.
 *
 * Settings (operators.upsell): enabled, headline, mode (auto = closing soonest; picked = the operator's list, in
 * order) and competitions. Nothing already in the basket or the order is offered, and only what is on sale.
 * Figures per day, place and competition: impressions (shown), clicks (added to the basket from the offer),
 * purchases and revenue (paid orders containing it), for the Promotions page.
 */
class Upsells
{
    public const PLACES = ['basket' => 'Basket', 'checkout' => 'Checkout', 'order' => 'Order page'];

    public const LIMIT = 3;

    /** @return array{enabled:bool, headline:string, mode:string, competitions:list<int>} */
    public static function settings(Operator $operator): array
    {
        $s = $operator->upsell ?? [];

        return [
            'enabled' => (bool) ($s['enabled'] ?? false),
            'headline' => (string) (($s['headline'] ?? '') ?: 'Fancy another go?'),
            'mode' => in_array($s['mode'] ?? 'auto', ['auto', 'picked'], true) ? ($s['mode'] ?? 'auto') : 'auto',
            'competitions' => array_values(array_map('intval', $s['competitions'] ?? [])),
        ];
    }

    /**
     * What to offer, and count it as shown.
     *
     * @param  list<int>  $exclude  competition ids already in the basket or order
     * @return Collection<int, Listing>
     */
    public function offer(Operator $operator, string $place, array $exclude): Collection
    {
        $settings = self::settings($operator);
        if (! $settings['enabled'] || ! isset(self::PLACES[$place])) {
            return collect();
        }
        $query = Competition::with('verity', 'prizes')->listed()->whereNull('cancelled_at')->whereNotIn('id', $exclude);
        if ($settings['mode'] === 'picked') {
            $ids = array_values(array_diff($settings['competitions'], $exclude));
            $all = $query->whereIn('id', $ids)->get()->sortBy(fn (Competition $c) => array_search($c->id, $ids, true));
        } else {
            $all = $query->orderBy('closes_at')->get();
        }
        $offers = Listing::many($all->filter(fn (Competition $c) => $c->status() === 'live')->values())->take(self::LIMIT)->values();

        foreach ($offers as $listing) {
            $this->bump($place, $listing->competition->id, 'impressions');
        }

        return $offers;
    }

    public function clicked(string $place, int $competitionId): void
    {
        if (isset(self::PLACES[$place])) {
            $this->bump($place, $competitionId, 'clicks');
        }
    }

    /** A paid order: count every line that came from an offer. */
    public function purchased(Order $order): void
    {
        foreach ($order->lines as $line) {
            if ($line->via && isset(self::PLACES[$line->via]) && $line->status === 'entered') {
                $this->bump($line->via, $line->competition_id, 'purchases', 1, $line->total_pence);
            }
        }
    }

    /** @return list<array{place:string, label:string, impressions:int, clicks:int, purchases:int, revenue_pence:int}> */
    public function report(int $days = 30): array
    {
        $rows = DB::table('upsell_stats')->where('day', '>=', now()->subDays($days)->toDateString())
            ->selectRaw('place, SUM(impressions) i, SUM(clicks) c, SUM(purchases) p, SUM(revenue_pence) r')->groupBy('place')->get()->keyBy('place');

        return collect(self::PLACES)->map(fn ($label, $place) => [
            'place' => $place, 'label' => $label,
            'impressions' => (int) ($rows[$place]->i ?? 0), 'clicks' => (int) ($rows[$place]->c ?? 0),
            'purchases' => (int) ($rows[$place]->p ?? 0), 'revenue_pence' => (int) ($rows[$place]->r ?? 0),
        ])->values()->all();
    }

    private function bump(string $place, int $competitionId, string $column, int $by = 1, int $revenue = 0): void
    {
        $key = ['day' => now()->timezone('Europe/London')->toDateString(), 'place' => $place, 'competition_id' => $competitionId];
        DB::table('upsell_stats')->insertOrIgnore($key);
        $update = [$column => DB::raw("{$column} + {$by}")];
        if ($revenue > 0) {
            $update['revenue_pence'] = DB::raw('revenue_pence + '.$revenue);
        }
        DB::table('upsell_stats')->where($key)->update($update);
    }
}
