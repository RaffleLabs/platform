@php
    $tz = \App\Support\LocalTime::zone();
    $start = $booking->starts_at->copy()->setTimezone($tz);
    $end = $booking->ends_at->copy()->setTimezone($tz);
@endphp
<x-mk.layout title="Your Demo Booking | RaffleLabs" description="Your RaffleLabs live demo booking: the time, how to join, add it to your calendar, or cancel and pick a new time."
    :path="$path" robots="noindex, nofollow">
    <section class="page-hero">
        <div class="w narrow" style="text-align:center">
            @if ($booking->isCancelled())
                <span class="pill">Cancelled</span>
                <h1 class="d">Your demo is cancelled</h1>
                <p class="lead mu">{{ session('demo_cancelled') ? 'Done. We’ve let the team know.' : 'This booking was cancelled.' }} You can pick a new time whenever suits you.</p>
                <div class="ctas-left" style="justify-content:center"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a new time</a></div>
            @else
                <span class="pill">Booked</span>
                <h1 class="d">You’re booked in, {{ $booking->first_name }}</h1>
                <p class="lead mu">We’ve emailed a confirmation and calendar invite to {{ $booking->email }}.</p>
            @endif
        </div>
    </section>
    @unless ($booking->isCancelled())
        <section class="s" style="padding-top:24px">
            <div class="w narrow">
                <div class="cd pad bk-confirm">
                    <h2 class="d" style="font-size:22px">{{ $settings['title'] }}</h2>
                    <ul class="bk-meta" style="margin-top:12px">
                        <li><x-mk.icon name="calendar" /> <strong>{{ $start->format('l j F Y') }}, {{ $start->format('g:ia') }} to {{ $end->format('g:ia') }}</strong> (UK time)</li>
                        <li><x-mk.icon name="users" /> {{ $settings['location'] }}</li>
                        @if ($settings['meeting_url'])<li><x-mk.icon name="arrow" /> <a class="link" href="{{ $settings['meeting_url'] }}" rel="noopener" target="_blank">Join the call</a></li>@endif
                    </ul>
                    <div class="ctas-left">
                        <a href="{{ $google }}" class="btn" rel="noopener" target="_blank">Add to Google Calendar</a>
                        <a href="/book-a-demo/booked/{{ $booking->token }}/invite.ics" class="btn">Download calendar invite (.ics)</a>
                    </div>
                    @if ($canCancel)
                        <form method="post" action="/book-a-demo/booked/{{ $booking->token }}/cancel" class="bk-cancel" data-confirm-cancel>
                            @csrf
                            <p class="mu" style="font-size:14px">Can’t make it? Cancel and pick a new time.</p>
                            <button type="submit" class="btn">Cancel this booking</button>
                        </form>
                    @endif
                </div>
            </div>
        </section>
    @endunless
</x-mk.layout>
