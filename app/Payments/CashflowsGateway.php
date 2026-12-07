<?php

namespace App\Payments;

use App\Models\Operator;
use App\Models\Tenant\Order;
use App\Payments\Cards\CardDetails;
use App\Payments\Cashflows\CashflowsClient;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;

/**
 * Cashflows Gateway (developer.cashflows.com), with the operator's own Cashflows account.
 *
 * Embedded (the default): POST /payment-intents creates an intent; the customer pays on the operator's own
 * site (/checkout/pay/{order}) in card fields Cashflows hosts (cashflows-clientlib-js), so they never leave it.
 * Hosted: POST /payment-jobs creates a job and the customer is sent to Cashflows' payment page.
 *
 * check() asks Cashflows server to server. "Paid" is paid; "Pending" with a last status of "Reserved" is an
 * authorisation (the operator's Auto Capture setting is off), which ConfirmPayment captures or cancels after the
 * credit card rules. Cashflows' notification (https://{site}/payments/cashflows) is only a prompt to check.
 */
class CashflowsGateway implements Gateway
{
    private const FAILED = ['Failed', 'Declined', 'Cancelled', 'Canceled', 'Expired', 'Rejected', 'Voided', 'Refunded', 'Abandoned'];

    public function start(Order $order, Operator $operator, string $returnUrl): string
    {
        $order->loadMissing('customer');
        $client = $this->client($operator);
        $orderDetails = [
            'orderNumber' => $order->reference,
            'billingAddress' => ['firstName' => $order->customer->first_name, 'lastName' => $order->customer->last_name],
            'billingIdentity' => ['emailAddress' => $order->customer->email],
        ];

        if ($this->embedded($operator)) {
            $response = $client->send('POST', '/payment-intents/', [
                'amountToCollect' => CashflowsClient::amount($order->total_pence),
                'currency' => 'GBP',
                'locale' => 'en_GB',
                'paymentMethodsToUse' => ['Card'],
                'order' => $orderDetails,
            ]);
            $job = $response->json('data.paymentJobReference');
            $token = $response->json('data.token');
            if (! $response->successful() || ! $job || ! $token) {
                $this->failed($order, $response);
            }
            $order->forceFill([
                'gateway' => 'cashflows', 'gateway_reference' => (string) $job, 'gateway_payment_reference' => null,
                'gateway_data' => ['mode' => 'embedded', 'token' => (string) $token, 'integration' => $client->isIntegration(), 'return' => $returnUrl],
            ])->save();

            return url('/checkout/pay/'.$order->reference);
        }

        $response = $client->send('POST', '/payment-jobs', [
            'amountToCollect' => CashflowsClient::amount($order->total_pence),
            'currency' => 'GBP',
            'locale' => 'en_GB',
            'order' => $orderDetails,
            'parameters' => ['returnUrlSuccess' => $returnUrl, 'returnUrlFailed' => $returnUrl, 'returnUrlCancelled' => $returnUrl],
        ]);
        $data = $response->json('data') ?? [];
        $action = $response->json('links.action.url');
        if (! $response->successful() || ! $action || empty($data['reference'])) {
            $this->failed($order, $response);
        }
        $order->forceFill([
            'gateway' => 'cashflows',
            'gateway_reference' => (string) $data['reference'],
            'gateway_payment_reference' => isset($data['payments'][0]['reference']) ? (string) $data['payments'][0]['reference'] : null,
            'gateway_data' => ['mode' => 'hosted'],
        ])->save();

        return $action;
    }

    public function check(Order $order, Operator $operator): PaymentStatus
    {
        if (! $order->gateway_reference) {
            return PaymentStatus::Pending;
        }
        $client = $this->client($operator);
        $token = ($order->gateway_data ?? [])['token'] ?? null;

        if ($token !== null) {
            $response = $client->send('GET', '/payment-intents/'.$token);
            $data = $response->json('data') ?? [];
            $status = (string) ($data['paymentStatus'] ?? '');
            $last = (string) ($data['lastPaymentStatus'] ?? '');
            $amount = $data['amountToCollect'] ?? null;
        } else {
            if (! $this->paymentReference($order, $client)) {
                return PaymentStatus::Pending;
            }
            $response = $client->send('GET', "/payment-jobs/{$order->gateway_reference}/payments/{$order->gateway_payment_reference}");
            $status = (string) ($response->json('data.status') ?? $response->json('status') ?? '');
            $last = (string) ($response->json('data.lastPaymentStatus') ?? '');
            $amount = $response->json('data.amountToCollect') ?? $response->json('amountToCollect');
        }
        if (! $response->successful()) {
            return PaymentStatus::Pending; // try again later; never fulfil on doubt
        }

        $taken = $status === 'Paid';
        $reserved = in_array($status, ['Reserved', 'Authorised', 'Authorized'], true) || ($status === 'Pending' && $last === 'Reserved');
        if ($taken || $reserved) {
            if ($amount !== null && (int) round(((float) $amount) * 100) !== $order->total_pence) {
                Log::error('Cashflows amount does not match the order', ['order' => $order->reference, 'amount' => $amount]);

                return PaymentStatus::Pending;
            }

            return $taken ? PaymentStatus::Paid : PaymentStatus::Authorised;
        }

        return in_array($status, self::FAILED, true) ? PaymentStatus::Failed : PaymentStatus::Pending;
    }

