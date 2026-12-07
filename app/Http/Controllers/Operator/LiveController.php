<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderLine;
use App\Storefront\Presence;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** The dashboard's live panel, refreshed every 15 seconds: who's on the site, today's sales, what's selling now. */
class LiveController extends Controller
{
    public function __invoke(Operator $operator, Presence $presence): JsonResponse
    {
        $dayStart = now()->timezone('Europe/London')->startOfDay()->utc();
        $hourAgo = now()->subHour();
        $paid = Order::whereIn('status', ['paid', 'fulfilled'])->where('gateway', '!=', 'test');
        $test = $operator->payment_provider === 'test';
        if ($test) {
            $paid = Order::whereIn('status', ['paid', 'fulfilled']); // test mode: show the test orders, so it isn't empty
        }

        $selling = OrderLine::query()->join('orders', 'orders.id', '=', 'order_lines.order_id')->join('competitions', 'competitions.id', '=', 'order_lines.competition_id')
            ->whereIn('orders.status', ['paid', 'fulfilled'])->where('orders.created_at', '>=', $hourAgo)->where('order_lines.status', 'entered')
            ->groupBy('order_lines.competition_id', 'competitions.title')
            ->selectRaw('competitions.title as title, SUM(order_lines.quantity) as tickets, SUM(order_lines.total_pence) as pence')
            ->orderByDesc('tickets')->limit(5)->get();

        return response()->json([
            'presence' => $presence->now(),
            'today' => [
                'takings_pence' => (int) (clone $paid)->where('created_at', '>=', $dayStart)->sum(DB::raw('subtotal_pence - discount_pence')),
                'orders' => (clone $paid)->where('created_at', '>=', $dayStart)->count(),
                'last_hour_pence' => (int) (clone $paid)->where('created_at', '>=', $hourAgo)->sum(DB::raw('subtotal_pence - discount_pence')),
            ],
            'selling' => $selling->map(fn ($r) => ['title' => $r->title, 'tickets' => (int) $r->tickets, 'pence' => (int) $r->pence])->all(),
            'latest' => Order::with('customer:id,first_name,last_name')->whereIn('status', ['paid', 'fulfilled'])->latest('id')->take(5)->get()
                ->map(fn (Order $o) => ['reference' => $o->reference, 'name' => $o->customer?->first_name.' '.mb_substr((string) $o->customer?->last_name, 0, 1).'.',
                    'pence' => $o->subtotal_pence - $o->discount_pence, 'at' => LocalTime::iso($o->created_at)])->all(),
            'test' => $test,
            'at' => LocalTime::iso(now()),
        ]);
    }
}
