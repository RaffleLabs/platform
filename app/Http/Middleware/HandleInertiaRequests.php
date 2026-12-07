<?php

namespace App\Http\Middleware;

use App\Models\Tenant\Winner;
use App\Models\Tenant\Withdrawal;
use App\Tenancy\CurrentOperator;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user('web'),
                'isPlatformAdmin' => (bool) $request->user('web')?->isPlatformAdmin(),
            ],
            'flash' => ['success' => fn () => $request->session()->get('success')],
            // The operator whose admin this is (/sites/{operator}/…), and the user's other sites for the switcher.
            'site' => function () use ($request) {
                $operator = app(CurrentOperator::class)->get();
                if ($operator === null || ! $request->routeIs('operator.*')) {
                    return null;
                }
                $role = $request->user('web')?->roleAt($operator);

                return [
                    'id' => $operator->id,
                    'slug' => $operator->slug,
                    'name' => $operator->name,
                    'status' => $operator->status,
                    'role' => $role ?? ($request->user('web')?->isPlatformAdmin() ? 'rafflelabs' : null),
                    'canPublish' => in_array($role, ['owner', 'admin'], true) || (bool) $request->user('web')?->isPlatformAdmin(),
                    'url' => rtrim($operator->url(), '/'),
                    'plan' => $operator->billing_model === 'done_for_you' ? $operator->package?->name : $operator->plan?->name,
                    'colour' => $operator->theme['brand'] ?? '#7c5cff',
                    // Counts for the sidebar badges: things waiting on the operator.
                    'counts' => [
                        'winners' => Winner::whereIn('claim_status', ['unclaimed', 'claimed'])->count(),
                        'withdrawals' => Withdrawal::where('status', 'requested')->count(),
                    ],
                    'cashWallet' => (bool) $operator->cash_wallet,
                ];
            },
            'sites' => fn () => $request->user('web')?->operators()->orderBy('name')->get(['operators.id', 'operators.slug', 'operators.name'])
                ->map(fn ($o) => $o->only('id', 'slug', 'name'))->values() ?? [],
        ]);
    }
}
