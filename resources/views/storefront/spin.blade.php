<x-sf.layout title="Daily free spin" active="spin">
    @php($M = \App\Pricing\Money::class)
    <div class="w spin-page">
        <div class="page-head stack" style="--gap:8px;text-align:center;align-items:center">
            <span class="sh-eyebrow"><x-sf.icon name="gift" :size="12" />Free every day · No purchase needed</span>
            <h1 class="hf page-title">Spin to <span class="bc">win</span></h1>
            <p class="mu" style="max-width:460px">One free spin a day for site credit to use on any competition. A new spin unlocks at midnight.</p>
        </div>

        <div class="spin-stage" data-spin="{{ url('/spin') }}" data-segments="{{ count($prizes) }}" data-confetti-on="win"
             @if ($today) data-done="{{ $today['index'] }}" @endif>
            <div class="spin-wheel-wrap">
                <span class="spin-glow" aria-hidden="true"></span>
                <x-sf.wheel :prizes="$prizes" />
            </div>
            <div class="stack spin-side" style="--gap:12px;align-items:center;text-align:center">
                @if (! $customer)
                    <p><b>Log in or create a free account to spin.</b></p>
                    <div class="row" style="--gap:8px;justify-content:center">
                        <a class="btn btn-lg btn-pulse" href="{{ url('/register') }}">Join free</a>
                        <a class="ghost btn-lg" href="{{ url('/login') }}">Log in</a>
                    </div>
                @elseif ($onBreak)
                    <p class="notice">You’re taking a break, so the daily spin is paused until your break ends.</p>
                @elseif ($today)
                    <p class="spin-result" data-spin-result role="status">Today’s spin: <b class="bc">{{ $today['label'] }}</b>. Come back tomorrow for another go.</p>
                    <span class="mu">Next spin in <b data-countdown="{{ now()->setTimezone(\App\Support\LocalTime::zone())->addDay()->startOfDay()->utc()->toIso8601String() }}" data-format="clock">tomorrow</b></span>
                @else
                    <button type="button" class="btn btn-lg btn-pulse spin-btn" data-spin-go>Spin the wheel <x-sf.icon name="wheel" :size="16" /></button>
                    <p class="spin-result" data-spin-result role="status" aria-live="polite"></p>
                @endif
            </div>
        </div>

        <section class="card spin-odds">
            <b class="hf" style="font-size:18px">What you can win</b>
            <ul>
                @php($total = max(1, array_sum(array_column($prizes, 'weight'))))
                @foreach ($prizes as $p)
                    <li><span>{{ $p['label'] }}</span><span class="mu">{{ $p['credit_pence'] ? $M::format($p['credit_pence']).' site credit' : 'No prize' }} · {{ rtrim(rtrim(number_format(100 * $p['weight'] / $total, 1), '0'), '.') }}% chance</span></li>
                @endforeach
            </ul>
            <p class="mu" style="font-size:12px">One spin per account per day (UK time). Credit goes straight into your account and can be used on any competition. Spins are paused while you’re taking a break. <a class="link" href="{{ url('/terms') }}">Terms</a></p>
        </section>
    </div>
</x-sf.layout>
