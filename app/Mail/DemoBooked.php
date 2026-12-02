<?php

namespace App\Mail;

use App\Demos\CalendarInvite;
use App\Demos\DemoCalendar;
use App\Models\DemoBooking;
use App\Support\LocalTime;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A demo booking: the confirmation to the person who booked, or (forTeam) the heads-up to RaffleLabs. Both carry the invite. */
class DemoBooked extends Mailable
{
    public array $settings;

    public function __construct(public DemoBooking $booking, public bool $forTeam = false)
    {
        $this->settings = app(DemoCalendar::class)->settings();
    }

    public function envelope(): Envelope
    {
        $when = LocalTime::human($this->booking->starts_at);

        return new Envelope(
            subject: $this->forTeam ? "Demo booked: {$this->booking->name()}, {$when}" : "Your RaffleLabs demo is booked: {$when}",
            replyTo: $this->forTeam ? [new Address($this->booking->email, $this->booking->name())] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.demo-booked', with: ['manage' => 'https://'.config('platform.marketing_host').'/book-a-demo/booked/'.$this->booking->token.'/']);
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => CalendarInvite::for($this->booking, $this->settings), 'rafflelabs-demo.ics')->withMime('text/calendar; charset=utf-8; method=PUBLISH')];
    }
}
