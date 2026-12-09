<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\PlatformFee;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** RaffleLabs' view across every operator: sales through the platform and the per-order fees owed, by month. */
class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        [$month, $start, $end] = $this->month($request);
        $rows = $this->rows($start, $end);

        return Inertia::render('admin/reports', [
            'month' => $month,
            'months' => collect(range(0, 11))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'))->all(),
            'rows' => $rows,
            'totals' => [
                'orders' => $rows->sum('orders'),
                'sales_pence' => $rows->sum('sales_pence'),
                'fees_pence' => $rows->sum('fees_pence'),
                'live_operators' => Operator::where('status', 'live')->count(),
            ],
        ]);
    }

    /** The month's fees per operator, for invoicing. */
    public function export(Request $request): StreamedResponse
    {
        [$month, $start, $end] = $this->month($request);
        $rows = $this->rows($start, $end);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            Csv::put($out, ['operator', 'slug', 'billing', 'plan_or_package', 'orders', 'sales_gbp', 'fees_gbp']);
            foreach ($rows as $r) {
                Csv::put($out, [$r['name'], $r['slug'], $r['billing_model'], $r['plan'], $r['orders'], number_format($r['sales_pence'] / 100, 2, '.', ''), number_format($r['fees_pence'] / 100, 2, '.', '')]);
            }
            fclose($out);
        }, "rafflelabs-fees-{$month}.csv", ['Content-Type' => 'text/csv']);
    }

    /** @return array{0:string, 1:Carbon, 2:Carbon} */
    private function month(Request $request): array
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? (string) $request->query('month') : now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', config('platform.timezone'))->utc();

        return [$month, $start, $start->copy()->setTimezone(config('platform.timezone'))->addMonth()->utc()];
    }

    private function rows(Carbon $start, Carbon $end)
    {
        $sums = PlatformFee::where('charged_at', '>=', $start)->where('charged_at', '<', $end)
            ->groupBy('operator_id')->selectRaw('operator_id, count(*) as orders, sum(order_total_pence) as sales, sum(fee_pence) as fees')
            ->get()->keyBy('operator_id');

        return Operator::with('plan:id,name', 'package:id,name')->orderBy('name')->get()
            ->map(fn (Operator $o) => [
                'id' => $o->id, 'name' => $o->name, 'slug' => $o->slug, 'status' => $o->status, 'billing_model' => $o->billing_model,
                'plan' => $o->plan?->name ?? $o->package?->name,
                'orders' => (int) ($sums[$o->id]->orders ?? 0),
                'sales_pence' => (int) ($sums[$o->id]->sales ?? 0),
                'fees_pence' => (int) ($sums[$o->id]->fees ?? 0),
            ])
            ->sortByDesc('sales_pence')->values();
    }
}
