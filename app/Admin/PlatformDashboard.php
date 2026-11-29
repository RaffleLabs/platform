<?php

namespace App\Admin;

use App\Models\Enquiry;
use App\Models\Operator;
use App\Models\PlatformFee;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * RaffleLabs' own overview (PlatformOverview design): recurring revenue, live sites, ticket sales and fees through the
 * platform, a revenue chart, what needs attention and the busiest operators. Sales come from the central
 * `platform_fees` ledger (one row per charged order), so nothing here needs to open an operator's database.
 */
final class PlatformDashboard
{
    private CarbonImmutable $now;

    public function __construct(?CarbonImmutable $now = null)
    {
        $this->now = ($now ?? CarbonImmutable::now())->setTimezone(LocalTime::zone());
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $operators = Operator::with('plan:id,name,monthly_price_pence', 'package:id,name,hosting_monthly_pence')->get();
        $live = $operators->where('status', 'live');

        $from30 = $this->now->subDays(30);
        $from60 = $this->now->subDays(60);
        $fees = PlatformFee::where('charged_at', '>=', $from60->utc())->get(['operator_id', 'order_total_pence', 'fee_pence', 'charged_at']);
        [$recent, $before] = $fees->partition(fn ($f) => $f->charged_at->gte($from30));

        $mrr = $live->sum(fn (Operator $o) => $o->billing_model === 'done_for_you'
            ? (int) ($o->package?->hosting_monthly_pence ?? 0)
            : (int) ($o->plan?->monthly_price_pence ?? 0));
        $monthStart = $this->now->startOfMonth()->utc();
        $newLive = $live->filter(fn (Operator $o) => $o->created_at?->gte($monthStart))->count();

        $daily = $this->dailySales($fees, 30);

        return [
            'kpis' => [
                ['key' => 'mrr', 'label' => 'Monthly recurring revenue', 'value' => $mrr, 'money' => true,
                    'note' => $live->count().' paying '.($live->count() === 1 ? 'site' : 'sites'), 'trend' => 'flat', 'spark' => []],
                ['key' => 'live', 'label' => 'Live operators', 'value' => $live->count(), 'money' => false,
                    'note' => $newLive > 0 ? "+{$newLive} this month" : 'None new this month', 'trend' => $newLive > 0 ? 'up' : 'flat', 'spark' => []],
                $this->compare('sales', 'Ticket sales (30 days)', (int) $recent->sum('order_total_pence'), (int) $before->sum('order_total_pence'), array_column(array_slice($daily, -14), 'sales')),
                $this->compare('fees', 'Order fees (30 days)', (int) $recent->sum('fee_pence'), (int) $before->sum('fee_pence'), array_column(array_slice($daily, -14), 'fees')),
            ],
            'headline' => [
                'live' => $live->count(),
                'sales_30d' => (int) $recent->sum('order_total_pence'),
            ],
            'series' => [
                'd30' => array_map(fn ($d) => ['label' => $d['label'], 'pence' => $d['sales']], $daily),
                'm12' => $this->monthlySales(),
            ],
            'needs' => $this->needs($operators),
            'top' => $this->top($operators, $recent, $before),
        ];
    }

    /**
     * One operator's numbers for its admin page: sales and fees for the last 30 days (against the 30 before), all-time
     * takings, a daily chart and the latest charged orders. All from the central fee ledger.
     *
     * @return array<string, mixed>
     */
    public function operator(Operator $operator): array
    {
        $from30 = $this->now->subDays(30);
        $fees = PlatformFee::where('operator_id', $operator->id)->where('charged_at', '>=', $this->now->subDays(60)->utc())
            ->get(['order_reference', 'order_total_pence', 'fee_pence', 'charged_at']);
        [$recent, $before] = $fees->partition(fn ($f) => $f->charged_at->gte($from30));
        $daily = $this->dailySales($recent, 30);
        $spark = array_slice($daily, -14);

        return [
            'kpis' => [
                $this->compare('sales', 'Ticket sales (30 days)', (int) $recent->sum('order_total_pence'), (int) $before->sum('order_total_pence'), array_column($spark, 'sales')),
                $this->compare('fees', 'Order fees (30 days)', (int) $recent->sum('fee_pence'), (int) $before->sum('fee_pence'), array_column($spark, 'fees')),
                ['key' => 'orders', 'label' => 'Paid orders (30 days)', 'value' => $recent->count(), 'money' => false,
                    'note' => $before->count() > 0 ? $before->count().' the 30 days before' : 'None the 30 days before', 'trend' => $recent->count() >= $before->count() ? 'up' : 'down', 'spark' => []],
                ['key' => 'all', 'label' => 'Ticket sales (all time)', 'value' => (int) PlatformFee::where('operator_id', $operator->id)->sum('order_total_pence'), 'money' => true,
                    'note' => 'Since joining '.$operator->created_at?->setTimezone(LocalTime::zone())->format('j M Y'), 'trend' => 'flat', 'spark' => []],
            ],
            'series' => array_map(fn ($d) => ['label' => $d['label'], 'pence' => $d['sales']], $daily),
            'recent' => PlatformFee::where('operator_id', $operator->id)->latest('charged_at')->limit(8)
                ->get(['order_reference', 'order_total_pence', 'fee_pence', 'charged_at'])
                ->map(fn ($f) => ['reference' => $f->order_reference, 'total_pence' => $f->order_total_pence, 'fee_pence' => $f->fee_pence, 'charged_at' => $f->charged_at->toIso8601String()])
                ->all(),
        ];
    }

