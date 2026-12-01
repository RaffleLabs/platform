<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvoiceIssued extends Mailable
{
    public function __construct(public Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your RaffleLabs invoice {$this->invoice->number}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.invoice-issued', with: [
            'billingUrl' => 'https://'.config('platform.app_host').'/sites/'.$this->invoice->operator->slug.'/billing',
            'hasCard' => $this->invoice->operator->billing_card_job !== null,
        ]);
    }
}
