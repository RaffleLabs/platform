@if ($theme->get('daily_spin'))
@php($prizes = $theme->get('spin_prizes'))
<section class="w section">
    <a href="{{ url('/spin') }}" class="spin-promo" data-in>
        <span class="spin-promo-wheel" aria-hidden="true">
            <x-sf.wheel :prizes="$prizes" size="mini" />
        </span>
        <span class="spin-promo-copy">
            <span class="sh-eyebrow"><x-sf.icon name="gift" :size="12" />Free every day</span>
            <b class="hf spin-promo-title">{{ $s['heading'] }}</b>
            <span class="mu">{{ $s['body'] }}</span>
            <span class="btn btn-pulse">{{ $s['button_label'] ?: 'Spin now' }} <x-sf.icon name="wheel" :size="15" /></span>
        </span>
    </a>
</section>
@endif
