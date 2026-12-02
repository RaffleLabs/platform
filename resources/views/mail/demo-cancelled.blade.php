@php($when = $booking->starts_at->copy()->setTimezone(\App\Support\LocalTime::zone()))
<x-mail::message>
@if ($forTeam)
# Demo cancelled

**{{ $booking->name() }}**{{ $booking->company ? ' from '.$booking->company : '' }} cancelled their demo on {{ $when->format('l j F, g:ia') }}. The time is free again.
@else
# Your demo is cancelled

Hi {{ $booking->first_name }}, your RaffleLabs demo on **{{ $when->format('l j F, g:ia') }}** (UK time) has been cancelled.

If you’d still like to see the platform, pick another time:

<x-mail::button :url="$rebook">Book a new time</x-mail::button>

The RaffleLabs team
@endif
</x-mail::message>
