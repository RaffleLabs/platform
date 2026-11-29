<?php

namespace App\Http\Controllers\Operator;

use App\Competitions\CompetitionPresenter;
use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\Winner;
use Inertia\Inertia;
use Inertia\Response;

class SiteController extends Controller
{
    public function show(Operator $operator): Response
    {
        $competitions = Competition::with('verity')->whereNull('archived_at')->get();
        $byStatus = $competitions->groupBy(fn (Competition $c) => $c->status());

        return Inertia::render('operator/overview', [
            'counts' => [
                'live' => $byStatus->get('live', collect())->count() + $byStatus->get('sold_out', collect())->count(),
                'drafts' => $byStatus->get('draft', collect())->count(),
                'awaiting_draw' => $byStatus->get('closed', collect())->count(),
                'unclaimed' => Winner::where('claim_status', 'unclaimed')->count(),
            ],
            'closingSoon' => $competitions
                ->filter(fn (Competition $c) => in_array($c->status(), ['live', 'sold_out'], true))
                ->sortBy('closes_at')->take(5)
                ->map(fn (Competition $c) => CompetitionPresenter::row($c))->values(),
            'siteUrl' => 'https://'.$operator->primaryHost(),
            'sales' => [
                'today_pence' => (int) Order::where('status', 'fulfilled')->where('created_at', '>=', now()->startOfDay())->sum('subtotal_pence'),
                'week_pence' => (int) Order::where('status', 'fulfilled')->where('created_at', '>=', now()->subDays(7))->sum('subtotal_pence'),
                'orders_week' => Order::where('status', 'fulfilled')->where('created_at', '>=', now()->subDays(7))->count(),
                'customers' => Customer::count(),
            ],
            'testMode' => $operator->payment_provider === 'test',
        ]);
    }
}
