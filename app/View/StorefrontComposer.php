<?php

namespace App\View;

use App\Storefront\Basket;
use App\Storefront\StorefrontStats;
use App\Storefront\Theme;
use App\Tenancy\CurrentOperator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/** What every storefront view gets: the operator, its theme, the basket count and the signed-in customer. */
class StorefrontComposer
{
    public function __construct(private CurrentOperator $current, private Basket $basket) {}

    /** @var \WeakMap<object, array<int, array<string, mixed>>>|null Worked out once per request and operator (tests send several requests through one app). */
    private ?\WeakMap $shared = null;

    /**
     * The website builder's live preview: ?sf_preview=<token>. The builder stored the (already cleaned) unsaved
     * design under that token for this operator only.
     *
     * @return array<string, mixed>|null
     */
    private function preview(int $operatorId): ?array
    {
        $token = request()->query('sf_preview');
        if (! is_string($token) || ! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }
        $stored = Cache::get("sf-preview:{$token}");

        return is_array($stored) && ($stored['operator'] ?? null) === $operatorId ? (array) $stored['theme'] : null;
    }

    public function compose(View $view): void
    {
        $operator = $this->current->get();
        if ($operator === null) {
            return;
        }
        $this->shared ??= new \WeakMap;
        $perRequest = $this->shared[request()] ?? [];
        if (! isset($perRequest[$operator->id])) {
            $preview = $this->preview($operator->id);
            $shared = [
                'operator' => $operator,
                'theme' => Theme::for($operator, $preview),
                'previewing' => $preview !== null,
                'previewToken' => $preview !== null ? request()->query('sf_preview') : null,
                'basketCount' => $this->basket->count(),
                'customer' => Auth::guard('customer')->user(),
                'winsToday' => null,
            ];
            if ($shared['theme']->get('show_wins_today')) {
                $shared['winsToday'] = app(StorefrontStats::class)->instantWinsToday();
            }
            $perRequest[$operator->id] = $shared;
            $this->shared[request()] = $perRequest;
        }
        $view->with($perRequest[$operator->id]);
    }
}
