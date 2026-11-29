<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Package;
use App\Models\Plan;
use App\Operators\CreateOperator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OperatorController extends Controller
{
    public function index(Request $request): Response
    {
        $q = $request->string('q')->toString();

        return Inertia::render('admin/operators/index', [
            'operators' => Operator::with('plan:id,name', 'package:id,name')->withCount('users')
                ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%$q%")->orWhere('slug', 'like', "%$q%")))
                ->orderBy('name')->paginate(25)->withQueryString(),
            'filters' => ['q' => $q],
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
        return Inertia::render('admin/operators/show', [
            'operator' => $operator->load('plan', 'package', 'domains', 'users:id,name,email', 'addons'),
            'freeHost' => $operator->freeHost(),
            'plans' => Plan::orderBy('sort_order')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Operator $operator): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['onboarding', 'live', 'paused', 'suspended'])],
            'billing_model' => ['required', Rule::in(['monthly', 'done_for_you'])],
            'plan_id' => ['nullable', Rule::exists(config('platform.central_connection').'.plans', 'id')],
        ]);
        $operator->update($data);

        return back()->with('success', 'Operator updated.');
    }
}
