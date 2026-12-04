@props(['packages', 'plan' => null, 'headingLevel' => 'h3', 'rail' => false])
{{-- Build packages (Starter, Growth, Bespoke) show their own hosting; pay-monthly setup options show the plan. --}}
@php($plan ??= app(\App\Marketing\MarketingContent::class)->plan())
@php($then = $plan ? 'then '.$plan['monthly_price'].'/month + '.$plan['per_order_fee'].' per order' : '')
<div @class([count($packages) === 3 ? 'g3 pkgs' : 'g4 pkgs', 'rail pkg-rail' => $rail])>
    @foreach ($packages as $p)
        @php($build = ($p['kind'] ?? 'platform') === 'build')
        @php($pop = in_array($p['key'], ['we_build', 'growth'], true))
        @php($after = $build ? 'then '.$p['hosting_monthly'].' a month, '.$p['per_order_fee'].' per order' : $then)
        @php($self = $p['key'] === 'diy')
        <div id="{{ $p['key'] }}" @class(['cd', 'pkg', 'pop' => $pop])>
            {{-- Old rafflelabs.co.uk pricing anchors land on the nearest package today. --}}
            @if ($pop)<span class="pill badge">Most popular</span>@endif
            <div>
                <{{ $headingLevel }} class="d">{{ $p['name'] }}</{{ $headingLevel }}>
                @if ($p['description'])<p class="mu" style="margin-top:6px;font-size:14px">{{ $p['description'] }}</p>@endif
            </div>
            <div>
                <span class="price d">{{ $p['setup_price_pence'] === 0 ? 'Free' : $p['setup_price'] }}@if ($p['was_price'])<s>{{ $p['was_price'] }}</s>@endif</span>
                <p class="mu" style="margin-top:8px;font-size:14px">{{ $p['setup_price_pence'] === null ? ($build ? 'Priced to your requirements, ' : 'Quoted from your brief, ') : ($p['setup_price_pence'] === 0 ? 'setup, ' : 'to set up, ') }}{{ $after }}</p>
            </div>
            <ul>@foreach ($p['includes'] as $item)<li class="check">{{ $item }}</li>@endforeach</ul>
            @if ($self)
                <a href="https://{{ config('platform.app_host') }}/get-started" class="btn" style="margin-top:auto">Start your site</a>
            @else
                <a href="{{ $p['setup_price_pence'] !== null ? '/book-a-demo/' : '/contact/' }}" @class(['btn', 'btn-lime' => $pop]) style="margin-top:auto">{{ $p['setup_price_pence'] !== null ? 'Book a live demo' : 'Contact us' }}</a>
            @endif
        </div>
    @endforeach
</div>
