<?php

namespace App\Mail;

use App\Models\Tenant\Order;
use App\Tenancy\CurrentOperator;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use RaffleLabs\Verity\Facades\Verity;

class OrderConfirmed extends Mailable
{
    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "You’re in! Order {$this->order->reference}");
    }

    public function content(): Content
    {
        $operator = app(CurrentOperator::class)->get();
        $owner = $this->order->customer->ownerRef();
        $lines = $this->order->lines->map(function ($line) use ($owner) {
            $tickets = $line->status === 'entered'
                ? collect(Verity::entriesFor($line->competition->verity_ref, $owner))
                    ->filter(fn ($e) => ($e['group'] ?? null) === $line->entry_reference)->pluck('ticket')->sort()->values()->all()
                : [];

            return ['line' => $line, 'tickets' => $tickets];
        });

        return new Content(markdown: 'mail.order-confirmed', with: [
            'operator' => $operator,
            'lines' => $lines,
            'orderUrl' => 'https://'.$operator?->primaryHost().'/orders/'.$this->order->reference,
        ]);
    }
}
