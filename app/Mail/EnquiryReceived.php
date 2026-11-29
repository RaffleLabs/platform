<?php

namespace App\Mail;

use App\Models\Enquiry;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class EnquiryReceived extends Mailable
{
    public function __construct(public Enquiry $enquiry) {}

    public function envelope(): Envelope
    {
        $type = Enquiry::TYPES[$this->enquiry->type] ?? $this->enquiry->type;

        return new Envelope(
            subject: "New {$type} enquiry: {$this->enquiry->first_name} {$this->enquiry->last_name}",
            replyTo: [new Address($this->enquiry->email, trim($this->enquiry->first_name.' '.$this->enquiry->last_name))],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.enquiry-received');
    }
}