    /**
     * Ticket sales per operator over the last 30 days, for the operators list.
     *
     * @return array<int, int>
     */
    public function salesByOperator(): array
    {
        return PlatformFee::where('charged_at', '>=', $this->now->subDays(30)->utc())
            ->groupBy('operator_id')->selectRaw('operator_id, sum(order_total_pence) as total')
            ->pluck('total', 'operator_id')->map(fn ($v) => (int) $v)->all();
    }

    /** @param list<int> $spark @return array<string, mixed> */
    private function compare(string $key, string $label, int $value, int $before, array $spark): array
    {
        $change = $before > 0 ? (int) round(($value - $before) / $before * 100) : null;

        return [
            'key' => $key, 'label' => $label, 'value' => $value, 'money' => true,
            'note' => $change === null ? ($value > 0 ? 'First 30 days of sales' : 'No sales yet') : sprintf('%s%d%% vs last 30 days', $change >= 0 ? '+' : '−', abs($change)),
            'trend' => $change === null ? 'flat' : ($change >= 0 ? 'up' : 'down'),
            'spark' => $spark,
        ];
    }

    /** @return list<array{label: string, sales: int, fees: int}> */
    private function dailySales(Collection $fees, int $days): array
    {
        $by = [];
        foreach ($fees as $f) {
            $k = $f->charged_at->copy()->setTimezone(LocalTime::zone())->format('Y-m-d');
            $by[$k]['sales'] = ($by[$k]['sales'] ?? 0) + $f->order_total_pence;
            $by[$k]['fees'] = ($by[$k]['fees'] ?? 0) + $f->fee_pence;
        }
        $out = [];
        for ($day = $this->now->startOfDay()->subDays($days - 1); $day <= $this->now; $day = $day->addDay()) {
            $k = $day->format('Y-m-d');
            $out[] = ['label' => $day->format('j M'), 'sales' => $by[$k]['sales'] ?? 0, 'fees' => $by[$k]['fees'] ?? 0];
        }

        return $out;
    }

    /** @return list<array{label: string, pence: int}> */
    private function monthlySales(): array
    {
        $from = $this->now->startOfMonth()->subMonths(11);
        $by = [];
        foreach (PlatformFee::where('charged_at', '>=', $from->utc())->select(['order_total_pence', 'charged_at'])->cursor() as $f) {
            $k = $f->charged_at->copy()->setTimezone(LocalTime::zone())->format('Y-m');
            $by[$k] = ($by[$k] ?? 0) + $f->order_total_pence;
        }
        $out = [];
        for ($m = $from; $m <= $this->now; $m = $m->addMonth()) {
            $out[] = ['label' => $m->format('M'), 'pence' => $by[$m->format('Y-m')] ?? 0];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function needs(Collection $operators): array
    {
        $items = [];
        $open = Enquiry::whereNull('handled_at')->count();
        if ($open > 0) {
            $oldest = Enquiry::whereNull('handled_at')->oldest()->first();
            $items[] = ['tone' => $oldest->created_at->lt(now()->subDay()) ? 'red' : 'amber',
                'title' => $open === 1 ? '1 enquiry waiting' : "{$open} enquiries waiting",
                'detail' => 'Oldest from '.trim($oldest->first_name.' '.($oldest->company ? '· '.$oldest->company : '')).', '.$oldest->created_at->diffForHumans(),
                'href' => '/admin/enquiries', 'action' => 'Reply'];
        }
        foreach ($operators->whereIn('status', ['paused', 'suspended']) as $o) {
            $items[] = ['tone' => 'red', 'title' => ucfirst($o->status).' · '.$o->name, 'detail' => 'Storefront is offline to customers',
                'href' => "/admin/operators/{$o->slug}", 'action' => 'View'];
        }
        foreach ($operators->where('status', 'onboarding')->sortBy('created_at') as $o) {
            $items[] = ['tone' => $o->created_at?->lt(now()->subWeek()) ? 'amber' : 'blue', 'title' => 'Setting up · '.$o->name,
                'detail' => 'Signed up '.$o->created_at?->diffForHumans().', not live yet', 'href' => "/admin/operators/{$o->slug}", 'action' => 'View'];
        }

        return array_slice($items, 0, 6);
    }

    /** @return list<array<string, mixed>> */
    private function top(Collection $operators, Collection $recent, Collection $before): array
    {
        $now = $recent->groupBy('operator_id')->map->sum('order_total_pence');
        $then = $before->groupBy('operator_id')->map->sum('order_total_pence');

        return $operators->map(fn (Operator $o) => [
            'id' => $o->id,
            'name' => $o->name,
            'slug' => $o->slug,
            'colour' => $o->theme['brand'] ?? '#7c5cff',
            'plan' => $o->plan?->name ?? $o->package?->name,
            'status' => $o->status,
            'sales_pence' => (int) ($now[$o->id] ?? 0),
            'growth' => ($then[$o->id] ?? 0) > 0 ? (int) round((($now[$o->id] ?? 0) - $then[$o->id]) / $then[$o->id] * 100) : null,
        ])->sortByDesc('sales_pence')->take(8)->values()->all();
    }
}