    public function card(Order $order, Operator $operator): CardDetails
    {
        $client = $this->client($operator);
        $data = null;
        if ($this->paymentReference($order, $client)) {
            $response = $client->send('GET', "/payment-jobs/{$order->gateway_reference}/payments/{$order->gateway_payment_reference}");
            $data = $response->successful() ? $response->json() : null;
        }
        if ($data === null) {
            $response = $client->send('GET', "/payment-jobs/{$order->gateway_reference}");
            $data = $response->successful() ? $response->json() : null;
        }

        $masked = CashflowsClient::find($data, ['TruncatedCardNumber', 'truncatedCardNumber', 'maskedCardNumber', 'cardNumberMasked']);
        [$bin, $last4] = CardDetails::fromMasked(is_string($masked) ? $masked : null);
        $funding = CardDetails::normaliseFunding(CashflowsClient::find($data, ['cardFundingType', 'fundingType', 'fundingSource', 'cardType', 'cardCategory']));
        $scheme = CashflowsClient::find($data, ['cardScheme', 'scheme', 'cardBrand', 'paymentMethod']);

        return new CardDetails($funding, $bin, $last4, is_string($scheme) ? substr($scheme, 0, 30) : null);
    }

    public function capture(Order $order, Operator $operator): bool
    {
        $client = $this->client($operator);
        if (! $this->paymentReference($order, $client)) {
            return false;
        }
        $response = $client->send('POST', "/payment-jobs/{$order->gateway_reference}/payments/{$order->gateway_payment_reference}/captures", [
            'amountToCapture' => CashflowsClient::amount($order->total_pence),
            'isFinalCapture' => 'true',
        ]);

        return $this->ok($order, 'capture', $response);
    }

    public function cancel(Order $order, Operator $operator): bool
    {
        $client = $this->client($operator);
        if (! $this->paymentReference($order, $client)) {
            return false;
        }
        $path = "/payment-jobs/{$order->gateway_reference}/payments/{$order->gateway_payment_reference}/cancel";
        $response = $client->send('POST', $path);
        if (in_array($response->status(), [404, 405], true)) {
            $response = $client->send('PATCH', $path);
        }

        return $this->ok($order, 'cancel', $response);
    }

    public function refund(Order $order, Operator $operator, int $pence, string $reason): bool
    {
        $client = $this->client($operator);
        if (! $this->paymentReference($order, $client)) {
            return false;
        }
        // Each refund needs its own number: an order can be refunded a part at a time.
        $count = (int) (($order->gateway_data ?? [])['refunds'] ?? 0);
        $response = $client->send('POST', "/payment-jobs/{$order->gateway_reference}/payments/{$order->gateway_payment_reference}/refunds", [
            'amountToRefund' => CashflowsClient::amount($pence),
            'refundNumber' => $order->reference.'-R'.($count === 0 ? '' : $count + 1),
        ]);
        if ($response->successful()) {
            $order->forceFill(['gateway_data' => ['refunds' => $count + 1] + ($order->gateway_data ?? [])])->save();
        }

        return $this->ok($order, 'refund', $response);
    }

    public function embedded(Operator $operator): bool
    {
        return (($operator->payment_settings ?? [])['checkout'] ?? 'embedded') === 'embedded';
    }

    private function client(Operator $operator): CashflowsClient
    {
        return new CashflowsClient($operator->payment_settings ?? []);
    }

    /** The payment's own reference within the job: known from a hosted job, looked up for an embedded one. */
    private function paymentReference(Order $order, CashflowsClient $client): bool
    {
        if ($order->gateway_payment_reference) {
            return true;
        }
        if (! $order->gateway_reference) {
            return false;
        }
        $response = $client->send('GET', "/payment-jobs/{$order->gateway_reference}");
        $payments = (array) ($response->json('data.payments') ?? []);
        $reference = $payments ? (end($payments)['reference'] ?? null) : null;
        if (! $response->successful() || ! $reference) {
            return false;
        }
        $order->forceFill(['gateway_payment_reference' => (string) $reference])->save();

        return true;
    }

    private function ok(Order $order, string $action, Response $response): bool
    {
        if (! $response->successful()) {
            Log::warning("Cashflows {$action} refused", ['order' => $order->reference, 'status' => $response->status(), 'body' => $response->json()]);
        }

        return $response->successful();
    }

    private function failed(Order $order, Response $response): never
    {
        Log::warning('Cashflows payment not created', ['order' => $order->reference, 'status' => $response->status(), 'body' => $response->json()]);
        throw new PaymentFailed('We couldn’t start the card payment. Please try again in a moment.');
    }
}
