<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvoicePaymentFailed extends Mailable
{
    public function __construct(public Invoice $invoice, public bool $willRetry) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "We couldn’t take payment for RaffleLabs invoice {$this->invoice->number}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.invoice-payment-failed', with: [
            'billingUrl' => 'https://'.config('platform.app_host').'/sites/'.$this->invoice->operator->slug.'/billing',
        ]);
    }
}
