<?php

namespace App\Billing;

use App\Models\Invoice;
use App\Models\Operator;
use App\Payments\Cards\CardDetails;
use App\Payments\Cashflows\CashflowsClient;
use App\Payments\PaymentFailed;
use Illuminate\Support\Facades\Log;

/**
 * The card each operator pays RaffleLabs with, saved on RaffleLabs' own Cashflows account (config/payments.php,
 * rafflelabs_cashflows) as an "Unscheduled" recurring payment (developer.cashflows.com, recurring payments):
 *  - start(): a zero-amount parent payment job; the operator enters their card on Cashflows' page, with 3-D Secure;
 *  - complete(): once Cashflows says the card is verified, the parent job becomes the operator's billing card;
 *  - charge(): each invoice is a child payment of that parent, taken without the operator being present.
 * The card number never touches RaffleLabs: only Cashflows' references and the last four digits are kept.
 */
class BillingCard
{
    private const OK = ['Paid', 'Verified'];

    private const FAILED = ['Failed', 'Declined', 'Cancelled', 'Canceled', 'Expired', 'Rejected', 'Voided', 'Abandoned'];

    public function configured(): bool
    {
        $c = config('payments.rafflelabs_cashflows');

        return ! empty($c['configuration_id']) && ! empty($c['api_key']);
    }

    /** Starts saving a card and returns the Cashflows page to send the operator to. */
    public function start(Operator $operator, string $returnUrl, string $email): string
    {
        $response = $this->client()->send('POST', '/payment-jobs', [
            'amountToCollect' => '0.00',
            'currency' => 'GBP',
            'locale' => 'en_GB',
            'options' => ['IsRecurringPaymentJobParent'],
            'recurrenceCriteria' => ['recurrenceType' => 'Unscheduled'],
            'order' => ['orderNumber' => 'CARD-'.$operator->id.'-'.now()->format('YmdHis'), 'billingIdentity' => ['emailAddress' => $email]],
            'parameters' => ['returnUrlSuccess' => $returnUrl, 'returnUrlFailed' => $returnUrl, 'returnUrlCancelled' => $returnUrl],
        ]);
        $job = $response->json('data.reference');
        $action = $response->json('links.action.url');
        if (! $response->successful() || ! $job || ! $action) {
            Log::warning('Billing card setup not started', ['operator' => $operator->id, 'status' => $response->status(), 'body' => $response->json()]);
            throw new PaymentFailed('We couldn’t open the card page just now. Please try again in a moment.');
        }
        $operator->forceFill(['billing_card_pending_job' => (string) $job])->save();

        return $action;
    }

    /** After the operator comes back from Cashflows: true when the card was verified and is now saved. */
    public function complete(Operator $operator): bool
    {
        $job = $operator->billing_card_pending_job;
        if (! $job) {
            return $operator->billing_card_job !== null;
        }
        $response = $this->client()->send('GET', "/payment-jobs/{$job}");
        $payments = (array) ($response->json('data.payments') ?? []);
        $payment = $payments ? end($payments) : [];
        $status = (string) ($payment['status'] ?? $response->json('data.status') ?? '');
        if (! $response->successful() || ! in_array($status, self::OK, true)) {
            return false;
        }
        [, $last4] = CardDetails::fromMasked((string) CashflowsClient::find($response->json(), ['TruncatedCardNumber', 'truncatedCardNumber', 'maskedCardNumber']));
        $operator->forceFill([
            'billing_card_job' => $job, 'billing_card_pending_job' => null, 'billing_card_last4' => $last4, 'billing_card_added_at' => now(),
        ])->save();

        return true;
    }

    /** Takes an invoice from the saved card. The result is read with status(). */
    public function charge(Invoice $invoice): void
    {
        $operator = $invoice->operator;
        $response = $this->client()->send('POST', '/payment-jobs', [
            'amountToCollect' => CashflowsClient::amount($invoice->total_pence),
            'currency' => 'GBP',
            'locale' => 'en_GB',
            'parentPaymentJobReference' => $operator->billing_card_job,
            'order' => ['orderNumber' => $invoice->number],
            'recurrenceCriteria' => ['recurrenceType' => 'Unscheduled'],
        ]);
        if (! $response->successful() || ! $response->json('data.reference')) {
            $invoice->forceFill(['last_error' => 'Cashflows didn’t accept the payment ('.$response->status().').'])->save();
            Log::warning('Billing charge not created', ['invoice' => $invoice->number, 'status' => $response->status(), 'body' => $response->json()]);

            return;
        }
        $invoice->forceFill([
            'payment_job' => (string) $response->json('data.reference'),
            'payment_reference' => ($ref = $response->json('data.payments.0.reference')) ? (string) $ref : null,
        ])->save();
    }

    /** paid | failed | pending */
    public function status(Invoice $invoice): string
    {
        $client = $this->client();
        if (! $invoice->payment_reference) {
            $response = $client->send('GET', "/payment-jobs/{$invoice->payment_job}");
            $payments = (array) ($response->json('data.payments') ?? []);
            $ref = $payments ? (end($payments)['reference'] ?? null) : null;
            if (! $ref) {
                return 'pending';
            }
            $invoice->forceFill(['payment_reference' => (string) $ref])->save();
        }
        $response = $client->send('GET', "/payment-jobs/{$invoice->payment_job}/payments/{$invoice->payment_reference}");
        $status = (string) ($response->json('data.status') ?? '');
        $amount = $response->json('data.amountToCollect');

        return match (true) {
            ! $response->successful() => 'pending',
            $status === 'Paid' && ($amount === null || (int) round(((float) $amount) * 100) === $invoice->total_pence) => 'paid',
            in_array($status, self::FAILED, true) => 'failed',
            default => 'pending',
        };
    }

    private function client(): CashflowsClient
    {
        return new CashflowsClient(config('payments.rafflelabs_cashflows'));
    }
}
