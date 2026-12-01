<?php

namespace App\Payments;

use App\Models\Operator;
use App\Models\Tenant\Order;
use App\Payments\Cards\CardDetails;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * DNA Payments Checkout (developer.dnapayments.com), with the operator's own DNA account.
 *
 * start(): a one-payment access token (scope "payment integration_embedded") for the order; the customer pays
 * in DNA's payment window, opened over the operator's own checkout page (/checkout/pay/{order}). The payment is an
 * AUTH while the credit card rules are on, so ConfirmPayment can check the card before charging it.
 * check(): transaction retrieval by invoiceId with a "webapi" token. AUTH is authorised, CHARGE is paid.
 * capture/cancel/refund: /transaction/operation/charge, /cancel and /refund.
 * DNA's payment result callback (https://{site}/payments/dna) is checked for its signature and then only prompts
 * the same server-side check.
 */
class DnaGateway implements Gateway
{
    public const HOSTS = [
        'test' => ['oauth' => 'https://test-oauth.dnapayments.com/oauth2/token', 'api' => 'https://test-api.dnapayments.com', 'script' => 'https://test-pay.dnapayments.com/checkout/payment-api.js'],
        'production' => ['oauth' => 'https://oauth.dnapayments.com/oauth2/token', 'api' => 'https://api.dnapayments.com', 'script' => 'https://pay.dnapayments.com/checkout/payment-api.js'],
    ];

    private const FAILED = ['FAILED', 'REJECT', 'CANCEL', 'REFUND', 'CREDITED', 'ABANDONED'];

    public function __construct(private CardPolicy $policy) {}

    public function start(Order $order, Operator $operator, string $returnUrl): string
    {
        $order->loadMissing('customer');
        $settings = $operator->payment_settings ?? [];
        $amount = $this->amount($order->total_pence);
        $token = $this->token($operator, 'payment integration_embedded', [
            'invoiceId' => $order->reference, 'amount' => $amount, 'currency' => 'GBP', 'terminal' => (string) ($settings['terminal_id'] ?? ''),
        ]);
        if ($token === null) {
            throw new PaymentFailed('We couldn’t start the card payment. Please try again in a moment.');
        }

        $customer = $order->customer;
        $callback = $operator->url('payments/dna');
        $paymentData = [
            'invoiceId' => $order->reference,
            'description' => 'Order '.$order->reference.' at '.$operator->name,
            'amount' => (float) $amount,
            'currency' => 'GBP',
            'transactionType' => $this->policy->applies($operator) ? 'AUTH' : 'SALE',
            'paymentSettings' => [
                'terminalId' => (string) ($settings['terminal_id'] ?? ''),
                'returnUrl' => $returnUrl,
                'failureReturnUrl' => $returnUrl,
                'callbackUrl' => $callback,
                'failureCallbackUrl' => $callback,
            ],
            'customerDetails' => [
                'email' => $customer->email,
                'firstName' => $customer->first_name,
                'lastName' => $customer->last_name,
                'billingAddress' => ['firstName' => $customer->first_name, 'lastName' => $customer->last_name, 'country' => 'GB'],
            ],
            'auth' => $token,
        ];
        $order->forceFill([
            'gateway' => 'dna', 'gateway_reference' => $order->reference, 'gateway_payment_reference' => null,
            'gateway_data' => ['mode' => 'embedded', 'payment' => $paymentData, 'test' => $this->environment($operator) === 'test', 'return' => $returnUrl],
        ])->save();

        return url('/checkout/pay/'.$order->reference);
    }

    public function check(Order $order, Operator $operator): PaymentStatus
    {
        $txn = $this->transaction($order, $operator);
        if ($txn === null) {
            return PaymentStatus::Pending;
        }
        $state = strtoupper((string) ($txn['transactionState'] ?? ''));
        if (in_array($state, ['AUTH', 'CHARGE'], true)) {
            if (isset($txn['amount']) && (int) round(((float) $txn['amount']) * 100) !== $order->total_pence) {
                Log::error('DNA amount does not match the order', ['order' => $order->reference, 'amount' => $txn['amount']]);

                return PaymentStatus::Pending;
            }

            return $state === 'CHARGE' ? PaymentStatus::Paid : PaymentStatus::Authorised;
        }

        return in_array($state, self::FAILED, true) ? PaymentStatus::Failed : PaymentStatus::Pending;
    }

    public function card(Order $order, Operator $operator): CardDetails
    {
        $txn = $this->transaction($order, $operator) ?? [];
        [$bin, $last4] = CardDetails::fromMasked($txn['cardPanStarred'] ?? null);
        $funding = null;
        foreach (['cardFundingType', 'fundingType', 'cardType', 'cardCategory', 'cardFunding'] as $key) {
            if (($funding = CardDetails::normaliseFunding($txn[$key] ?? null)) !== null) {
                break;
            }
        }

        return new CardDetails($funding, $bin, $last4, isset($txn['cardSchemeName']) ? substr((string) $txn['cardSchemeName'], 0, 30) : null);
    }

    public function capture(Order $order, Operator $operator): bool
    {
        return $this->operation($order, $operator, 'charge', ['amount' => (float) $this->amount($order->total_pence)]);
    }

