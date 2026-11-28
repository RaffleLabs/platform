@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Your basket">
    <div class="w">
        <div class="page-head"><h1 class="hf page-title">Your basket</h1></div>
        @if ($errors->any())
            <div class="notice bad stack" role="alert" style="--gap:4px;margin-bottom:18px">@foreach ($errors->all() as $e)<span>{{ $e }}</span>@endforeach</div>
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
                            <a href="{{ url('/competitions/'.$c->slug) }}" class="thumb">@if ($c->image_path)<img src="{{ \App\Competitions\CompetitionPresenter::imageUrl($c->image_path) }}" alt="">@endif</a>
                            <div class="stack" style="--gap:6px;min-width:0">
                                <a href="{{ url('/competitions/'.$c->slug) }}" class="hf" style="font-size:15px">{{ $c->title }}</a>
                                <span class="mu" style="font-size:13px">{{ $M::format($c->ticket_price_pence) }} each @if ($line['numbers']) · numbers {{ implode(', ', $line['numbers']) }} @endif</span>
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
                </div>
                <div class="card panel stack" style="--gap:14px">
                    <div class="totals"><div class="grand"><span>Total</span><span>{{ $M::format($subtotal) }}</span></div></div>
                    <a href="{{ url('/checkout') }}" class="btn btn-lg btn-block">Checkout</a>
                    <a href="{{ url('/competitions') }}" class="ghost btn-block">Keep browsing</a>
                </div>
            </div>
        @endif
    </div>
</x-sf.layout>
