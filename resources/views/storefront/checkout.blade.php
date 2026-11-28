@php($M = \App\Pricing\Money::class)
@php($useCredit = min($credit, $subtotal))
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
                        <span class="thumb">@if ($line['competition']->image_path)<img src="{{ \App\Competitions\CompetitionPresenter::imageUrl($line['competition']->image_path) }}" alt="">@endif</span>
                        <div class="stack" style="--gap:4px;min-width:0"><b>{{ $line['competition']->title }}</b><span class="mu" style="font-size:13px">{{ $line['quantity'] }} × {{ $M::format($line['competition']->ticket_price_pence) }}</span></div>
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
                    @if ($credit > 0)
                        <div><label class="check" style="font-size:14px"><input type="hidden" name="use_credit" value="0"><input type="checkbox" name="use_credit" value="1" checked> Use site credit ({{ $M::format($credit) }})</label><span>−{{ $M::format($useCredit) }}</span></div>
                    @endif
                    <div class="grand"><span>To pay</span><span>{{ $M::format($subtotal - $useCredit) }}</span></div>
                </div>
                <button class="btn btn-lg btn-block">{{ $subtotal - $useCredit > 0 ? 'Pay securely' : 'Confirm entry' }}</button>
                <p class="mu" style="font-size:12px;text-align:center"><x-sf.icon name="lock" :size="12" /> {{ $testMode ? 'Test mode: no money is taken.' : 'You’ll pay on our payment provider’s secure page.' }}</p>
            </div>
        </form>
    </div>
</x-sf.layout>
