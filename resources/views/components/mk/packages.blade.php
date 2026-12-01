@props(['packages', 'plan' => null, 'headingLevel' => 'h3'])
@php($plan ??= app(\App\Marketing\MarketingContent::class)->plan())
@php($then = $plan ? 'then '.$plan['monthly_price'].'/month + '.$plan['per_order_fee'].' per order' : '')
<div class="g4" style="align-items:start;display:grid;gap:18px;grid-template-columns:repeat(auto-fit,minmax(230px,1fr))">
    @foreach ($packages as $p)
        @php($pop = $p['key'] === 'we_build')
        @php($self = $p['key'] === 'diy')
        <div id="{{ $p['key'] }}" @class(['cd', 'pkg', 'pop' => $pop])>
            {{-- Old rafflelabs.co.uk pricing anchors land on the nearest package today. --}}
            @if ($legacy = ['we_build' => 'starter', 'bespoke_design' => 'bespoke'][$p['key']] ?? null)<span id="{{ $legacy }}" class="anchor" aria-hidden="true"></span>@endif
            @if ($pop)<span class="pill badge">Most popular</span>@endif
            <div>
                <{{ $headingLevel }} class="d">{{ $p['name'] }}</{{ $headingLevel }}>
                @if ($p['description'])<p class="mu" style="margin-top:6px;font-size:14px">{{ $p['description'] }}</p>@endif
            </div>
            <div>
                <span class="price d">{{ $p['setup_price_pence'] === 0 ? 'Free' : $p['setup_price'] }}@if ($p['was_price'])<s>{{ $p['was_price'] }}</s>@endif</span>
                <p class="mu" style="margin-top:8px;font-size:14px">{{ $p['setup_price_pence'] === null ? 'Quoted from your brief, ' : ($p['setup_price_pence'] === 0 ? 'setup, ' : 'one-off setup, ') }}{{ $then }}</p>
            </div>
            <ul>@foreach ($p['includes'] as $item)<li class="check">{{ $item }}</li>@endforeach</ul>
            @if ($self)
                <a href="https://{{ config('platform.app_host') }}/get-started" class="btn" style="margin-top:auto">Start your site</a>
            @else
                <a href="{{ $p['setup_price_pence'] !== null ? '/book-a-demo/' : '/lets-talk/' }}" @class(['btn', 'btn-lime' => $pop]) style="margin-top:auto">{{ $p['setup_price_pence'] !== null ? 'Book a live demo' : 'Let’s talk' }}</a>
            @endif
        </div>
    @endforeach
</div>
