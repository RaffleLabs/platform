<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\DiscountCode;
use App\Pricing\Money;
use App\Rules\Pounds;
use App\Storefront\Upsells;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Discount codes and refer-a-friend. (Sale prices and bundles are set on each competition.) */
class OfferController extends Controller
{
    public function index(Operator $operator): Response
    {
        return Inertia::render('operator/offers', [
            'codes' => DiscountCode::with('competition:id,title')->latest('id')->get()->map(fn (DiscountCode $d) => [
                'id' => $d->id, 'code' => $d->code, 'description' => $d->description, 'label' => $d->label(),
                'min_spend_pence' => $d->min_spend_pence, 'max_uses' => $d->max_uses, 'uses' => $d->uses,
                'once_per_customer' => $d->once_per_customer, 'is_active' => $d->is_active,
                'competition' => $d->competition?->title, 'starts_at' => LocalTime::iso($d->starts_at), 'ends_at' => LocalTime::iso($d->ends_at),
                'discounted_pence' => (int) $d->redemptions()->sum('amount_pence'),
            ]),
            'competitions' => Competition::whereNotNull('verity_ref')->whereNull('archived_at')->orderByDesc('closes_at')->get(['id', 'title']),
            'referralReward' => $operator->referral_reward_pence ? Money::format($operator->referral_reward_pence) : '',
            'upsell' => Upsells::settings($operator),
            'upsellReport' => app(Upsells::class)->report(30),
        ]);
    }

    public function upsells(Request $request, Operator $operator): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['boolean'],
            'headline' => ['nullable', 'string', 'max:60'],
            'mode' => ['required', Rule::in(['auto', 'picked'])],
            'competitions' => ['array', 'max:12'],
            'competitions.*' => ['integer', Rule::exists('competitions', 'id')],
        ]);
        $operator->forceFill(['upsell' => [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'headline' => trim((string) ($data['headline'] ?? '')),
            'mode' => $data['mode'],
            'competitions' => array_values(array_unique(array_map('intval', $data['competitions'] ?? []))),
        ]])->save();

        return back()->with('success', $data['enabled'] ?? false ? 'Upsells are on.' : 'Upsells are off.');
    }

    public function store(Request $request, Operator $operator): RedirectResponse
    {
        $request->merge(['code' => Str::upper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('discount_codes', 'code')],
            'description' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::in(['percent', 'fixed'])],
            'value' => ['required', 'string', 'max:12'],
            'min_spend' => ['nullable', new Pounds(1_000_000)],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'once_per_customer' => ['boolean'],
            'competition_id' => ['nullable', 'integer', Rule::exists('competitions', 'id')],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ], ['code.regex' => 'Use letters, numbers, - and _ only.', 'code.unique' => 'You already have that code.']);

        if ($data['type'] === 'percent') {
            $value = (int) $data['value'];
            if ($value < 1 || $value > 100 || ! ctype_digit((string) $data['value'])) {
                throw ValidationException::withMessages(['value' => 'Enter a whole percentage from 1 to 100.']);
            }
        } else {
            $value = Pounds::looksLikePounds($data['value']) ? Money::parse($data['value']) : null;
            if (! $value) {
                throw ValidationException::withMessages(['value' => 'Enter an amount in pounds, e.g. 5.']);
            }
        }

        DiscountCode::create([
            'code' => $data['code'],
            'description' => $data['description'] ?? null,
            'type' => $data['type'],
            'value' => $value,
            'min_spend_pence' => Money::parse($data['min_spend'] ?? null) ?? 0,
            'max_uses' => $data['max_uses'] ?? null,
            'once_per_customer' => $request->boolean('once_per_customer', true),
            'competition_id' => $data['competition_id'] ?? null,
            'starts_at' => LocalTime::fromInput($data['starts_at'] ?? null),
            'ends_at' => LocalTime::fromInput($data['ends_at'] ?? null),
        ]);

        return back()->with('success', "Code {$data['code']} created.");
    }

    public function toggle(Operator $operator, DiscountCode $code): RedirectResponse
    {
        $code->update(['is_active' => ! $code->is_active]);

        return back()->with('success', $code->is_active ? "{$code->code} is on." : "{$code->code} is off.");
    }

    public function destroy(Operator $operator, DiscountCode $code): RedirectResponse
    {
        if ($code->uses > 0) {
            throw ValidationException::withMessages(['code' => 'This code has been used, so it’s kept for your records. Turn it off instead.']);
        }
        $code->delete();

        return back()->with('success', 'Code deleted.');
    }

    public function referrals(Request $request, Operator $operator): RedirectResponse
    {
        $data = $request->validate(['reward' => ['nullable', new Pounds(100_00)]]);
        $operator->forceFill(['referral_reward_pence' => Money::parse($data['reward'] ?? null) ?? 0])->save();

        return back()->with('success', $operator->referral_reward_pence ? 'Refer a friend is on.' : 'Refer a friend is off.');
    }
}
