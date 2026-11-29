@if ($stats['instant_today'] > 0 || $stats['paid'] > 0)
<section class="w">
    <div class="live-strip" data-in>
        @if ($stats['instant_today'] > 0)
            <b class="hf live-num bc" data-count="{{ $stats['instant_today'] }}">{{ number_format($stats['instant_today']) }}</b>
            <div class="live-copy">
                <span class="cc-badge is-tint"><span class="dot live"></span>Live</span>
                <b class="hf">Instant {{ $stats['instant_today'] === 1 ? 'win' : 'wins' }} today</b>
                <span class="mu">Real prizes won today. Yours could be next.</span>
            </div>
        @else
            <b class="hf live-num" style="color:var(--ac)" data-count="{{ intdiv($stats['paid'], 100) }}" data-prefix="£">{{ \App\Pricing\Money::format($stats['paid']) }}</b>
            <div class="live-copy">
                <span class="cc-badge is-tint"><x-sf.icon name="trophy" :size="11" />Paid out</span>
                <b class="hf">Won by our players</b>
                <span class="mu">{{ number_format($stats['winners']) }} {{ $stats['winners'] === 1 ? 'winner' : 'winners' }} so far. Yours could be next.</span>
            </div>
        @endif
        @if ($s['button_label'])
            <a href="{{ url('/competitions'.($stats['instant_today'] > 0 ? '?instant=1' : '')) }}" class="btn live-cta">{{ $s['button_label'] }} <x-sf.icon name="arrow" :size="15" /></a>
        @endif
    </div>
</section>
@endif
