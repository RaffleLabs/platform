<?php

namespace App\Http\Controllers\Admin;

use App\Admin\PlatformDashboard;
use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Package;
use App\Models\Plan;
use App\Operators\CreateOperator;
use App\Storefront\Theme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OperatorController extends Controller
{
    private const STATUSES = ['onboarding', 'live', 'paused', 'suspended'];

    public function index(Request $request): Response
    {
        $q = $request->string('q')->toString();
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : null;
        $sales = (new PlatformDashboard)->salesByOperator();

        $operators = Operator::with('plan:id,name', 'package:id,name', 'domains:id,operator_id,host,is_primary,verified_at')->withCount('users')
            ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%$q%")->orWhere('slug', 'like', "%$q%")))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderBy('name')->paginate(25)->withQueryString();
        $operators->getCollection()->transform(function (Operator $o) use ($sales) {
            $theme = Theme::for($o);
            $domain = $o->domains->firstWhere('is_primary', true);

            return [
                'id' => $o->id, 'name' => $o->name, 'slug' => $o->slug, 'status' => $o->status, 'billing_model' => $o->billing_model,
                'plan' => $o->plan?->name, 'package' => $o->package?->name, 'users_count' => $o->users_count,
                'colour' => $theme->get('brand'), 'logo' => $theme->logoUrl(),
                'host' => $domain?->verified_at ? $domain->host : $o->freeHost(),
                'sales_pence' => $sales[$o->id] ?? 0,
                'created_at' => $o->created_at?->toIso8601String(),
            ];
        });

        return Inertia::render('admin/operators/index', [
            'operators' => $operators,
            'counts' => ['all' => Operator::count()] + Operator::query()->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all(),
            'filters' => ['q' => $q, 'status' => $status],
            'plans' => Plan::orderBy('sort_order')->get(['id', 'name']),
            'packages' => Package::orderBy('sort_order')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, CreateOperator $create): RedirectResponse
    {
        $central = config('platform.central_connection');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique("{$central}.operators", 'slug'), Rule::notIn(CreateOperator::RESERVED_SLUGS)],
            'billing_model' => ['required', Rule::in(['monthly', 'done_for_you'])],
            'plan_id' => ['nullable', Rule::exists("{$central}.plans", 'id')],
            'package_id' => ['nullable', Rule::exists("{$central}.packages", 'id')],
            'owner_name' => ['required', 'string', 'max:100'],
            'owner_email' => ['required', 'email', 'max:255'],
        ], [
            'slug.regex' => 'Use lower-case letters, numbers and single hyphens, e.g. northstar-prizes.',
            'slug.not_in' => 'That address is reserved. Choose another.',
            'slug.unique' => 'That address is taken.',
        ]);

        $operator = $create([
            'name' => $data['name'], 'slug' => $data['slug'], 'billing_model' => $data['billing_model'],
            'plan_id' => $data['plan_id'] ?? null, 'package_id' => $data['package_id'] ?? null,
        ], ['name' => $data['owner_name'], 'email' => $data['owner_email']], sendPasswordLink: true);

        return to_route('admin.operators.show', $operator)->with('success', "{$operator->name} is set up. The owner has been emailed a link to choose a password.");
    }

    public function show(Operator $operator): Response
    {
        $theme = Theme::for($operator);

        return Inertia::render('admin/operators/show', [
            'operator' => $operator->load('plan', 'package', 'domains', 'users:id,name,email,created_at', 'addons'),
            'freeHost' => $operator->freeHost(),
            'siteUrl' => $operator->url(),
            'brand' => ['colour' => $theme->get('brand'), 'logo' => $theme->logoUrl()],
            'stats' => (new PlatformDashboard)->operator($operator),
            'monthlyPence' => $operator->billing_model === 'done_for_you' ? $operator->package?->hosting_monthly_pence : $operator->plan?->monthly_price_pence,
            'plans' => Plan::orderBy('sort_order')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Operator $operator): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
            'billing_model' => ['required', Rule::in(['monthly', 'done_for_you'])],
            'plan_id' => ['nullable', Rule::exists(config('platform.central_connection').'.plans', 'id')],
        ]);
        $operator->update($data);

        return back()->with('success', 'Operator updated.');
    }
}
