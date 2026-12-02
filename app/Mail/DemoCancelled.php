<?php

namespace App\Mail;

use App\Demos\CalendarInvite;
use App\Demos\DemoCalendar;
use App\Models\DemoBooking;
use App\Support\LocalTime;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A demo was cancelled: tells the other side, with a cancellation that removes it from their calendar. */
class DemoCancelled extends Mailable
{
    public array $settings;

    public function __construct(public DemoBooking $booking, public bool $forTeam = false)
    {
        $this->settings = app(DemoCalendar::class)->settings();
    }

    public function envelope(): Envelope
    {
        $when = LocalTime::human($this->booking->starts_at);

        return new Envelope(subject: $this->forTeam ? "Demo cancelled: {$this->booking->name()}, {$when}" : "Your RaffleLabs demo on {$when} is cancelled");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.demo-cancelled', with: ['rebook' => 'https://'.config('platform.marketing_host').'/book-a-demo/']);
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => CalendarInvite::for($this->booking, $this->settings, cancelled: true), 'rafflelabs-demo.ics')->withMime('text/calendar; charset=utf-8; method=CANCEL')];
    }
}
