<?php

namespace App\Mail;

use App\Models\Tenant\Withdrawal;
use App\Tenancy\CurrentOperator;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class WithdrawalHandled extends Mailable
{
    public function __construct(public Withdrawal $withdrawal) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->withdrawal->status === 'paid' ? 'Your withdrawal is on its way' : 'About your withdrawal');
    }

    public function content(): Content
    {
        $operator = app(CurrentOperator::class)->get();

        return new Content(markdown: 'mail.withdrawal-handled', with: ['operator' => $operator, 'walletUrl' => $operator?->url('/account/wallet')]);
    }
}
