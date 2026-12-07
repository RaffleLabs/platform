<?php

namespace App\Http\Controllers\Operator;

use App\Growth\Membership;
use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Membership as MembershipModel;
use App\Models\Tenant\MembershipPlan;
use App\Pricing\Money;
use App\Rules\Pounds;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Grow → Members' club: monthly plans that give site credit, and who's a member. */
class MembershipController extends Controller
{
    public function index(Operator $operator): Response
    {
        $active = MembershipModel::with('plan', 'customer:id,first_name,last_name,email')->whereIn('status', ['active', 'past_due'])->latest('id')->get();

        return Inertia::render('operator/members', [
            'supported' => Membership::supported($operator),
            'siteUrl' => rtrim($operator->url(), '/'),
            'plans' => MembershipPlan::withCount(['memberships as members_count' => fn ($q) => $q->whereIn('status', ['active', 'past_due'])])
                ->orderBy('sort_order')->orderBy('price_pence')->get()->map(fn (MembershipPlan $p) => [
                    'id' => $p->id, 'name' => $p->name, 'description' => $p->description, 'is_active' => $p->is_active,
                    'price_pence' => $p->price_pence, 'credit_pence' => $p->credit_pence, 'members' => (int) $p->members_count,
                ]),
            'monthly_pence' => (int) $active->sum(fn ($m) => $m->plan->price_pence),
            'members' => $active->take(100)->map(fn (MembershipModel $m) => [
                'id' => $m->id, 'plan' => $m->plan->name, 'status' => $m->status, 'cancelling' => $m->cancel_at_period_end !== null,
                'renews' => LocalTime::iso($m->current_period_ends_at),
                'customer' => $m->customer ? ['id' => $m->customer->id, 'name' => $m->customer->name(), 'email' => $m->customer->email] : null,
            ]),
        ]);
    }

    public function store(Request $request, Operator $operator): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:300'],
            'price' => ['required', new Pounds(100_000)],
            'credit' => ['required', new Pounds(100_000)],
        ]);
        $price = (int) Money::parse($data['price']);
        if ($price < 100) {
            throw ValidationException::withMessages(['price' => 'The monthly price needs to be at least £1.']);
        }
        MembershipPlan::create(['name' => $data['name'], 'description' => $data['description'] ?? null, 'price_pence' => $price,
            'credit_pence' => (int) Money::parse($data['credit']), 'sort_order' => MembershipPlan::max('sort_order') + 1]);

        return back()->with('success', "{$data['name']} plan created. It’s on your site at /members.");
    }

    public function toggle(Operator $operator, MembershipPlan $plan): RedirectResponse
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return back()->with('success', $plan->is_active
            ? "{$plan->name} is open to new members."
            : "{$plan->name} is closed to new members. Existing members are cancelled at their next renewal.");
    }
}