    public function cancel(Order $order, Operator $operator): bool
    {
        return $this->operation($order, $operator, 'cancel');
    }

    public function refund(Order $order, Operator $operator, int $pence, string $reason): bool
    {
        return $this->operation($order, $operator, 'refund', ['amount' => (float) $this->amount($pence), 'reason' => $reason]);
    }

    /** The script for DNA's payment window, test or live to match the operator's account. */
    public function script(Operator $operator): string
    {
        return self::HOSTS[$this->environment($operator)]['script'];
    }

    /**
     * DNA's payment result signature: Base64(HMAC-SHA256(client_secret, id + amount + currency + invoiceId +
     * errorCode + success)), with success as "true"/"false". $amount is the amount exactly as DNA sent it.
     */
    public function validSignature(Operator $operator, array $result, string $amount): bool
    {
        $secret = (string) (($operator->payment_settings ?? [])['client_secret'] ?? '');
        $signature = (string) ($result['signature'] ?? '');
        if ($secret === '' || $signature === '') {
            return false;
        }
        $message = ($result['id'] ?? '').($amount === '' ? '0' : $amount).($result['currency'] ?? '').($result['invoiceId'] ?? '')
            .($result['errorCode'] ?? '0').(filter_var($result['success'] ?? false, FILTER_VALIDATE_BOOL) ? 'true' : 'false');

        return hash_equals(base64_encode(hash_hmac('sha256', $message, $secret, true)), $signature);
    }

    /** @return array<string, mixed>|null */
    private function transaction(Order $order, Operator $operator): ?array
    {
        $token = $this->token($operator, 'webapi');
        if ($token === null) {
            return null;
        }
        try {
            $response = Http::withToken($token['access_token'])->acceptJson()->timeout(20)
                ->get($this->api($operator).'/transaction/'.rawurlencode($order->reference).'/search', ['field' => 'invoiceId']);
        } catch (HttpClientException|TransferException) {
            return null;
        }
        if (! $response->successful() || ! is_array($response->json())) {
            return null;
        }
        $txn = $response->json();
        if (! empty($txn['id']) && $order->gateway_payment_reference !== (string) $txn['id']) {
            $order->forceFill(['gateway_payment_reference' => (string) $txn['id']])->save();
        }

        return $txn;
    }

    /** @param  array<string, mixed>  $extra */
    private function operation(Order $order, Operator $operator, string $operation, array $extra = []): bool
    {
        if (! $order->gateway_payment_reference && $this->transaction($order, $operator) === null) {
            return false;
        }
        $token = $this->token($operator, 'webapi');
        if ($token === null || ! $order->gateway_payment_reference) {
            return false;
        }
        try {
            $response = Http::withToken($token['access_token'])->acceptJson()->asJson()->timeout(20)
                ->post($this->api($operator).'/transaction/operation/'.$operation, ['id' => $order->gateway_payment_reference] + $extra);
        } catch (HttpClientException|TransferException) {
            return false;
        }
        if (! $response->successful()) {
            Log::warning("DNA {$operation} refused", ['order' => $order->reference, 'status' => $response->status(), 'body' => $response->json()]);
        }

        return $response->successful();
    }

    /**
     * An OAuth token. Payment tokens are made for one invoice; "webapi" tokens are reused until shortly before
     * they expire.
     *
     * @param  array<string, string>  $extra
     * @return array{access_token: string, expires_in?: int, scope?: string, token_type?: string}|null
     */
    private function token(Operator $operator, string $scope, array $extra = []): ?array
    {
        $settings = $operator->payment_settings ?? [];
        $fetch = function () use ($operator, $settings, $scope, $extra) {
            try {
                $response = Http::asForm()->acceptJson()->timeout(20)->post(self::HOSTS[$this->environment($operator)]['oauth'], [
                    'grant_type' => 'client_credentials',
                    'scope' => $scope,
                    'client_id' => (string) ($settings['client_id'] ?? ''),
                    'client_secret' => (string) ($settings['client_secret'] ?? ''),
                ] + $extra);
            } catch (HttpClientException|TransferException) {
                return null;
            }
            if (! $response->successful() || ! $response->json('access_token')) {
                Log::warning('DNA token refused', ['scope' => $scope, 'status' => $response->status()]);

                return null;
            }

            return $response->json();
        };

        if ($scope !== 'webapi') {
            return $fetch();
        }
        $key = 'dna-webapi:'.$operator->id.':'.md5(($settings['client_id'] ?? '').($settings['client_secret'] ?? '').$this->environment($operator));
        $token = Cache::get($key);
        if ($token === null && ($token = $fetch()) !== null) {
            Cache::put($key, $token, max(60, (int) ($token['expires_in'] ?? 7200) - 300));
        }

        return $token;
    }

    private function environment(Operator $operator): string
    {
        return (($operator->payment_settings ?? [])['environment'] ?? 'integration') === 'production' ? 'production' : 'test';
    }

    private function api(Operator $operator): string
    {
        return self::HOSTS[$this->environment($operator)]['api'];
    }

    private function amount(int $pence): string
    {
        return number_format($pence / 100, 2, '.', '');
    }
}
