<?php

namespace App\Billing;

use App\Mail\InvoicePaymentFailed;
use App\Models\Invoice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Takes payment for outstanding invoices from each operator's saved card. A payment that's still processing is
 * checked again next time; a failed one is retried after three days, up to four tries, and the operator is told.
 * Invoices for sites with no saved card wait until one is added (or are marked paid by hand in super-admin).
 */
class ChargeInvoices
{
    public const RETRY_DAYS = 3;

    public const MAX_ATTEMPTS = 4;

    public function __construct(private BillingCard $card) {}

    /** @return array{paid: int, failed: int, waiting: int} */
    public function run(?Invoice $only = null): array
    {
        $counts = ['paid' => 0, 'failed' => 0, 'waiting' => 0];
        if (! $this->card->configured()) {
            return $counts;
        }
        $invoices = $only ? collect([$only]) : Invoice::with('operator')->whereIn('status', ['due', 'failed'])
            ->where('total_pence', '>', 0)->whereNotNull('next_attempt_at')->where('next_attempt_at', '<=', now())->get();

        foreach ($invoices as $invoice) {
            try {
                $counts[$this->one($invoice)]++;
            } catch (Throwable $e) {
                Log::error('Invoice charge failed unexpectedly', ['invoice' => $invoice->number, 'error' => $e->getMessage()]);
                $counts['waiting']++;
            }
        }

        return $counts;
    }

    /** @return 'paid'|'failed'|'waiting' */
    private function one(Invoice $invoice): string
    {
        $operator = $invoice->operator;
        if ($invoice->payment_job === null) {
            if (! $operator->billing_card_job) {
                $invoice->forceFill(['next_attempt_at' => now()->addDay(), 'last_error' => 'No card saved yet.'])->save();

                return 'waiting';
            }
            $invoice->forceFill(['attempts' => $invoice->attempts + 1])->save();
            $this->card->charge($invoice);
            if ($invoice->payment_job === null) {
                return $this->failed($invoice, $invoice->last_error ?? 'The payment couldn’t be started.');
            }
        }

        return match ($this->card->status($invoice)) {
            'paid' => $this->paid($invoice),
            'failed' => $this->failed($invoice, 'Your bank declined the payment.'),
            default => $this->wait($invoice),
        };
    }

    private function paid(Invoice $invoice): string
    {
        $invoice->forceFill(['status' => 'paid', 'paid_at' => now(), 'paid_by' => 'card', 'next_attempt_at' => null, 'last_error' => null])->save();

        return 'paid';
    }

    private function wait(Invoice $invoice): string
    {
        $invoice->forceFill(['next_attempt_at' => now()->addHour()])->save();

        return 'waiting';
    }

    private function failed(Invoice $invoice, string $reason): string
    {
        $again = $invoice->attempts < self::MAX_ATTEMPTS;
        $invoice->forceFill([
            'status' => 'failed',
            'last_error' => $reason,
            'payment_job' => null,
            'payment_reference' => null,
            'next_attempt_at' => $again ? now()->addDays(self::RETRY_DAYS) : null,
        ])->save();
        if ($to = $invoice->operator->contact_email) {
            Mail::to($to)->send(new InvoicePaymentFailed($invoice, $again));
        }

        return 'failed';
    }
}
