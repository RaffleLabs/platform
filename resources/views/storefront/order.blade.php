@php($M = \App\Pricing\Money::class)
@if ($lines->contains(fn ($i) => $i['game'] !== null))
    @push('head')
        @vite(['resources/js/storefront-games.tsx'])
    @endpush
@endif
<x-sf.layout title="Order {{ $order->reference }}">
    <div class="w">
        <div class="page-head stack" style="--gap:8px">
            @if ($order->status === 'fulfilled')
                @php($trackPurchase = ['id' => $order->reference, 'value' => ($order->subtotal_pence - $order->discount_pence) / 100, 'items' => $lines->map(fn ($i) => ['id' => (string) $i['line']->competition_id, 'name' => $i['line']->competition->title, 'quantity' => $i['line']->quantity, 'price' => $i['line']->unit_price_pence / 100])->values()->all()])
                <div class="done-head" data-track-purchase='@json($trackPurchase)'>
                    <span class="done-check" aria-hidden="true"><x-sf.icon name="check" :size="30" /></span>
                    <h1 class="hf page-title">You’re in!</h1>
                    <span class="tag tag-tint mono" style="white-space:nowrap">Order {{ $order->reference }}</span>
                    <p class="mu">{{ $lines->sum(fn ($i) => $i['line']->quantity) }} tickets. A copy is on its way to {{ $customer->email }}.</p>
                </div>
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
                            @if ($item['game'])
                                {{-- An instant-win game from packages/iw-games, played with this line's tickets (resources/js/storefront-games.tsx). --}}
                                <div class="stack" style="--gap:10px">
                                    <div class="stack" style="--gap:2px"><span class="lab">Instant win game</span><b class="hf" style="font-size:18px">Play your {{ $item['unrevealed'] === 1 ? 'ticket' : $item['unrevealed'].' tickets' }}</b></div>
                                    <div class="iw-mount" data-iw-game='@json($item['game'])'><p class="mu iw-loading" role="status">Loading your game…</p></div>
                                    <p class="mu" style="font-size:12px">Results were fixed when you paid. The game just shows them.</p>
                                </div>
                            @elseif ($item['hasInstant'] && $item['unrevealed'] > 0)
                                <div class="stack" style="--gap:14px" data-reveal="{{ url('/orders/'.$order->reference.'/reveal') }}">
                                    <div class="stack" style="--gap:2px"><span class="lab">Instant win reveal</span><b class="hf" style="font-size:18px">Reveal your tickets</b></div>
                                    <div class="reveal-grid">
                                        @foreach ($item['entries'] as $e)
                                            @if (! $e['revealed'])
                                                <div class="scratch" data-ticket="{{ $e['ticket'] }}"><div class="result"></div><div class="cover"><span class="mono">#{{ $e['ticket'] }}</span><b class="hf">?</b></div></div>
                                            @endif
                                        @endforeach
                                    </div>
                                    <div class="row between wrap">
                                        <p data-reveal-summary role="status">{{ $item['unrevealed'] }} {{ $item['unrevealed'] === 1 ? 'ticket' : 'tickets' }} to reveal</p>
                                        <div class="row" style="--gap:8px">
                                            @if ($item['unrevealed'] > 5)<button type="button" class="ghost" data-reveal-next="5">Reveal next 5</button>@endif
                                            <button type="button" class="btn" data-reveal-all>Reveal all</button>
                                        </div>
                                    </div>
                                    <p class="mu" style="font-size:12px">Results were fixed when you paid. The reveal just shows them.</p>
                                </div>
                            @endif
                            <div class="tickets" role="group" aria-label="Your ticket numbers">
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
                    <div class="grand"><span>{{ $order->isPending() ? 'Total' : 'Paid' }}</span><span>{{ $M::format($order->total_pence) }}</span></div>
                </div>
                <x-sf.upsells :listings="$upsells" place="order" :headline="\App\Storefront\Upsells::settings(app(\App\Tenancy\CurrentOperator::class)->get())['headline']" />
                <a href="{{ url('/account') }}" class="ghost btn-block">My tickets</a>
                <a href="{{ url('/competitions') }}" class="btn btn-block">More competitions</a>
            </aside>
        </div>
    </div>
</x-sf.layout>
