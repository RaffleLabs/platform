<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Plan;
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
        ]);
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
            'plan_id' => ['nullable', 'exists:plans,id'],
        ]);
        $operator->update($data);

        return back()->with('success', 'Operator updated.');
    }
}
