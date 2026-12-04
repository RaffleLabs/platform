@php
    $tz = \App\Support\LocalTime::zone();
    $qs = fn (array $q) => '/book-a-demo/?'.http_build_query($q).'#book';
@endphp
<x-mk.layout title="Book a Live Demo | RaffleLabs"
    description="Book a free 30-minute live demo of a RaffleLabs competition website: pick a time that suits you and see the platform, payments, RMG licensing and funding."
    :path="$path" :breadcrumbs="[['Book a live demo', '/book-a-demo/']]">
    <x-mk.page-hero eyebrow="Live demo" title="See the platform in action" lead="Grab a free {{ $settings['duration'] }}-minute walkthrough with {{ $settings['host'] }}. We’ll show you the platform live, answer your questions, and talk through how we’d build for your competition - web build, payments and RMG licensing. No pressure, no obligation." />

    <section class="s" id="book" style="padding-top:36px;scroll-margin-top:80px">
        <div class="w">
            <div class="bk" data-booking>
                <aside class="bk-info">
                    <div class="bk-host" aria-hidden="true">{{ mb_substr($settings['host'], 0, 1) }}</div>
                    <p class="su" style="font-size:14px;margin-top:12px">{{ $settings['host'] }} · RaffleLabs</p>
                    <h2 class="d" style="font-size:24px;margin-top:2px">{{ $settings['title'] }}</h2>
                    <ul class="bk-meta">
                        <li><x-mk.icon name="calendar" /> {{ $settings['duration'] }} minutes</li>
                        <li><x-mk.icon name="users" /> {{ $settings['location'] }}</li>
                        <li><x-mk.icon name="pound" /> Free, no obligation</li>
                    </ul>
                    @if ($chosen)
                        <p class="bk-chosen"><x-mk.icon name="calendar" /> {{ $chosen->format('l j F Y') }}<br>{{ $chosen->format('g:ia') }} to {{ $chosen->copy()->addMinutes($settings['duration'])->format('g:ia') }} (UK time)</p>
                    @endif
                    <p class="mu" style="font-size:14px;margin-top:14px">“Hi, I’m Liam. On the call I’ll give you a proper look under the hood and help you work out the right setup for your business - bring your questions.”</p>
                    <p class="mu bk-cover-h" style="font-size:14px;margin-top:16px">What we’ll cover:</p>
                    <ul class="bk-cover mu">
                        <li class="check">A live tour of the platform, tailored to your competition</li>
                        <li class="check">Straight answers on payments, licensing and funding</li>
                        <li class="check">A clear picture of what a build with us looks like</li>
                    </ul>
                </aside>

                <div class="bk-main">
                    @if ($errors->has('time'))<p class="bk-alert" role="alert">{{ $errors->first('time') }}</p>@endif

                    @if (! $settings['enabled'] || (! $anyFree && ! $next && ! $prev))
                        <h2 class="d bk-h" data-bk-focus tabindex="-1">Request a demo</h2>
                        <p class="mu" style="margin-bottom:16px">There are no times to book online right now. Send us your details and we’ll arrange a time with you.</p>
                        <x-mk.enquiry type="demo" button="Request my demo" company message />
                    @elseif ($step === 'details')
                        <p><a class="link bk-back" href="{{ $qs(['date' => $chosen->toDateString()]) }}" data-bk rel="nofollow">← Back to times</a></p>
                        <h2 class="d bk-h" data-bk-focus tabindex="-1">Your details</h2>
                        <form method="post" action="/book-a-demo/" class="bk-form" novalidate>
                            @csrf
                            <input type="hidden" name="date" value="{{ $chosen->toDateString() }}">
                            <input type="hidden" name="time" value="{{ $chosen->format('H:i') }}">
                            <div class="hp" aria-hidden="true"><label>Leave this empty <input type="text" name="nickname" tabindex="-1" autocomplete="off"></label></div>
                            <div class="bk-row">
                                <x-mk.bk-field name="first_name" label="First name" required autocomplete="given-name" />
                                <x-mk.bk-field name="last_name" label="Last name" autocomplete="family-name" />
                            </div>
                            <x-mk.bk-field name="email" type="email" label="Email" required autocomplete="email" />
                            <div class="bk-row">
                                <x-mk.bk-field name="phone" type="tel" label="Phone" autocomplete="tel" />
                                <x-mk.bk-field name="company" label="Business name" autocomplete="organization" />
                            </div>
                            @foreach ($settings['questions'] as $q)
                                @php($name = 'answers['.$q['id'].']')
                                @php($key = 'answers.'.$q['id'])
                                <div class="field">
                                    <label for="q-{{ $q['id'] }}">{{ $q['label'] }}@if ($q['required'])<span class="req" aria-hidden="true"> *</span>@endif</label>
                                    @if ($q['type'] === 'select')
                                        <select class="input" id="q-{{ $q['id'] }}" name="{{ $name }}" @if ($q['required']) required @endif @error($key) aria-invalid="true" aria-describedby="e-{{ $q['id'] }}" @enderror>
                                            <option value="">Choose…</option>
                                            @foreach ($q['options'] as $opt)<option @selected(old($key) === $opt)>{{ $opt }}</option>@endforeach
                                        </select>
                                    @elseif ($q['type'] === 'textarea')
                                        <textarea class="input" id="q-{{ $q['id'] }}" name="{{ $name }}" rows="3" @if ($q['required']) required @endif @error($key) aria-invalid="true" aria-describedby="e-{{ $q['id'] }}" @enderror>{{ old($key) }}</textarea>
                                    @else
                                        <input class="input" id="q-{{ $q['id'] }}" type="text" name="{{ $name }}" value="{{ old($key) }}" @if ($q['required']) required @endif @error($key) aria-invalid="true" aria-describedby="e-{{ $q['id'] }}" @enderror>
                                    @endif
                                    @error($key)<span class="error" id="e-{{ $q['id'] }}">{{ $message }}</span>@enderror
                                </div>
                            @endforeach
                            <button type="submit" class="btn btn-lime btn-lg" style="width:100%;justify-content:center;margin-top:6px">Confirm booking</button>
                            <p class="su" style="font-size:13px;margin-top:10px">We’ll email you a confirmation and a calendar invite. See our <a class="link" href="/privacy-policy/">privacy policy</a>.</p>
                        </form>
                    @else
                        <div class="bk-cal-wrap">
                            <div class="bk-cal">
                                <div class="bk-month">
                                    <h2 class="d bk-h" data-bk-focus tabindex="-1">{{ $month->format('F Y') }}</h2>
                                    <div class="bk-nav">
                                        @if ($prev)<a href="{{ $qs(['month' => $prev]) }}" data-bk rel="nofollow" aria-label="Previous month">‹</a>@else<span aria-hidden="true">‹</span>@endif
                                        @if ($next)<a href="{{ $qs(['month' => $next]) }}" data-bk rel="nofollow" aria-label="Next month">›</a>@else<span aria-hidden="true">›</span>@endif
                                    </div>
                                </div>
                                <table class="bk-grid" role="grid" aria-label="Choose a day in {{ $month->format('F Y') }}">
                                    <thead><tr>@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<th scope="col" abbr="{{ $d }}">{{ $d }}</th>@endforeach</tr></thead>
                                    <tbody>
                                        @foreach ($grid as $week)
                                            <tr>
                                                @foreach ($week as $day)
                                                    <td>
                                                        @if (! $day['in'])
                                                        @elseif ($day['free'] > 0)
                                                            @php($label = \Illuminate\Support\Carbon::parse($day['date'])->format('l j F').', '.$day['free'].' '.($day['free'] === 1 ? 'time' : 'times').' available')
                                                            <a href="{{ $qs(['date' => $day['date']]) }}" data-bk rel="nofollow" @class(['day', 'free', 'today' => $day['today']]) aria-label="{{ $label }}" @if ($date && $date->toDateString() === $day['date']) aria-current="date" @endif>{{ $day['day'] }}</a>
                                                        @else
                                                            <span @class(['day', 'today' => $day['today']])>{{ $day['day'] }}</span>
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                <p class="su" style="font-size:12px;margin-top:10px">Times are in UK time.</p>
                            </div>
                            <div class="bk-times">
                                @if ($date)
                                    <h3 class="bk-day">{{ $date->format('l j F') }}</h3>
                                    @if ($slots)
                                        <ul>
                                            @foreach ($slots as $s)
                                                <li><a href="{{ $qs(['date' => $date->toDateString(), 'time' => $s['value']]) }}" data-bk rel="nofollow" class="slot">{{ $s['label'] }}</a></li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <p class="mu" style="font-size:14px">No times left on this day. Please pick another.</p>
                                    @endif
                                @else
                                    <p class="mu bk-pick">{{ $anyFree ? 'Pick a highlighted day to see times.' : 'No free times this month.'.($next ? ' Try next month.' : '') }}</p>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </div>
            <p class="su" style="text-align:center;font-size:14px;margin-top:16px">Can’t find a time that works? <a class="link" href="/contact/">Contact us</a> and we’ll fit around you.</p>
        </div>
    </section>
</x-mk.layout>
