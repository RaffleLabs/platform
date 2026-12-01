<?php

namespace App\Demos;

use App\Models\DemoBooking;

/** An .ics calendar invite for a booked demo (works with Google Calendar, Outlook and Apple Calendar). */
class CalendarInvite
{
    public static function for(DemoBooking $booking, array $settings, bool $cancelled = false): string
    {
        $fmt = fn ($t) => $t->copy()->utc()->format('Ymd\THis\Z');
        $esc = fn (?string $v) => str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], (string) $v);
        $where = $settings['meeting_url'] ?: $settings['location'];
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//RaffleLabs//Demo booking//EN', 'CALSCALE:GREGORIAN',
            'METHOD:'.($cancelled ? 'CANCEL' : 'PUBLISH'),
            'BEGIN:VEVENT',
            'UID:demo-'.$booking->id.'@rafflelabs.co.uk',
            'DTSTAMP:'.$fmt(now()),
            'DTSTART:'.$fmt($booking->starts_at),
            'DTEND:'.$fmt($booking->ends_at),
            'SUMMARY:'.$esc($settings['title'].($booking->company ? ' · '.$booking->company : '')),
            'DESCRIPTION:'.$esc("Your RaffleLabs live demo with {$settings['host']}.\n".$settings['location'].($settings['meeting_url'] ? "\nJoin: ".$settings['meeting_url'] : '')),
            'LOCATION:'.$esc($where),
            'STATUS:'.($cancelled ? 'CANCELLED' : 'CONFIRMED'),
            'SEQUENCE:'.($cancelled ? 1 : 0),
            'END:VEVENT', 'END:VCALENDAR',
        ];

        // Long lines are folded, as the format requires (by character, so accented letters aren't split).
        return implode("\r\n", array_map(fn ($l) => implode("\r\n ", mb_str_split($l, 60)), $lines))."\r\n";
    }

    /** A link that opens Google Calendar with the event filled in. */
    public static function googleLink(DemoBooking $booking, array $settings): string
    {
        $fmt = fn ($t) => $t->copy()->utc()->format('Ymd\THis\Z');

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $settings['title'],
            'dates' => $fmt($booking->starts_at).'/'.$fmt($booking->ends_at),
            'details' => "Your RaffleLabs live demo with {$settings['host']}.",
            'location' => $settings['meeting_url'] ?: $settings['location'],
        ]);
    }
}
