<?php

namespace App\Mail;

use App\Customers\WelcomeLink;
use App\Models\Tenant\Customer;
use App\Tenancy\CurrentOperator;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To a customer moved across from the operator's old platform: set a password to carry on. */
class AccountMoved extends Mailable
{
    public function __construct(public Customer $customer, public string $link, public int $balancePence) {}

    public function envelope(): Envelope
    {
        $name = app(CurrentOperator::class)->get()?->name;

        return new Envelope(subject: "Your {$name} account has moved: set your password");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.account-moved', with: ['operator' => app(CurrentOperator::class)->get(), 'days' => WelcomeLink::DAYS]);
    }
}
