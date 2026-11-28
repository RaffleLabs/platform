<?php

namespace App\Mail;

use App\Models\Tenant\Winner;
use App\Tenancy\CurrentOperator;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PrizeWon extends Mailable
{
    public function __construct(public Winner $winner, public bool $credited = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "You’ve won: {$this->winner->prize_name}");
    }

    public function content(): Content
    {
        $operator = app(CurrentOperator::class)->get();

        return new Content(markdown: 'mail.prize-won', with: [
            'operator' => $operator,
            'competition' => $this->winner->competition,
            'accountUrl' => 'https://'.$operator?->primaryHost().'/account',
        ]);
    }
}
