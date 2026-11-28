@props(['packages', 'headingLevel' => 'h3'])
<div class="g3" style="align-items:start">
    @foreach ($packages as $p)
        @php($pop = $p['key'] === 'growth')
        <div id="{{ $p['key'] }}" @class(['cd', 'pkg', 'pop' => $pop])>
            @if ($pop)<span class="pill badge">Most popular</span>@endif
            <div>
                <{{ $headingLevel }} class="d">{{ $p['name'] }}</{{ $headingLevel }}>
                @if ($p['description'])<p class="mu" style="margin-top:6px;font-size:14px">{{ $p['description'] }}</p>@endif
            </div>
            <div>
                <span class="price d">{{ $p['setup_price'] }}@if ($p['was_price'])<s>{{ $p['was_price'] }}</s>@endif</span>
                <p class="mu" style="margin-top:8px;font-size:14px">{{ $p['setup_price_pence'] !== null ? 'setup, then ' : 'Priced to your requirements, then ' }}{{ $p['hosting_monthly'] }}/month · {{ $p['per_order_fee'] === '£0' ? '0p' : $p['per_order_fee'] }} per order</p>
            </div>
            <ul>@foreach ($p['includes'] as $item)<li class="check">{{ $item }}</li>@endforeach</ul>
            <a href="{{ $p['setup_price_pence'] !== null ? '/book-a-demo/' : '/lets-talk/' }}" @class(['btn', 'btn-lime' => $pop]) style="margin-top:auto">{{ $p['setup_price_pence'] !== null ? 'Book a live demo' : 'Let’s talk' }}</a>
        </div>
    @endforeach
</div>
