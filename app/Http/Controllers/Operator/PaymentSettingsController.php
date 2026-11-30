<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** How the operator's checkout takes payment: the test checkout, or Cashflows with their own account. */
class PaymentSettingsController extends Controller
{
    public function edit(Operator $operator): Response
    {
        $settings = $operator->payment_settings ?? [];

        return Inertia::render('operator/settings/payments', [
            'provider' => $operator->payment_provider,
            'cashflows' => [
                'configuration_id' => $settings['configuration_id'] ?? '',
                'environment' => $settings['environment'] ?? 'integration',
                'has_api_key' => ! empty($settings['api_key']),
            ],
            'webhookUrl' => $operator->url('/payments/cashflows'),
        ]);
    }

    public function update(Request $request, Operator $operator): RedirectResponse
    {
        $current = $operator->payment_settings ?? [];
        $data = $request->validate([
            'provider' => ['required', Rule::in(['test', 'cashflows'])],
            'configuration_id' => ['nullable', 'required_if:provider,cashflows', 'string', 'max:100'],
            'api_key' => [empty($current['api_key']) ? 'required_if:provider,cashflows' : 'nullable', 'nullable', 'string', 'max:255'],
            'environment' => ['required', Rule::in(['integration', 'production'])],
        ], [
            'configuration_id.required_if' => 'Enter your Cashflows configuration ID (Cashflows Portal → Configuration → API Data).',
            'api_key.required_if' => 'Enter your Cashflows API key.',
        ]);

        // A live site must take real money: switching to the test checkout (or a Cashflows test account) would let
        // people "pay" without paying and still get real entries.
        if ($operator->status === 'live' && ($data['provider'] === 'test' || $data['environment'] !== 'production')) {
            throw ValidationException::withMessages(['provider' => 'Your site is live, so it has to take real payments. To test payments, ask us to pause your site first.']);
        }

        $operator->forceFill([
            'payment_provider' => $data['provider'],
            'payment_settings' => [
                'configuration_id' => $data['configuration_id'] ?? ($current['configuration_id'] ?? null),
                'api_key' => ($data['api_key'] ?? '') !== '' ? $data['api_key'] : ($current['api_key'] ?? null),
                'environment' => $data['environment'],
            ],
        ])->save();

        return back()->with('success', $data['provider'] === 'test'
            ? 'Test checkout on: no money is taken.'
            : 'Cashflows payments on ('.($data['environment'] === 'production' ? 'live' : 'test account').').');
    }
}
