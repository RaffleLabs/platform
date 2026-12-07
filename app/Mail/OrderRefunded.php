<?php

namespace App\Mail;

use App\Models\Tenant\Order;
use App\Tenancy\CurrentOperator;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderRefunded extends Mailable
{
    /** @param list<int> $lineIds */
    public function __construct(public Order $order, public array $lineIds, public int $cardPence, public int $creditPence, public string $reason) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your refund for order {$this->order->reference}");
    }

    public function content(): Content
    {
        $operator = app(CurrentOperator::class)->get();

        return new Content(markdown: 'mail.order-refunded', with: [
            'operator' => $operator,
            'lines' => $this->order->lines->whereIn('id', $this->lineIds)->values(),
            'orderUrl' => $operator?->url('/orders/'.$this->order->reference),
        ]);
    }
}
