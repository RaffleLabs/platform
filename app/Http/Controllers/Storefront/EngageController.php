<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Customer;
use App\Storefront\Activity;
use App\Storefront\DailySpin;
use App\Storefront\Theme;
use App\Tenancy\CurrentOperator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The live activity feed and the free daily spin. */
class EngageController extends Controller
{
    public function activity(): JsonResponse
    {
        $operator = app(CurrentOperator::class)->get();
        $theme = Theme::for($operator);
        // Only shared when the operator shows activity somewhere on the site.
        $shown = $theme->get('activity_toasts') || collect($theme->sections())->contains(fn ($s) => $s['type'] === 'live_feed' && $s['enabled']);
        abort_unless($shown, 404);

        return response()->json(['items' => Activity::recent($operator->id)])->header('Cache-Control', 'public, max-age=15');
    }

    public function spinPage(Request $request, DailySpin $spins): View
    {
        $theme = $this->spinTheme();
        /** @var Customer|null $customer */
        $customer = $request->user('customer');

        return view('storefront.spin', [
            'prizes' => $theme->get('spin_prizes'),
            'today' => $customer ? $spins->today($customer, $theme) : null,
            'onBreak' => $customer?->isTakingABreak() ?? false,
        ]);
    }

    public function spin(Request $request, DailySpin $spins): JsonResponse
    {
        $theme = $this->spinTheme();
        /** @var Customer $customer */
        $customer = $request->user('customer');
        if ($customer->isTakingABreak()) {
            return response()->json(['message' => 'You’re taking a break, so the daily spin is paused until it ends.'], 403);
        }
        $result = $spins->spin($customer, $theme);
        if ($result === null) {
            return response()->json(['message' => 'You’ve had today’s spin. Come back tomorrow!', 'today' => $spins->today($customer, $theme)], 409);
        }

        return response()->json($result + ['balance_pence' => (int) $customer->fresh()->credit_pence]);
    }

    private function spinTheme(): Theme
    {
        $theme = Theme::for(app(CurrentOperator::class)->get());
        abort_unless($theme->get('daily_spin'), 404);

        return $theme;
    }
}
