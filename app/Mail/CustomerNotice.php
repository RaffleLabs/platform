<?php

namespace App\Mail;

use App\Tenancy\CurrentOperator;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * The automatic customer emails (App\Storefront\Emails): welcome, draw results, closing soon and basket
 * reminders. One class, a view per kind. Marketing ones carry an unsubscribe link and List-Unsubscribe header.
 */
class CustomerNotice extends Mailable
{
    /** @param array<string, mixed> $data */
    public function __construct(public string $kind, public string $subjectLine, public array $data = [], public ?string $unsubscribeUrl = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function headers(): Headers
    {
        // Both headers: Gmail and Yahoo ask bulk senders for one-click unsubscribe (a POST to the same link).
        return new Headers(text: $this->unsubscribeUrl ? ['List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'] : []);
    }

    public function content(): Content
    {
        $operator = app(CurrentOperator::class)->get();

        return new Content(markdown: 'mail.notice-'.str_replace('_', '-', $this->kind), with: $this->data + [
            'operator' => $operator,
            'siteUrl' => rtrim((string) $operator?->url(), '/'),
            'unsubscribeUrl' => $this->unsubscribeUrl,
        ]);
    }
}
