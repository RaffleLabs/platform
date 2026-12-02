@php($when = $booking->starts_at->copy()->setTimezone(\App\Support\LocalTime::zone()))
<x-mail::message>
@if ($forTeam)
# New demo booked

**{{ $booking->name() }}**{{ $booking->company ? ' from '.$booking->company : '' }} booked a demo.
@else
# You’re booked in, {{ $booking->first_name }}

Thanks for booking a live demo with {{ $settings['host'] }}. It’s in the attached calendar invite too.
@endif

<x-mail::panel>
**{{ $when->format('l j F Y') }}**<br>
{{ $when->format('g:ia') }} to {{ $booking->ends_at->copy()->setTimezone(\App\Support\LocalTime::zone())->format('g:ia') }} (UK time)<br>
{{ $settings['location'] }}
@if ($settings['meeting_url'])
<br>[Join the call]({{ $settings['meeting_url'] }})
@endif
</x-mail::panel>

<x-mail::table>
| | |
|:--|:--|
| Name | {{ $booking->name() }} |
| Email | {{ $booking->email }} |
@if ($booking->phone)| Phone | {{ $booking->phone }} |
@endif
@if ($booking->company)| Business | {{ $booking->company }} |
@endif
@foreach ($booking->answers ?? [] as [$q, $a])
@if ($a !== '')| {{ $q }} | {{ str_replace(["\r", "\n", '|'], [' ', ' ', '/'], $a) }} |
@endif
@endforeach
</x-mail::table>

@if ($forTeam)
Reply to this email to contact them directly.
@else
Need to change it? You can cancel and pick a new time here:

<x-mail::button :url="$manage">Manage your booking</x-mail::button>

See you then,<br>
The RaffleLabs team
@endif
</x-mail::message>
