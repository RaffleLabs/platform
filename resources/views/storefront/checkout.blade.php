@php($M = \App\Pricing\Money::class)
@php($due = $subtotal - $discount)
@php($useCredit = min($credit, $due))
<x-sf.layout title="Checkout">
    <div class="w">
        <div class="page-head"><h1 class="hf page-title">Checkout</h1></div>
        <form method="POST" action="{{ url('/checkout') }}" class="layout-side">
            @csrf
            <div class="stack" style="--gap:12px">
                @if ($errors->any())
                    <div class="notice bad stack" role="alert" style="--gap:4px">@foreach ($errors->all() as $e)<span>{{ $e }}</span>@endforeach</div>
                @endif
                @foreach ($lines as $line)
                    <div class="card line">
                        <span class="thumb">@if ($line['competition']->image_path)<img src="{{ \App\Competitions\CompetitionPresenter::imageUrl($line['competition']->image_path) }}" alt="">@else<x-sf.art :listing="new \App\Storefront\Listing($line['competition'])" size="sm" />@endif</span>
                        <div class="stack" style="--gap:4px;min-width:0"><b>{{ $line['competition']->title }}</b><span class="mu" style="font-size:13px">{{ $line['quantity'] }} {{ $line['quantity'] === 1 ? 'ticket' : 'tickets' }}@if ($line['total_pence'] < $line['full_price_pence']) · <s>{{ $M::format($line['full_price_pence']) }}</s>@endif</span></div>
                        <b>{{ $M::format($line['total_pence']) }}</b>
                    </div>
                @endforeach
                <label class="check card panel">
                    <input type="checkbox" name="terms" value="1" required>
                    <span>I’m 18 or over and live in the UK, and I accept the <a class="link" href="{{ url('/terms') }}" target="_blank">terms</a>. I know there’s a <a class="link" href="{{ url('/postal-entry') }}" target="_blank">free way to enter</a>.</span>
                </label>
            </div>
            <div class="card panel stack" style="--gap:14px">
                <div class="totals">
                    <div><span class="mu">Tickets</span><span>{{ $M::format($subtotal) }}</span></div>
                    @if ($discount > 0)<div><span class="mu">Code {{ $code->code }}</span><span>−{{ $M::format($discount) }}</span></div>@endif
                    @if ($credit > 0 && $due > 0)
                        <div><label class="check" style="font-size:14px"><input type="hidden" name="use_credit" value="0"><input type="checkbox" name="use_credit" value="1" checked> Use site credit ({{ $M::format($credit) }})</label><span>−{{ $M::format($useCredit) }}</span></div>
                    @endif
                    <div class="grand"><span>To pay</span><span>{{ $M::format($due - $useCredit) }}</span></div>
                </div>
                <button class="btn btn-lg btn-block">{{ $due - $useCredit > 0 ? 'Pay securely' : 'Confirm entry' }}</button>
                @if ($debitOnly && $due - $useCredit > 0)
                    <p class="notice" style="font-size:13px">Your basket has a competition with instant wins, so please pay with a <b>debit card</b>. Credit cards can’t be used for instant wins.</p>
                @endif
                <p class="mu" style="font-size:12px;text-align:center"><x-sf.icon name="lock" :size="12" /> {{ $testMode ? 'Test mode: no money is taken.' : 'Card details go straight to our payment provider, never to us.' }}</p>
            </div>
        </form>
        <div style="max-width:760px;margin-top:20px">
            <x-sf.upsells :listings="$upsells" place="checkout" :headline="\App\Storefront\Upsells::settings(app(\App\Tenancy\CurrentOperator::class)->get())['headline']" />
        </div>
    </div>
</x-sf.layout>
