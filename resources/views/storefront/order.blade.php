@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Order {{ $order->reference }}">
    <div class="w">
        <div class="page-head stack" style="--gap:8px">
            @if ($order->status === 'fulfilled')
                <span class="lab">Order {{ $order->reference }}</span>
                <h1 class="hf page-title">You’re in!</h1>
                <p class="mu">We’ve emailed your tickets to {{ $customer->email }}.</p>
            @elseif ($order->isPending())
                <span class="lab">Order {{ $order->reference }}</span>
                <h1 class="hf page-title">Confirming your payment…</h1>
                <p class="mu">This usually takes a few seconds. <a class="link" href="{{ url('/checkout/return/'.$order->reference) }}">Refresh</a></p>
            @else
                <span class="lab">Order {{ $order->reference }}</span>
                <h1 class="hf page-title">This order wasn’t completed</h1>
                <p class="mu">{{ $order->failure_reason ?? 'The payment didn’t go through, so no tickets were bought.' }}</p>
            @endif
        </div>

        <div class="layout-side">
            <div class="stack" style="--gap:16px">
                @foreach ($lines as $item)
                    @php($line = $item['line'])
                    <section class="card panel stack" style="--gap:14px">
                        <div class="row between wrap">
                            <a href="{{ url('/competitions/'.$line->competition->slug) }}" class="hf" style="font-size:18px">{{ $line->competition->title }}</a>
                            <span class="mu">{{ $line->quantity }} {{ $line->quantity === 1 ? 'ticket' : 'tickets' }}</span>
                        </div>
                        @if ($line->status === 'refused')
                            <div class="notice bad">We couldn’t enter these tickets ({{ $line->refused_reason }}), so {{ $M::format($line->total_pence) }} has gone back to you as site credit.</div>
                        @elseif ($item['entries']->isNotEmpty())
                            @if ($item['hasInstant'] && $item['unrevealed'] > 0)
                                <div class="stack" style="--gap:14px" data-reveal="{{ url('/orders/'.$order->reference.'/reveal') }}">
                                    <div class="row between wrap"><b>Reveal your instant wins</b><button type="button" class="btn" data-reveal-all>Reveal all</button></div>
                                    <div class="reveal-grid">
                                        @foreach ($item['entries'] as $e)
                                            @if (! $e['revealed'])
                                                <div class="scratch" data-ticket="{{ $e['ticket'] }}"><div class="result"></div><div class="cover"><span class="hf">#{{ $e['ticket'] }}</span></div></div>
                                            @endif
                                        @endforeach
                                    </div>
                                    <p class="mu" data-reveal-summary role="status"></p>
                                </div>
                            @endif
                            <div class="tickets" aria-label="Your ticket numbers">
                                @foreach ($item['entries'] as $e)
                                    <span @class(['ticket', 'won' => $e['won'] === true, 'lost' => $e['won'] === false])>#{{ $e['ticket'] }}@if ($e['won']) · {{ $e['prize']['name'] }}@endif</span>
                                @endforeach
                            </div>
                            <p class="mu" style="font-size:12px">Your entry code is <span class="mono">{{ $line->owner_tag }}</span>: look for it in the public entry list on the <a class="link" href="{{ url('/verify/'.$line->competition->verity_ref) }}">verification page</a> after the draw.</p>
                        @endif
                    </section>
                @endforeach
            </div>
            <aside class="card panel stack" style="--gap:10px">
                <div class="totals">
                    <div><span class="mu">Tickets</span><span>{{ $M::format($order->subtotal_pence) }}</span></div>
                    @if ($order->discount_pence)<div><span class="mu">Discount</span><span>−{{ $M::format($order->discount_pence) }}</span></div>@endif
                    @if ($order->credit_applied_pence)<div><span class="mu">Site credit</span><span>−{{ $M::format($order->credit_applied_pence) }}</span></div>@endif
                    <div class="grand"><span>Paid</span><span>{{ $M::format($order->total_pence) }}</span></div>
                </div>
                <a href="{{ url('/account') }}" class="ghost btn-block">My tickets</a>
                <a href="{{ url('/competitions') }}" class="btn btn-block">More competitions</a>
            </aside>
        </div>
    </div>
</x-sf.layout>
