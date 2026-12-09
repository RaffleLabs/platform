@php
    $M = \App\Pricing\Money::class;
    $onSale = $listing->isOnSale();
    $instantLeft = $instantPrizes->sum(fn ($p) => max(0, $p->quantity - (int) ($wonByPrize[$p->name] ?? 0)));
    $popular = $listing->popularPick();
    $startQty = (int) min(old('quantity', $popular), $listing->maxPerOrder());
    $gallery = collect([$listing->image()])->merge(collect((array) $c->gallery)->map(fn ($p) => \App\Competitions\CompetitionPresenter::imageUrl($p)))->filter()->unique()->values();
@endphp
<x-sf.layout :title="$c->title" :description="$c->subtitle ?? \Illuminate\Support\Str::limit(strip_tags((string) $c->description), 150)" active="competitions">
    <x-slot:head>
        @if ($listing->image())<meta property="og:image" content="{{ $listing->image() }}">@endif
    </x-slot:head>

    <div class="w" data-track-view='@json(['id' => (string) $c->id, 'name' => $c->title, 'price' => $listing->unitPence() / 100])'>
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ url('/competitions') }}">Competitions</a><x-sf.icon name="chevron-right" :size="12" /><span>{{ \Illuminate\Support\Str::limit($c->title, 40) }}</span></nav>

        <div class="cp">
            <div class="cp-gallery" data-in>
                <div class="cp-main" data-gallery-main>
                    @if ($listing->image())
                        <img src="{{ $listing->image() }}" alt="{{ $c->title }}">
                    @else
                        <x-sf.art :listing="$listing" size="lg" />
                    @endif
                    <span class="cc-badges">
                        @if ($listing->wasPrice())<span class="cc-badge is-accent">Sale</span>@endif
                        @if ($c->is_featured)<span class="cc-badge is-dark"><x-sf.icon name="star" :size="11" />Popular</span>@endif
                    </span>
                </div>
                @if ($gallery->count() > 1)
                    <div class="cp-thumbs">
                        @foreach ($gallery as $i => $src)<button type="button" @class(['on' => $i === 0]) data-gallery-thumb="{{ $src }}" aria-label="Picture {{ $i + 1 }}"><img src="{{ $src }}" alt="" loading="lazy"></button>@endforeach
                    </div>
                @endif
            </div>

            <div class="cp-panel" id="enter" data-in>
                <div class="cp-head">
                    <div>
                        <h1 class="hf cp-title">{{ $c->title }}</h1>
                        @if ($c->subtitle)<p class="mu" style="margin-top:4px">{{ $c->subtitle }}</p>@endif
                        <p class="cp-draw"><x-sf.icon name="star" :size="12" />Draw {{ \Illuminate\Support\Str::lower($listing->drawLabel()) }}</p>
                    </div>
                    <div class="cp-price">
                        @if ($listing->wasPrice())<s>{{ $listing->wasPrice() }}</s>@endif
                        <b class="hf bc">{{ $listing->price() }}</b>
                        <span>per entry</span>
                    </div>
                </div>

                <div class="row wrap" style="--gap:6px">
                    <span class="cc-badge is-tint">@if ($c->draw_mode === 'live')<span class="dot live"></span>Live draw @else<x-sf.icon name="shield" :size="11" />Auto draw @endif</span>
                    @if ($c->is_mystery_box)<span class="cc-badge is-accent"><x-sf.icon name="gift" :size="11" />Mystery box: every ticket wins</span>@endif
                    @if ($instantPrizes->isNotEmpty())<span class="cc-badge is-tint"><x-sf.icon name="bolt" :size="11" />{{ number_format($instantLeft) }} instant prizes left</span>@endif
                    <button type="button" class="cc-badge is-ghost" data-share data-title="{{ $c->title }}"><x-sf.icon name="share" :size="11" />Share</button>
                </div>

                @if (in_array($listing->status(), ['live', 'sold_out', 'scheduled'], true))
                    <div class="cp-box">
                        <div class="row between cp-box-head"><span class="sh-eyebrow"><x-sf.icon name="star" :size="12" />{{ $listing->status() === 'scheduled' ? 'Opens soon' : 'Entries close in' }}</span><span class="mu">{{ \App\Support\LocalTime::human($c->closes_at) }}</span></div>
                        <div class="countdown" data-countdown="{{ $listing->closesIso() }}" role="timer" aria-label="Time left to enter">
                            @foreach (['d' => 'Days', 'h' => 'Hours', 'm' => 'Mins', 's' => 'Secs'] as $u => $label)
                                <div><b class="hf" data-unit="{{ $u }}">00</b><span>{{ $label }}</span></div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="cp-box cp-sold">
                    <div class="row between">
                        <b class="hf cp-pct">{{ $listing->soldPercent() }}%<small>sold</small></b>
                        <span class="cp-sold-n"><b>{{ number_format($listing->sold()) }}</b> of {{ number_format($c->max_tickets) }} sold<br><span class="mu">{{ number_format($listing->remaining()) }} left</span></span>
                    </div>
                    <div class="bar"><i data-fill style="width:{{ max($listing->soldPercent(), 1) }}%"></i></div>
                </div>

                @if ($onSale)
                    <div class="cp-tabs" role="tablist">
                        <button type="button" class="on" role="tab" aria-selected="true" data-tab="online">Online</button>
                        <button type="button" role="tab" aria-selected="false" data-tab="postal">Free postal entry</button>
                    </div>

                    <div data-tab-panel="postal" hidden class="cp-box">
                        <p>You can enter this competition for free by post. Every postal entry has the same chance of winning as an online one.</p>
                        <a class="link" href="{{ url('/postal-entry') }}" style="display:inline-block;margin-top:8px">How to enter by post →</a>
                    </div>

                    <form method="POST" action="{{ url('/basket') }}" class="stack" style="--gap:14px" data-tab-panel="online" data-track-add='@json(['id' => (string) $c->id, 'name' => $c->title, 'price' => $listing->unitPence() / 100])'>
                        @csrf
                        <input type="hidden" name="competition" value="{{ $c->id }}">
                        <div class="cp-box stack" style="--gap:14px" data-qty data-price="{{ $listing->unitPence() }}" data-bundles='@json($listing->bundles())'>
                            <span class="sh-eyebrow"><x-sf.icon name="ticket" :size="12" />How many tickets?</span>
                            <div class="tix">
                                @foreach ($listing->quickPickPrices() as $n => $p)
                                    <button type="button" data-quick="{{ $n }}" @class(['is-popular' => $n === $popular])>
                                        @if ($n === $popular)<em>Most popular</em>@endif
                                        <b class="hf">{{ number_format($n) }}</b>
                                        <span>{{ $M::format($p) }}</span>
                                    </button>
                                @endforeach
                            </div>
                            <div class="qty">
                                <button type="button" data-step="-1" aria-label="One fewer"><x-sf.icon name="minus" :size="16" /></button>
                                <input id="quantity" name="quantity" type="number" min="1" max="{{ $listing->maxPerOrder() }}" value="{{ $startQty }}" inputmode="numeric" aria-label="Number of tickets">
                                <button type="button" data-step="1" aria-label="One more"><x-sf.icon name="plus" :size="16" /></button>
                            </div>
                            <div class="adds">
                                @foreach ($listing->unitPence() < 25 ? [10, 50, 100] : [1, 5, 10] as $add)
                                    <button type="button" data-add="{{ $add }}">+{{ $add }} {{ $add === 1 ? 'ticket' : 'tickets' }}</button>
                                @endforeach
                            </div>
                            @if ($listing->wasPrice() || $listing->bundles())
                                <div class="row wrap" style="--gap:6px">
                                    @if ($listing->wasPrice())<span class="tag tag-brand">Sale: {{ $listing->price() }} each, was {{ $listing->wasPrice() }}@if ($c->sale_ends_at) · ends {{ \App\Support\LocalTime::human($c->sale_ends_at) }}@endif</span>@endif
                                    @foreach ($listing->bundles() as $b)<span class="tag tag-tint">{{ $b['quantity'] }} for {{ $M::format($b['price_pence']) }}</span>@endforeach
                                </div>
                            @endif
                            <div class="cp-total">
                                <span><span class="sh-eyebrow">Your total</span><span data-qty-label>{{ $startQty }} tickets</span></span>
                                <b class="hf" data-total>{{ $listing->price() }}</b>
                            </div>
                            @if ($c->max_per_person)<p class="mu cp-max">Max {{ number_format($c->max_per_person) }} per person</p>@endif
                            @error('quantity')<p class="error">{{ $message }}</p>@enderror
                        </div>

                        @if ($taken !== null)
                            <div class="cp-box stack" style="--gap:8px" data-number-picker>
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

                        <button type="submit" name="buy_now" value="1" class="btn btn-lg btn-block btn-shine cp-go">Enter now<span class="cp-go-n">·&nbsp;<span data-qty-short>{{ $startQty }}</span>&nbsp;<span data-qty-word>{{ $startQty === 1 ? 'ticket' : 'tickets' }}</span></span></button>
                        <button type="submit" class="ghost btn-block" style="min-height:46px">Add to basket</button>
                        <p class="mu" style="font-size:12px;text-align:center">18+ UK residents only. <a class="link" href="{{ url('/postal-entry') }}">Free entry route</a>.</p>
                    </form>
                @elseif ($listing->status() === 'scheduled')
                    <div class="notice">Tickets go on sale {{ \App\Support\LocalTime::human($c->verity?->opens_at) }}.</div>
                @elseif ($listing->status() === 'sold_out')
                    <div class="notice">Sold out! The draw is at {{ \App\Support\LocalTime::human($c->closes_at) }}.</div>
                @elseif ($listing->status() === 'drawn')
                    <div class="stack" style="--gap:10px">
                        <span class="sh-eyebrow">Drawn</span>
                        @forelse ($winners as $w)
                            <div class="row between cp-box" style="padding:12px 14px"><span><b>Ticket #{{ $w->ticket_number }}</b> <span class="mu">{{ $w->display_name }}</span></span><span class="mu">{{ $w->prize_name }}</span></div>
                        @empty
                            <p class="mu">No winners were drawn.</p>
                        @endforelse
                        <a href="{{ url('/verify/'.$c->verity_ref) }}" class="btn btn-block"><x-sf.icon name="shield" :size="16" />Check the draw</a>
                    </div>
                @elseif ($listing->status() === 'paused')
                    <div class="notice">Entries are paused for now. Check back soon.</div>
                @elseif ($listing->status() === 'cancelled')
                    <div class="notice">This competition was cancelled before its draw: {{ $c->cancel_reason }}. Everyone who entered has been refunded.</div>
                @elseif ($listing->status() === 'void')
                    <div class="notice">This competition closed with no entries, so there was no draw.</div>
                @elseif ($listing->status() === 'carried')
                    <div class="notice">This competition didn’t reach its minimum, so every entry has moved into the next round.</div>
                @else
                    <div class="notice">Entries are closed. The winner is drawn in a moment.</div>
                @endif

                @if ($c->draw_mode === 'live' && in_array($listing->status(), ['live', 'sold_out', 'closed'], true))
                    <a href="{{ url('/draws/'.$c->verity_ref.'/live') }}" class="ghost btn-block"><x-sf.icon name="radio" :size="15" />Watch the live draw</a>
                @endif
            </div>
        </div>

        @if ($instantPrizes->isNotEmpty())
            <section class="section">
                <x-sf.section-head eyebrow="Win straight away" heading="Instant wins">
                    <span class="iw-left"><span class="tile-ic"><x-sf.icon name="bolt" :size="15" /></span><span><b class="hf bc">{{ number_format($instantLeft) }}</b><small>instant prizes left to win</small></span></span>
                </x-sf.section-head>
                <p class="mu" style="margin:-8px 0 18px">Your ticket numbers are revealed the moment you enter. Land a winning number and the prize is yours on the spot.</p>
                <div class="iw-grid">
                    @foreach ($instantPrizes as $p)
                        @php($found = (int) ($wonByPrize[$p->name] ?? 0))
                        @php($left = max(0, $p->quantity - $found))
                        <div @class(['iw', 'is-gone' => $left === 0]) data-in>
                            <span class="iw-pic">
                                @if ($p->image_path)<img src="{{ \App\Competitions\CompetitionPresenter::imageUrl($p->image_path) }}" alt="" loading="lazy">
                                @else<span class="iw-val hf">{{ $p->value_pence ? $M::format($p->value_pence) : '★' }}</span>@endif
                            </span>
                            <span class="iw-body">
                                <span class="row between" style="align-items:flex-start"><b class="hf iw-name">{{ $p->name }}</b><span class="iw-count"><b class="hf bc">{{ number_format($left) }}</b><small>left to win</small></span></span>
                                <span class="bar"><i data-fill style="width:{{ $p->quantity ? max(2, round($left * 100 / $p->quantity)) : 0 }}%"></i></span>
                                <span class="mu iw-found">{{ number_format($found) }} of {{ number_format($p->quantity) }} found</span>
                            </span>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="cp-info">
            @if ($endPrizes->isNotEmpty())
                <section class="card panel" data-in>
                    <h2 class="hf cp-h2">{{ $endPrizes->sum('quantity') > 1 ? 'Prizes in the draw' : 'The prize' }}</h2>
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
            @if ($c->description)
                <section class="card panel" data-in>
                    <h2 class="hf cp-h2">About this competition</h2>
                    <div class="prose">{!! nl2br(e($c->description)) !!}</div>
                </section>
            @endif
            {{-- Prize draw code 2.1 to 2.4: how this draw is run, the chances, and the free route, on every competition. --}}
            <section class="card panel stack" style="--gap:10px" data-in>
                <h2 class="hf cp-h2">How this competition works</h2>
                <ul class="prose cp-rules">
                    <li>Prizes are awarded by chance, in line with the laws of chance. Every entry, paid or free by post, has the same chance of winning.</li>
                    <li>No more than {{ number_format($c->max_tickets) }} tickets are available{{ $c->max_per_person ? ', with a limit of '.number_format($c->max_per_person).' per person' : '' }}. If every ticket sells, each ticket has a 1 in {{ number_format($c->max_tickets) }} chance{{ $endPrizes->sum('quantity') > 1 ? ' of each prize in the draw' : ' of winning the draw' }}; if fewer sell, your chance is better.</li>
                    @if ($c->is_mystery_box)
                        <li>This is a mystery box: every ticket wins one of the prizes listed, matched to ticket numbers before any ticket was sold.</li>
                    @endif
                    @if ($instantPrizes->isNotEmpty())
                        <li>{{ number_format($instantPrizes->sum('quantity')) }} instant-win {{ $instantPrizes->sum('quantity') === 1 ? 'prize is' : 'prizes are' }} matched to ticket numbers before any ticket is sold. If you buy a winning number you see it straight away.</li>
                    @endif
                    @if ($endPrizes->isNotEmpty())
                        <li>The draw is at {{ \App\Support\LocalTime::human($c->closes_at) }}, or earlier if every ticket sells. It goes ahead however many tickets are sold, and the prize won’t change.</li>
                    @endif
                    <li>To enter for free, send a postal entry that arrives before the competition closes. Post it at least 3 working days before the closing time. <a class="link" href="{{ url('/postal-entry') }}">How to enter by post</a>.</li>
                </ul>
                <h3 class="hf" style="font-size:16px;margin-top:6px">How the winner is picked</h3>
                <p class="prose">This draw was locked in before any ticket was sold: its commitment <span class="mono" style="word-break:break-all">{{ \Illuminate\Support\Str::limit($c->verity?->commitment, 24) }}</span> is public. When entries close, the winner comes from the next round of <a class="link" href="https://drand.love" rel="noopener" target="_blank">drand</a>, a public random number nobody can know in advance. After the draw anyone can re-run it.</p>
                <div class="row wrap">
                    <a class="ghost" href="{{ url('/verify/'.$c->verity_ref) }}"><x-sf.icon name="shield" :size="15" />Verification page</a>
                    <a class="ghost" href="{{ url('/postal-entry') }}"><x-sf.icon name="mail" :size="15" />Free postal entry</a>
                </div>
                <p class="mu mono">Ref {{ $c->verity_ref }} · {{ number_format($c->max_tickets) }} tickets @if ($c->max_per_person)· max {{ number_format($c->max_per_person) }} per person @endif</p>
            </section>
        </div>
    </div>

    @if ($onSale)
        <x-slot:stickyBar>
            <div class="enterbar" data-enterbar hidden>
                <div class="w enterbar-row">
                    <span class="enterbar-pic">@if ($listing->image())<img src="{{ $listing->image() }}" alt="">@else<x-sf.art :listing="$listing" size="sm" />@endif</span>
                    <span class="enterbar-copy"><b class="hf">{{ $c->title }}</b><span class="mu">{{ $listing->price() }} per entry · <span data-countdown="{{ $listing->closesIso() }}" data-format="short"></span> left</span></span>
                    <a href="#enter" class="btn btn-sm">Enter now <x-sf.icon name="star" :size="12" /></a>
                </div>
            </div>
        </x-slot:stickyBar>
    @endif
</x-sf.layout>
