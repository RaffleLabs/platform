<?php

namespace App\Payments;

use App\Models\Operator;
use App\Models\Tenant\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cashflows Gateway, Hosted Payment Page (developer.cashflows.com, "Hosted Payment Page Quick Start").
 *
 * start(): POST /payment-jobs creates a payment job; the customer is sent to its links.action.url.
 * check(): GET /payment-jobs/{job}/payments/{payment}; "Paid" means paid.
 * Cashflows' webhook (configured in the Cashflows Portal to https://{site}/payments/cashflows) only says
 * that a status changed: CashflowsWebhookController then calls check() and fulfils.
 *
 * Every request carries the operator's ConfigurationId and a Hash: SHA-512 (hex) of the API key followed by
 * the exact request body (empty for a GET).
 */
class CashflowsGateway implements Gateway
{
    public const HOSTS = [
        'integration' => 'https://gateway-int.cashflows.com/api/gateway',
        'production' => 'https://gateway.cashflows.com/api/gateway',
    ];

    private const FAILED = ['Failed', 'Declined', 'Cancelled', 'Canceled', 'Expired', 'Rejected', 'Voided', 'Refunded'];

    public function start(Order $order, Operator $operator, string $returnUrl): string
    {
        $order->loadMissing('customer');
        $body = json_encode([
            'amountToCollect' => number_format($order->total_pence / 100, 2, '.', ''),
            'currency' => 'GBP',
            'locale' => 'en_GB',
            'order' => [
                'orderNumber' => $order->reference,
                'billingAddress' => ['firstName' => $order->customer->first_name, 'lastName' => $order->customer->last_name],
                'billingIdentity' => ['emailAddress' => $order->customer->email],
            ],
            'parameters' => [
                'returnUrlSuccess' => $returnUrl,
                'returnUrlFailed' => $returnUrl,
                'returnUrlCancelled' => $returnUrl,
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $response = $this->send($operator, 'POST', '/payment-jobs', $body);
        $data = $response->json('data') ?? [];
        $action = $response->json('links.action.url');
        if (! $response->successful() || ! $action || empty($data['reference'])) {
            Log::warning('Cashflows payment job not created', ['order' => $order->reference, 'status' => $response->status(), 'body' => $response->json()]);
            throw new PaymentFailed('We couldn’t start the card payment. Please try again in a moment.');
        }

        $order->forceFill([
            'gateway' => 'cashflows',
            'gateway_reference' => (string) $data['reference'],
            'gateway_payment_reference' => isset($data['payments'][0]['reference']) ? (string) $data['payments'][0]['reference'] : null,
        ])->save();

        return $action;
    }

    public function check(Order $order, Operator $operator): PaymentStatus
    {
        if (! $order->gateway_reference || ! $order->gateway_payment_reference) {
            return PaymentStatus::Pending;
        }
        $response = $this->send($operator, 'GET', "/payment-jobs/{$order->gateway_reference}/payments/{$order->gateway_payment_reference}");
        if (! $response->successful()) {
            return PaymentStatus::Pending; // try again later; never fulfil on doubt
        }
        $status = (string) ($response->json('data.status') ?? $response->json('status') ?? '');
        $amount = $response->json('data.amountToCollect') ?? $response->json('amountToCollect');

        if ($status === 'Paid') {
            if ($amount !== null && (int) round(((float) $amount) * 100) !== $order->total_pence) {
                Log::error('Cashflows amount does not match the order', ['order' => $order->reference, 'amount' => $amount]);

                return PaymentStatus::Pending;
            }

            return PaymentStatus::Paid;
        }

        return in_array($status, self::FAILED, true) ? PaymentStatus::Failed : PaymentStatus::Pending;
    }

    private function send(Operator $operator, string $method, string $path, string $body = ''): Response
    {
        $settings = $operator->payment_settings ?? [];
        $host = self::HOSTS[$settings['environment'] ?? 'integration'] ?? self::HOSTS['integration'];
        try {
            return Http::withHeaders([
                'ConfigurationId' => (string) ($settings['configuration_id'] ?? ''),
                'Hash' => hash('sha512', ($settings['api_key'] ?? '').$body),
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(20)->withBody($body, 'application/json')->send($method, $host.$path);
        } catch (ConnectionException $e) {
            Log::warning('Cashflows unreachable', ['path' => $path, 'error' => $e->getMessage()]);
            throw new PaymentFailed('The payment provider isn’t responding. Please try again in a moment.');
        }
    }
}
