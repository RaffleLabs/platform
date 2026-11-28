<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderLine;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Sales over a period: by day, by competition, and what offers and credit cost. */
class ReportController extends Controller
{
    public function index(Request $request, Operator $operator): Response
    {
        $days = in_array((int) $request->query('days'), [7, 30, 90], true) ? (int) $request->query('days') : 30;
        $zone = config('platform.timezone');
        $from = now()->setTimezone($zone)->startOfDay()->subDays($days - 1)->utc();

        $orders = Order::where('status', 'fulfilled')->where('created_at', '>=', $from)
            ->get(['id', 'subtotal_pence', 'discount_pence', 'credit_applied_pence', 'total_pence', 'created_at']);

        $byDay = [];
        for ($d = $from->copy()->setTimezone($zone); $d->lte(now()->setTimezone($zone)); $d->addDay()) {
            $byDay[$d->toDateString()] = ['date' => $d->toDateString(), 'sales_pence' => 0, 'orders' => 0];
        }
        foreach ($orders as $o) {
            $day = Carbon::parse($o->created_at)->setTimezone($zone)->toDateString();
            if (isset($byDay[$day])) {
                $byDay[$day]['sales_pence'] += $o->subtotal_pence - $o->discount_pence;
                $byDay[$day]['orders']++;
            }
        }

        $top = OrderLine::query()
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->join('competitions', 'competitions.id', '=', 'order_lines.competition_id')
            ->where('orders.status', 'fulfilled')->where('orders.created_at', '>=', $from)->where('order_lines.status', 'entered')
            ->groupBy('order_lines.competition_id', 'competitions.title')
            ->selectRaw('order_lines.competition_id as id, competitions.title as title, sum(order_lines.quantity) as tickets, sum(order_lines.total_pence) as sales_pence')
            ->orderByDesc('sales_pence')->limit(10)->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'title' => $r->title, 'tickets' => (int) $r->tickets, 'sales_pence' => (int) $r->sales_pence]);

        $sales = (int) $orders->sum(fn ($o) => $o->subtotal_pence - $o->discount_pence);

        return Inertia::render('operator/reports', [
            'days' => $days,
            'totals' => [
                'sales_pence' => $sales,
                'card_pence' => (int) $orders->sum('total_pence'),
                'orders' => $orders->count(),
                'average_pence' => $orders->count() ? intdiv($sales, $orders->count()) : 0,
                'discounts_pence' => (int) $orders->sum('discount_pence'),
                'credit_pence' => (int) $orders->sum('credit_applied_pence'),
                'new_customers' => Customer::where('created_at', '>=', $from)->count(),
            ],
            'byDay' => array_values($byDay),
            'top' => $top,
        ]);
    }
}
