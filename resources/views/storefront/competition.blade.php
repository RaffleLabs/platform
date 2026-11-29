@php($M = \App\Pricing\Money::class)
<x-sf.layout :title="$c->title" :description="$c->subtitle ?? \Illuminate\Support\Str::limit(strip_tags((string) $c->description), 150)" active="competitions">
    <x-slot:head>
        @if ($listing->image())<meta property="og:image" content="{{ $listing->image() }}">@endif
    </x-slot:head>
    <div class="w">
        <nav class="mu" style="font-size:13px;margin-top:22px" aria-label="Breadcrumb"><a href="{{ url('/competitions') }}">Competitions</a> / {{ $c->category?->name ?? $c->title }}</nav>
        <div class="comp-layout">
            <div class="gallery comp-gallery" data-in>
                @if ($listing->image())
                    <img src="{{ $listing->image() }}" alt="{{ $c->title }}">
                @else
                    <x-sf.art :listing="$listing" size="lg" />
                @endif
                <div class="gallery-tags">
                    @if ($listing->instantWinCount())<span class="tag tag-brand"><x-sf.icon name="bolt" :size="12" />{{ number_format($listing->instantWinCount()) }} instant wins</span>@endif
                    @if ($c->draw_mode === 'live')<span class="tag tag-dark"><span class="dot live"></span>Drawn live</span>@endif
                    @if ($listing->isOnSale())<span class="tag tag-dark">{{ number_format($listing->remaining()) }} left</span>@endif
                </div>
            </div>
            <div class="stack comp-details" style="--gap:22px">

                @if ($endPrizes->isNotEmpty())
                    <section class="card panel" data-in>
                        <h2 class="hf" style="font-size:20px;margin-bottom:8px">{{ $endPrizes->sum('quantity') > 1 ? 'Prizes in the draw' : 'The prize' }}</h2>
                        <ul class="prize-list">
                            @foreach ($endPrizes as $p)
                                <li><span>@if ($p->quantity > 1)<b>{{ $p->quantity }} ×</b> @endif{{ $p->name }}</span><span class="mu">{{ $p->value_pence ? $M::format($p->value_pence) : '' }}</span></li>
                            @endforeach
                            @if ($c->cash_alternative_pence)
                                <li><span>Cash alternative</span><span class="mu">{{ $M::format($c->cash_alternative_pence) }}</span></li>
                            @endif
                        </ul>
                    </section>
                @endif

                @if ($instantPrizes->isNotEmpty())
                    <section class="card panel" data-in>
                        <div class="row between wrap" style="margin-bottom:8px"><h2 class="hf" style="font-size:20px">Instant wins</h2><span class="tag tag-tint"><x-sf.icon name="bolt" :size="12" />{{ number_format($instantPrizes->sum('quantity')) }} to win</span></div>
                        <p class="mu" style="font-size:13px;margin-bottom:6px">Hidden among the ticket numbers before sales opened. Reveal yours straight after buying.</p>
                        <table class="table">
                            <thead><tr><th>Prize</th><th>Value</th><th style="text-align:right">Left</th></tr></thead>
                            <tbody>
                            @foreach ($instantPrizes as $p)
                                @php($left = max(0, $p->quantity - (int) ($wonByPrize[$p->name] ?? 0)))
                                <tr><td>{{ $p->name }}</td><td class="mu">{{ $p->value_pence ? $M::format($p->value_pence) : '' }}</td><td style="text-align:right;font-weight:700">{{ number_format($left) }} / {{ number_format($p->quantity) }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </section>
                @endif

                @if ($c->description)
                    <section class="card panel" data-in>
                        <h2 class="hf" style="font-size:20px;margin-bottom:10px">About this competition</h2>
                        <div class="prose">{!! nl2br(e($c->description)) !!}</div>
                    </section>
                @endif

                <section class="card panel stack" style="--gap:10px" data-in>
                    <h2 class="hf" style="font-size:20px">How the winner is picked</h2>
                    <p class="prose">This draw was locked in before any ticket was sold: its commitment <span class="mono" style="word-break:break-all">{{ \Illuminate\Support\Str::limit($c->verity?->commitment, 24) }}</span> is public. When entries close, the winner comes from the next round of <a class="link" href="https://drand.love" rel="noopener" target="_blank">drand</a>, a public random number nobody can know in advance. After the draw anyone can re-run it.</p>
                    <div class="row wrap">
                        <a class="ghost" href="{{ url('/verify/'.$c->verity_ref) }}"><x-sf.icon name="shield" :size="15" />Verification page</a>
                        <a class="ghost" href="{{ url('/postal-entry') }}"><x-sf.icon name="mail" :size="15" />Free postal entry</a>
                    </div>
                    <p class="mu mono">Ref {{ $c->verity_ref }} · {{ number_format($c->max_tickets) }} tickets @if ($c->max_per_person)· max {{ number_format($c->max_per_person) }} per person @endif</p>
                </section>
            </div>

            <aside class="buy-box">
                <div class="card panel glow stack buy-card" style="--gap:18px" data-in>
                    <div class="stack" style="--gap:10px">
                        @if ($c->draw_mode === 'live')<span class="tag tag-tint" style="align-self:flex-start"><span class="dot live"></span>Drawn live</span>@endif
                        <h1 class="hf" style="font-size:clamp(24px,3vw,32px)">{{ $c->title }}</h1>
                        @if ($c->subtitle)<p class="mu">{{ $c->subtitle }}</p>@endif
                    </div>

                    @if (in_array($listing->status(), ['live', 'sold_out', 'scheduled'], true))
                        <div class="countdown" data-countdown="{{ $listing->closesIso() }}" aria-label="Time left to enter">
                            @foreach (['d' => 'Days', 'h' => 'Hours', 'm' => 'Mins', 's' => 'Secs'] as $u => $label)
                                <div><b class="hf" data-unit="{{ $u }}">00</b><span>{{ $label }}</span></div>
                            @endforeach
                        </div>
                        <p class="mu" style="font-size:13px;margin-top:-8px">Closes {{ \App\Support\LocalTime::human($c->closes_at) }}</p>
                    @endif

                    <div class="price-ticket">
                        <div class="row between">
                            <span>@if ($listing->wasPrice())<s class="mu" style="font-size:13px;margin-right:6px">{{ $listing->wasPrice() }}</s>@endif<b class="hf bc" style="font-size:30px">{{ $listing->price() }}</b><span class="mu" style="font-size:12px"> / entry</span></span>
                            <span class="mu" style="font-size:13px">{{ $listing->soldPercent() }}% sold</span>
                        </div>
                        <div class="perf"></div>
                        <div class="stack" style="--gap:6px">
                            <div class="row between"><span class="mu" style="font-size:13px">{{ number_format($listing->sold()) }} sold</span><span style="font-size:13px;font-weight:700">{{ number_format($listing->remaining()) }} left</span></div>
                            <div class="bar"><i data-fill style="width:{{ max($listing->soldPercent(), 1) }}%"></i></div>
                        </div>
                    </div>

                    @if ($listing->isOnSale())
                        <form method="POST" action="{{ url('/basket') }}" class="stack" style="--gap:16px">
                            @csrf
                            <input type="hidden" name="competition" value="{{ $c->id }}">
                            <div class="stack" style="--gap:10px" data-qty data-price="{{ $listing->unitPence() }}" data-bundles='@json($listing->bundles())'>
                                <label for="quantity" style="font-weight:700;font-size:13px">How many tickets?</label>
                                <div class="qty">
                                    <button type="button" data-step="-1" aria-label="One fewer">−</button>
                                    <input id="quantity" name="quantity" type="number" min="1" max="{{ $listing->maxPerOrder() }}" value="{{ min(old('quantity', 5), $listing->maxPerOrder()) }}" inputmode="numeric">
                                    <button type="button" data-step="1" aria-label="One more">+</button>
                                </div>
                                <div class="quick">
                                    @foreach ($listing->quickPickPrices() as $n => $p)<button type="button" data-quick="{{ $n }}"><b>{{ number_format($n) }}</b><span>{{ \App\Pricing\Money::format($p) }}{{ $p < $n * $listing->unitPence() ? ' · save' : '' }}</span></button>@endforeach
                                </div>
                                @if ($listing->wasPrice() || $listing->bundles())
                                    <div class="row wrap" style="--gap:6px">
                                        @if ($listing->wasPrice())<span class="tag tag-brand">Sale: {{ $listing->price() }} each, was {{ $listing->wasPrice() }}@if ($c->sale_ends_at) · ends {{ \App\Support\LocalTime::human($c->sale_ends_at) }}@endif</span>@endif
                                        @foreach ($listing->bundles() as $b)<span class="tag tag-tint">{{ $b['quantity'] }} for {{ \App\Pricing\Money::format($b['price_pence']) }}</span>@endforeach
                                    </div>
                                @endif
                                <div class="row between"><span class="mu">Total</span><span class="hf bc" style="font-size:26px" data-total>{{ $listing->price() }}</span></div>
                                @error('quantity')<p class="error">{{ $message }}</p>@enderror
                            </div>

                            @if ($taken !== null)
                                <div class="stack" style="--gap:8px" data-number-picker>
                                    <div class="row between"><b style="font-size:13px">Pick your numbers</b><button type="button" class="link" style="background:none;border:0;font-size:13px" data-lucky>Lucky dip</button></div>
                                    <p class="mu" style="font-size:12px" data-picked-status></p>
                                    <div class="number-grid" role="group" aria-label="Ticket numbers">
                                        @php($takenSet = array_flip($taken))
                                        @for ($n = 1; $n <= $c->max_tickets; $n++)
                                            <button type="button" data-n="{{ $n }}" aria-pressed="false" @disabled(isset($takenSet[$n]))>{{ $n }}</button>
                                        @endfor
                                    </div>
                                    <div data-picked></div>
                                    @error('numbers')<p class="error">{{ $message }}</p>@enderror
                                </div>
                            @endif

                            <div class="stack" style="--gap:8px">
                                <button type="submit" name="buy_now" value="1" class="btn btn-lg btn-block btn-shine">Enter now<x-sf.icon name="arrow" :size="16" /></button>
                                <button type="submit" class="ghost btn-block" style="min-height:46px">Add to basket</button>
                            </div>
                            <p class="mu" style="font-size:12px;text-align:center">18+ UK residents only. <a class="link" href="{{ url('/postal-entry') }}">Free entry route</a>.</p>
                        </form>
                    @elseif ($listing->status() === 'scheduled')
                        <div class="notice">Tickets go on sale {{ \App\Support\LocalTime::human($c->verity?->opens_at) }}.</div>
                    @elseif ($listing->status() === 'sold_out')
                        <div class="notice">Sold out! The draw is at {{ \App\Support\LocalTime::human($c->closes_at) }}.</div>
                    @elseif ($listing->status() === 'drawn')
                        <div class="stack" style="--gap:10px">
                            <span class="lab">Drawn</span>
                            @forelse ($winners as $w)
                                <div class="row between card panel" style="padding:12px 14px"><span><b>Ticket #{{ $w->ticket_number }}</b> <span class="mu">{{ $w->display_name }}</span></span><span class="mu">{{ $w->prize_name }}</span></div>
                            @empty
                                <p class="mu">No winners were drawn.</p>
                            @endforelse
                            <a href="{{ url('/verify/'.$c->verity_ref) }}" class="btn btn-block"><x-sf.icon name="shield" :size="16" />Check the draw</a>
                        </div>
                    @else
                        <div class="notice">Entries are closed. The winner is drawn in a moment.</div>
                    @endif

                    @if ($c->draw_mode === 'live' && in_array($listing->status(), ['live', 'sold_out', 'closed'], true))
                        <a href="{{ url('/draws/'.$c->verity_ref.'/live') }}" class="ghost btn-block"><x-sf.icon name="radio" :size="15" />Watch the live draw</a>
                    @endif
                </div>
            </aside>
        </div>
    </div>
</x-sf.layout>
