@props(['listing', 'level' => 3])
@php
    $c = $listing->competition;
    $ending = \App\Storefront\Listing::isEndingSoon($listing);
    $soldOut = $listing->status() === 'sold_out';
    $endPrize = $listing->instantWinCount() ? $c->prizes->where('kind', 'end')->first() : null;
    $hot = ! $soldOut && ($theme ?? null)?->get('selling_fast') && app(\App\Storefront\StorefrontStats::class)->isSellingFast($c->id, (int) $c->max_tickets);
@endphp
<article @class(['cc', 'is-ending' => $ending, 'is-soldout' => $soldOut, 'is-hot' => $hot]) data-tilt>
    <a href="{{ $listing->url() }}" class="cc-media" tabindex="-1" aria-hidden="true">
        @if ($listing->image())
            <img src="{{ $listing->image() }}" alt="" loading="lazy">
        @else
            <x-sf.art :listing="$listing" />
        @endif
        <span class="cc-badges">
            @if ($c->is_mystery_box && ! $soldOut)<span class="cc-badge is-accent"><x-sf.icon name="gift" :size="11" />Every ticket wins</span>@endif
            @if ($soldOut)<span class="cc-badge is-dark">Sold out</span>
            @elseif ($listing->wasPrice())<span class="cc-badge is-accent">Sale</span>@endif
            @if ($hot)<span class="cc-badge is-hot"><x-sf.icon name="flame" :size="11" />Selling fast</span>
            @elseif ($c->is_featured && ! $soldOut)<span class="cc-badge is-dark"><x-sf.icon name="star" :size="11" />Popular</span>@endif
        </span>
        @if ($ending)
            <span class="cc-strip"><x-sf.icon name="clock" :size="13" />Ending soon <i></i> Ends {{ \Illuminate\Support\Str::lower($listing->drawLabel()) }}</span>
        @endif
    </a>
    <div class="cc-body">
        <div class="cc-price">
            <span>@if ($listing->wasPrice())<s>{{ $listing->wasPrice() }}</s>@endif<b class="hf">{{ $listing->price() }}</b>@if ($listing->unitPence())<small>per entry</small>@endif</span>
            @if ($listing->instantWinCount())
                <span class="cc-chip"><x-sf.icon name="bolt" :size="12" />{{ number_format($listing->instantWinCount()) }} <span class="hide-xs">instant wins</span></span>
            @endif
        </div>
        <h{{ $level }} class="hf cc-title"><a href="{{ $listing->url() }}">{{ $c->title }}</a></h{{ $level }}>
        @if ($endPrize)
            <p class="cc-plus"><x-sf.icon name="star" :size="12" />Plus {{ $endPrize->value_pence ? \App\Pricing\Money::format($endPrize->value_pence).' ' : '' }}end prize</p>
        @endif
        <p class="cc-meta">Draw <b>{{ $listing->drawLabel() }}</b> · {{ $c->draw_mode === 'live' ? 'Live draw' : 'Auto draw' }}</p>
        @if (! $soldOut && $listing->closesIso())
            <p class="cc-ends"><span class="dot live"></span>Ends in <b data-countdown="{{ $listing->closesIso() }}" data-format="long">{{ \App\Support\LocalTime::human($c->closes_at) }}</b></p>
        @endif
        <div class="bar"><i data-fill style="width:{{ max($listing->soldPercent(), 1) }}%"></i></div>
        <div class="cc-sold"><span><b>{{ $listing->soldPercent() }}%</b> sold</span><span><b>{{ number_format($listing->remaining()) }}</b> left</span></div>
        <a href="{{ $listing->url() }}" class="btn btn-block cc-cta">{{ $soldOut ? 'View draw' : 'Enter now' }} <x-sf.icon name="star" :size="13" /></a>
    </div>
</article>
