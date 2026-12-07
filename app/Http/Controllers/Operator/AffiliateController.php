<?php

namespace App\Http\Controllers\Operator;

use App\Growth\Affiliates;
use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Affiliate;
use App\Pricing\Money;
use App\Rules\Pounds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Promotions → Influencers: links with their own code, what each brings in, and the commission owed. */
class AffiliateController extends Controller
{
    public function index(Operator $operator, Affiliates $affiliates): Response
    {
        return Inertia::render('operator/affiliates', ['affiliates' => $affiliates->report(), 'siteUrl' => rtrim($operator->url(), '/')]);
    }

    public function store(Request $request, Operator $operator): RedirectResponse
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'min:2', 'max:30', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('affiliates', 'code')],
            'email' => ['nullable', 'email', 'max:255'],
            'commission_type' => ['required', Rule::in(['percent', 'fixed'])],
            'commission' => ['required', 'string', 'max:12'],
            'window_days' => ['required', 'integer', 'min:0', 'max:365'],
        ], ['code.regex' => 'Use letters, numbers, - and _ only.', 'code.unique' => 'That code is taken.']);
        $value = $data['commission_type'] === 'percent' ? (int) $data['commission'] : (int) Money::parse($data['commission']);
        if ($data['commission_type'] === 'percent' && ($value < 0 || $value > 50)) {
            return back()->withErrors(['commission' => 'Use a percentage from 0 to 50.']);
        }
        Affiliate::create(['name' => $data['name'], 'code' => $data['code'], 'email' => $data['email'] ?? null,
            'commission_type' => $data['commission_type'], 'commission_value' => $value, 'window_days' => $data['window_days']]);

        return back()->with('success', "Link created: {$operator->url()}?ref={$data['code']}");
    }

    public function toggle(Operator $operator, Affiliate $affiliate): RedirectResponse
    {
        $affiliate->update(['is_active' => ! $affiliate->is_active]);

        return back()->with('success', $affiliate->is_active ? 'Link turned on.' : 'Link turned off. Visitors using it are no longer counted.');
    }

    public function payout(Request $request, Operator $operator, Affiliate $affiliate): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', new Pounds(10_000_000)], 'note' => ['nullable', 'string', 'max:190']]);
        $affiliate->payouts()->create(['amount_pence' => Money::parse($data['amount']), 'note' => $data['note'] ?? null]);

        return back()->with('success', 'Payment recorded.');
    }
}
