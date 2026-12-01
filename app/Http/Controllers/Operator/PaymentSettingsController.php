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

/**
 * How the operator's checkout takes payment: the test checkout, or their own Cashflows or DNA Payments account.
 * Secrets are stored encrypted and never sent back to the browser. Also where the credit card rules from the
 * DCMS code can be switched off (they're on by default).
 */
class PaymentSettingsController extends Controller
{
    public const SECRETS = ['api_key', 'client_secret'];

    public function edit(Operator $operator): Response
    {
        $s = $operator->payment_settings ?? [];

        return Inertia::render('operator/settings/payments', [
            'provider' => $operator->payment_provider,
            'settings' => [
                'environment' => $s['environment'] ?? 'integration',
                'checkout' => $s['checkout'] ?? 'embedded',
                'card_rules' => (bool) ($s['card_rules'] ?? true),
                'configuration_id' => $s['configuration_id'] ?? '',
                'has_api_key' => ! empty($s['api_key']),
                'client_id' => $s['client_id'] ?? '',
                'terminal_id' => $s['terminal_id'] ?? '',
                'has_client_secret' => ! empty($s['client_secret']),
            ],
            'webhookUrl' => $operator->url('payments/cashflows'),
            'dnaCallbackUrl' => $operator->url('payments/dna'),
            'creditLimit' => (int) config('payments.credit_card_monthly_limit_pence'),
        ]);
    }

    public function update(Request $request, Operator $operator): RedirectResponse
    {
        $current = $operator->payment_settings ?? [];
        $data = $request->validate([
            'provider' => ['required', Rule::in(['test', 'cashflows', 'dna'])],
            'environment' => ['required', Rule::in(['integration', 'production'])],
            'checkout' => ['nullable', Rule::in(['embedded', 'hosted'])],
            'card_rules' => ['boolean'],
            'configuration_id' => ['nullable', 'required_if:provider,cashflows', 'string', 'max:100'],
            'api_key' => [empty($current['api_key']) ? 'required_if:provider,cashflows' : 'nullable', 'nullable', 'string', 'max:255'],
            'client_id' => ['nullable', 'required_if:provider,dna', 'string', 'max:100'],
            'terminal_id' => ['nullable', 'required_if:provider,dna', 'string', 'max:100'],
            'client_secret' => [empty($current['client_secret']) ? 'required_if:provider,dna' : 'nullable', 'nullable', 'string', 'max:255'],
        ], [
            'configuration_id.required_if' => 'Enter your Cashflows configuration ID (Cashflows Portal → Configuration → API Data).',
            'api_key.required_if' => 'Enter your Cashflows API key.',
            'client_id.required_if' => 'Enter the client ID DNA Payments gave you.',
            'terminal_id.required_if' => 'Enter your DNA Payments terminal ID.',
            'client_secret.required_if' => 'Enter your DNA Payments client secret.',
        ]);

        // A live site must take real money: switching to the test checkout (or a provider's test account) would let
        // people "pay" without paying and still get real entries.
        if ($operator->status === 'live' && ($data['provider'] === 'test' || $data['environment'] !== 'production')) {
            throw ValidationException::withMessages(['provider' => 'Your site is live, so it has to take real payments. To test payments, ask us to pause your site first.']);
        }

        $keep = fn (string $key) => ($data[$key] ?? '') !== '' ? $data[$key] : ($current[$key] ?? null);
        $operator->forceFill([
            'payment_provider' => $data['provider'],
            'payment_settings' => [
                'environment' => $data['environment'],
                'checkout' => $data['checkout'] ?? ($current['checkout'] ?? 'embedded'),
                'card_rules' => $request->boolean('card_rules', true),
                'configuration_id' => $keep('configuration_id'),
                'api_key' => $keep('api_key'),
                'client_id' => $keep('client_id'),
                'terminal_id' => $keep('terminal_id'),
                'client_secret' => $keep('client_secret'),
            ],
        ])->save();

        $account = $data['environment'] === 'production' ? 'live' : 'test account';

        return back()->with('success', match ($data['provider']) {
            'test' => 'Test checkout on: no money is taken.',
            'dna' => "DNA Payments on ({$account}).",
            default => "Cashflows payments on ({$account}).",
        });
    }
}
