@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Your basket">
    <div class="w">
        <div class="page-head"><h1 class="hf page-title">Your basket</h1></div>
        @if ($errors->hasAny(['basket']))
            <div class="notice bad" role="alert" style="margin-bottom:18px">{{ $errors->first('basket') }}</div>
        @endif
        @if ($lines->isEmpty())
            <div class="card panel" style="text-align:center;padding:48px">
                <p class="mu">Your basket is empty.</p>
                <a href="{{ url('/competitions') }}" class="btn" style="margin-top:16px">Browse competitions</a>
            </div>
        @else
            <div class="layout-side">
                <div class="stack" style="--gap:12px">
                    @foreach ($lines as $line)
                        @php($c = $line['competition'])
                        <div class="card line">
                            <a href="{{ url('/competitions/'.$c->slug) }}" class="thumb">@if ($c->image_path)<img src="{{ \App\Competitions\CompetitionPresenter::imageUrl($c->image_path) }}" alt="">@else<x-sf.art :listing="new \App\Storefront\Listing($c)" size="sm" />@endif</a>
                            <div class="stack" style="--gap:6px;min-width:0">
                                <a href="{{ url('/competitions/'.$c->slug) }}" class="hf" style="font-size:15px">{{ $c->title }}</a>
                                <span class="mu" style="font-size:13px">{{ $M::format($line['unit_price_pence']) }} each @if ($line['numbers']) · numbers {{ implode(', ', $line['numbers']) }} @endif</span>
                                <div class="row" style="--gap:8px">
                                    <form method="POST" action="{{ url('/basket/'.$c->id) }}" class="row" style="--gap:6px">
                                        @csrf
                                        <label class="sr-only" for="q{{ $c->id }}">Tickets</label>
                                        <input id="q{{ $c->id }}" class="input" style="width:84px;min-height:38px" type="number" name="quantity" min="1" value="{{ $line['quantity'] }}" @if ($line['numbers']) readonly @endif>
                                        @unless ($line['numbers'])<button class="ghost" style="min-height:38px">Update</button>@endunless
                                    </form>
                                    <form method="POST" action="{{ url('/basket/'.$c->id) }}">@csrf @method('DELETE')<button class="ghost" style="min-height:38px">Remove</button></form>
                                </div>
                                @error('line.'.$c->id)<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <b class="hf">{{ $M::format($line['total_pence']) }}</b>
                        </div>
                    @endforeach
                    <x-sf.upsells :listings="$upsells" place="basket" :headline="\App\Storefront\Upsells::settings(app(\App\Tenancy\CurrentOperator::class)->get())['headline']" />
                </div>
                <div class="card panel stack" style="--gap:14px">
                    <div class="totals">
                        @if ($saving > 0)<div><span class="mu">Multi-buy and sale savings</span><span class="bc">−{{ $M::format($saving) }}</span></div>@endif
                        <div><span class="mu">Tickets</span><span>{{ $M::format($subtotal) }}</span></div>
                        @if ($code && ! $discountError)<div><span class="mu">Code {{ $code->code }}</span><span class="bc">−{{ $M::format($discount) }}</span></div>@endif
                        <div class="grand"><span>Total</span><span>{{ $M::format($subtotal - $discount) }}</span></div>
                    </div>
                    @if ($code)
                        <form method="POST" action="{{ url('/basket/discount') }}" class="row between">
                            @csrf @method('DELETE')
                            <span class="mu" style="font-size:13px">@if ($discountError){{ $discountError }}@else{{ $code->label() }}@endif</span>
                            <button class="link" style="background:none;border:0;font-size:13px">Remove code</button>
                        </form>
                    @else
                        <form method="POST" action="{{ url('/basket/discount') }}" class="stack" style="--gap:6px">
                            @csrf
                            <label for="code" class="sr-only">Discount code</label>
                            <div class="row" style="--gap:6px"><input id="code" name="code" class="input" style="min-height:40px;text-transform:uppercase" placeholder="Discount code" value="{{ old('code') }}"><button class="ghost">Apply</button></div>
                        </form>
                    @endif
                    @error('discount')<p class="error">{{ $message }}</p>@enderror
                    <a href="{{ url('/checkout') }}" class="btn btn-lg btn-block">Checkout</a>
                    <a href="{{ url('/competitions') }}" class="ghost btn-block">Keep browsing</a>
                </div>
            </div>
        @endif
    </div>
</x-sf.layout>
