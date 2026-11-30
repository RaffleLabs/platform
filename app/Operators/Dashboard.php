<?php

namespace App\Operators;

use App\Competitions\CompetitionPresenter;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderLine;
use App\Models\Tenant\Winner;
use App\Pricing\Money;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything on an operator's dashboard (AdminDashboard design): today's numbers against the same day last week,
 * a takings chart, what needs doing, what's ending soon and a live activity feed. Run in the operator's database.
 *
 * "Takings" is what customers paid, card and site credit together (an order's subtotal less its discount).
 * Days run on UK time.
 */
final class Dashboard
{
    private CarbonImmutable $now;

    public function __construct(private Operator $operator, ?CarbonImmutable $now = null)
    {
        $this->now = ($now ?? CarbonImmutable::now())->setTimezone(LocalTime::zone());
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'kpis' => $this->kpis(),
            'series' => [
                'd14' => $this->daily(14),
                'd30' => $this->daily(30),
                'm12' => $this->monthly(12),
            ],
            'needs' => $this->needs(),
            'ending' => $this->ending(),
            'activity' => $this->activity(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function kpis(): array
    {
        $today = $this->now->startOfDay();
        $lastWeek = $today->subWeek();
        $dayName = $today->format('l');

        $takings = fn (CarbonImmutable $from, CarbonImmutable $to) => $this->takingsBetween($from, $to);
        $orders = fn (CarbonImmutable $from, CarbonImmutable $to) => Order::where('status', 'fulfilled')->whereBetween('created_at', [$from->utc(), $to->utc()])->count();
        $customers = fn (CarbonImmutable $from, CarbonImmutable $to) => Customer::whereBetween('created_at', [$from->utc(), $to->utc()])->count();

        // Compare today so far with the same stretch of the same day last week.
        $soFar = $this->now;
        $sameTimeLastWeek = $soFar->subWeek();

        $monthStart = $this->now->startOfMonth();
        $monthTakings = $takings($monthStart, $this->now);
        $monthPrizes = (int) Winner::whereBetween('won_at', [$monthStart->utc(), $this->now->utc()])->where('claim_status', '!=', 'forfeited')->sum('prize_value_pence');

        // Fourteen days of sparkline points per metric, from one query each rather than one per day.
        $from = $this->now->startOfDay()->subDays(13);
        $zone = $this->now->getTimezone();
        $days = [];
        for ($i = 0; $i < 14; $i++) {
            $days[$from->addDays($i)->format('Y-m-d')] = 0;
        }
        $sparks = ['takings' => $days, 'orders' => $days, 'customers' => $days];
        foreach (Order::where('status', 'fulfilled')->where('created_at', '>=', $from->utc())->toBase()->select(['created_at', 'subtotal_pence', 'discount_pence'])->cursor() as $o) {
            $key = CarbonImmutable::parse($o->created_at, 'UTC')->setTimezone($zone)->format('Y-m-d');
            if (isset($days[$key])) {
                $sparks['takings'][$key] += (int) $o->subtotal_pence - (int) $o->discount_pence;
                $sparks['orders'][$key]++;
            }
        }
        foreach (Customer::where('created_at', '>=', $from->utc())->toBase()->select(['created_at'])->cursor() as $c) {
            $key = CarbonImmutable::parse($c->created_at, 'UTC')->setTimezone($zone)->format('Y-m-d');
            if (isset($days[$key])) {
                $sparks['customers'][$key]++;
            }
        }
        $spark = fn (string $metric): array => array_values($sparks[$metric]);

        return [
            $this->kpi('takings', 'Takings today', $takings($today, $soFar), $takings($lastWeek, $sameTimeLastWeek), "vs last {$dayName}", true, $spark('takings')),
            $this->kpi('orders', 'Orders', $orders($today, $soFar), $orders($lastWeek, $sameTimeLastWeek), "vs last {$dayName}", false, $spark('orders')),
            $this->kpi('customers', 'New customers', $customers($today, $soFar), $customers($lastWeek, $sameTimeLastWeek), "vs last {$dayName}", false, $spark('customers')),
            [
                'key' => 'profit',
                'label' => 'Profit this month',
                'value' => $monthTakings - $monthPrizes,
                'money' => true,
                'change' => null,
                'note' => 'After prizes won',
                'trend' => $monthTakings - $monthPrizes >= 0 ? 'up' : 'down',
                'spark' => $this->cumulative($monthStart),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function kpi(string $key, string $label, int $value, int $before, string $against, bool $money, array $spark): array
    {
        $change = $before > 0 ? (int) round(($value - $before) / $before * 100) : null;

        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'money' => $money,
            'change' => $change,
            'note' => $change === null ? ($value > 0 ? 'First on a '.$this->now->format('l').' in a while' : 'Nothing yet today') : sprintf('%s%d%% %s', $change >= 0 ? '+' : '−', abs($change), $against),
            'trend' => $change === null ? 'flat' : ($change >= 0 ? 'up' : 'down'),
            'spark' => $spark,
        ];
    }

    private function takingsBetween(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) Order::where('status', 'fulfilled')->whereBetween('created_at', [$from->utc(), $to->utc()])
            ->selectRaw('COALESCE(SUM(subtotal_pence - discount_pence), 0) as t')->value('t');
    }

    /** Running total of takings since the start of the month, a point per day. @return list<int> */
    private function cumulative(CarbonImmutable $from): array
    {
        $byDay = $this->bucket($from, 'Y-m-d');
        $total = 0;
        $points = [];
        for ($day = $from; $day <= $this->now; $day = $day->addDay()) {
            $total += $byDay[$day->format('Y-m-d')] ?? 0;
            $points[] = $total;
        }

        return count($points) > 1 ? $points : [0, ...$points];
    }

    /** @return list<array{label: string, pence: int}> */
    private function daily(int $days): array
    {
        $from = $this->now->startOfDay()->subDays($days - 1);
        $byDay = $this->bucket($from, 'Y-m-d');
        $out = [];
        for ($day = $from; $day <= $this->now; $day = $day->addDay()) {
            $out[] = ['label' => $day->format('j M'), 'pence' => $byDay[$day->format('Y-m-d')] ?? 0];
        }

        return $out;
    }

    /** @return list<array{label: string, pence: int}> */
    private function monthly(int $months): array
    {
        $from = $this->now->startOfMonth()->subMonths($months - 1);
        $byMonth = $this->bucket($from, 'Y-m');
        $out = [];
        for ($m = $from; $m <= $this->now; $m = $m->addMonth()) {
            $out[] = ['label' => $m->format('M y'), 'pence' => $byMonth[$m->format('Y-m')] ?? 0];
        }

        return $out;
    }

    /** Takings since $from, grouped by UK date in $format. Grouped here so it works the same on MySQL and SQLite. @return array<string, int> */
    private function bucket(CarbonImmutable $from, string $format): array
    {
        $zone = LocalTime::zone();
        $out = [];
        foreach (Order::where('status', 'fulfilled')->where('created_at', '>=', $from->utc())->toBase()->select(['created_at', 'subtotal_pence', 'discount_pence'])->cursor() as $o) {
            $key = CarbonImmutable::parse($o->created_at, 'UTC')->setTimezone($zone)->format($format);
            $out[$key] = ($out[$key] ?? 0) + (int) $o->subtotal_pence - (int) $o->discount_pence;
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function needs(): array
    {
        $base = '/sites/'.$this->operator->slug;
        $items = [];

        $competitions = Competition::with('verity')->whereNull('archived_at')->whereNotNull('published_at')->get();
        $toDraw = $competitions->filter(fn (Competition $c) => $c->status() === 'closed');
        if ($toDraw->isNotEmpty()) {
            $items[] = [
                'kind' => 'draw',
                'title' => $toDraw->count() === 1 ? '1 competition to draw' : $toDraw->count().' competitions to draw',
                'detail' => $toDraw->take(2)->pluck('title')->implode(', '),
                'href' => $toDraw->count() === 1 ? "{$base}/competitions/{$toDraw->first()->id}" : "{$base}/competitions?tab=to_draw",
            ];
        }

        $prizes = Winner::where('claim_status', 'claimed')->count();
        if ($prizes > 0) {
            $items[] = ['kind' => 'prize', 'title' => $prizes === 1 ? '1 prize to send' : "{$prizes} prizes to send", 'detail' => 'Claimed, waiting to be paid or posted', 'href' => "{$base}/winners?claim_status=claimed"];
        }
        $unclaimed = Winner::where('claim_status', 'unclaimed')->where('kind', 'end')->count();
        if ($unclaimed > 0) {
            $items[] = ['kind' => 'winner', 'title' => $unclaimed === 1 ? '1 winner to contact' : "{$unclaimed} winners to contact", 'detail' => 'End-prize winners who haven’t claimed yet', 'href' => "{$base}/winners?claim_status=unclaimed"];
        }

        $failed = Order::where('status', 'failed')->where('updated_at', '>=', $this->now->subDay()->utc())->latest('updated_at')->get(['reference']);
        if ($failed->isNotEmpty()) {
            $items[] = [
                'kind' => 'failed',
                'title' => $failed->count() === 1 ? '1 failed payment' : $failed->count().' failed payments',
                'detail' => 'Order '.$failed->first()->reference.($failed->count() > 1 ? ' and others' : '').' · last 24 hours',
                'href' => "{$base}/orders?status=failed",
            ];
        }

        $drafts = $competitions->count() === 0 ? Competition::whereNull('published_at')->whereNull('archived_at')->count() : 0;
        if ($competitions->isEmpty()) {
            $items[] = $drafts > 0
                ? ['kind' => 'draft', 'title' => $drafts === 1 ? '1 draft to publish' : "{$drafts} drafts to publish", 'detail' => 'Nothing is on sale yet', 'href' => "{$base}/competitions"]
                : ['kind' => 'draft', 'title' => 'Create your first competition', 'detail' => 'Prizes, tickets and how it’s drawn', 'href' => "{$base}/competitions/create"];
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private function ending(): array
    {
        $live = Competition::with('verity')->whereNull('archived_at')->whereNotNull('published_at')->orderBy('closes_at')->get()
            ->filter(fn (Competition $c) => in_array($c->status(), ['live', 'sold_out'], true))->take(5);
        $turnover = OrderLine::whereIn('competition_id', $live->pluck('id'))->where('status', 'entered')
            ->selectRaw('competition_id, SUM(total_pence) as t')->groupBy('competition_id')->pluck('t', 'competition_id');

        return $live->map(function (Competition $c) use ($turnover) {
            $row = CompetitionPresenter::row($c);

            return $row + [
                'turnover_pence' => (int) ($turnover[$c->id] ?? 0),
                'when' => $this->closesLabel($c),
                'live_draw' => $c->draw_mode === 'live',
            ];
        })->values()->all();
    }

    private function closesLabel(Competition $c): string
    {
        if ($c->closes_at === null) {
            return 'No closing date';
        }
        $at = CarbonImmutable::instance($c->closes_at)->setTimezone(LocalTime::zone());
        $time = ltrim($at->format('g:ia'), '0');
        $prefix = $c->draw_mode === 'live' ? 'Live draw' : 'Closes';
        if ($at->isSameDay($this->now)) {
            return "{$prefix} today {$time}";
        }
        if ($at->isSameDay($this->now->addDay())) {
            return "{$prefix} tomorrow {$time}";
        }

        return $at->diffInDays($this->now) < 7 ? "{$prefix} {$at->format('D')} {$time}" : "{$prefix} {$at->format('j M')}";
    }

    /** The latest things that happened: orders, wins and new customers. @return list<array<string, mixed>> */
    private function activity(): array
    {
        $since = $this->now->subDays(30)->utc();
        $orders = Order::with('customer:id,first_name,last_name', 'lines.competition:id,title')->where('status', 'fulfilled')->where('created_at', '>=', $since)
            ->latest()->take(8)->get()
            ->map(fn (Order $o) => [
                'at' => $o->created_at,
                'who' => $o->customer ? trim($o->customer->first_name.' '.$o->customer->last_name) : 'A customer',
                'what' => sprintf('bought %d %s · %s', $q = $o->lines->sum('quantity'), $q === 1 ? 'entry' : 'entries', Money::format($o->subtotal_pence - $o->discount_pence)),
                'kind' => 'order',
            ]);
        $wins = Winner::with('competition:id,title')->where('won_at', '>=', $since)->latest('won_at')->take(8)->get();
        $winnerNames = Customer::whereIn('id', $wins->pluck('customer_id')->filter())->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $wins = $wins
            ->map(fn (Winner $w) => [
                'at' => $w->won_at,
                'who' => $w->display_name ?: (($n = $winnerNames[$w->customer_id] ?? null) ? trim($n->first_name.' '.$n->last_name) : 'A customer'),
                'what' => 'won '.$w->prize_name.($w->competition ? ' · '.$w->competition->title : ''),
                'kind' => 'win',
            ]);
        $joins = Customer::where('created_at', '>=', $since)->latest()->take(8)->get(['first_name', 'last_name', 'created_at'])
            ->map(fn (Customer $c) => ['at' => $c->created_at, 'who' => trim($c->first_name.' '.$c->last_name), 'what' => 'signed up', 'kind' => 'join']);

        return (new Collection([...$orders, ...$wins, ...$joins]))
            ->sortByDesc('at')->take(6)
            ->map(fn (array $e) => ['who' => $e['who'], 'what' => $e['what'], 'kind' => $e['kind'], 'at' => LocalTime::iso($e['at']), 'ago' => $e['at']->diffForHumans(short: false)])
            ->values()->all();
    }
}
