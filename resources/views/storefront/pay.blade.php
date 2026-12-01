@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Pay securely">
    <div class="w form-narrow" style="padding-top:40px;padding-bottom:56px">
        <div class="card panel stack pay" style="--gap:16px"
            data-pay="{{ $provider }}" data-return="{{ $returnUrl }}"
            @if ($cashflows) data-token="{{ $cashflows['token'] }}" data-integration="{{ $cashflows['integration'] ? '1' : '0' }}" @endif
            @if ($dna) data-script="{{ $dna['script'] }}" data-test="{{ $dna['test'] ? '1' : '0' }}" @endif>
            <div class="row between" style="align-items:baseline">
                <h1 class="hf" style="font-size:24px">Pay securely</h1>
                <b style="font-size:20px">{{ $M::format($order->total_pence) }}</b>
            </div>
            <p class="mu" style="font-size:14px">Order {{ $order->reference }}:
                {{ $order->lines->map(fn ($l) => $l->quantity.' × '.$l->competition->title)->join(', ') }}</p>

            @if ($debitOnly)
                <p class="notice" style="font-size:14px">This order includes instant wins, so please pay with a <b>debit card</b>. Credit cards can’t be used for instant wins, and a credit card payment won’t be taken.</p>
            @endif

            <p class="notice bad" role="alert" data-pay-error hidden></p>
            <p class="mu" data-pay-loading>Loading the secure payment form…</p>

            @if ($provider === 'cashflows')
                <div class="pay-fields stack" style="--gap:12px">
                    <label class="field"><span>Card number</span><input id="card-number" class="input" autocomplete="off"></label>
                    <label class="field"><span>Name on card</span><input id="card-name" class="input" autocomplete="off"></label>
                    <div class="row" style="gap:12px">
                        <label class="field" style="flex:1"><span>Expiry</span><input id="card-expiration" class="input" autocomplete="off"></label>
                        <label class="field" style="flex:1"><span>Security code</span><input id="card-cvc" class="input" autocomplete="off"></label>
                    </div>
                    <button id="pay-with-card" type="button" class="btn btn-lg btn-block" disabled>Pay {{ $M::format($order->total_pence) }}</button>
                </div>
            @else
                <script type="application/json" id="dna-payment">@json($dna['payment'])</script>
                <button type="button" class="btn btn-lg btn-block" data-dna-open disabled>Pay {{ $M::format($order->total_pence) }}</button>
            @endif

            <p class="mu" style="font-size:12px;text-align:center"><x-sf.icon name="lock" :size="12" /> Your card details go straight to our payment provider{{ $provider === 'dna' ? ', DNA Payments' : ', Cashflows' }}. We never see or store them.</p>
            <a href="{{ url('/basket') }}" class="link" style="text-align:center;font-size:14px">Back to basket</a>
        </div>
    </div>
</x-sf.layout>
