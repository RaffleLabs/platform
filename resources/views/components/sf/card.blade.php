@props(['listing'])
@php($c = $listing->competition)
<a href="{{ $listing->url() }}" class="card comp-card">
    <div class="media">
        @if ($listing->image())
            <img src="{{ $listing->image() }}" alt="" loading="lazy">
        @else
            <span class="media-fallback hf">{{ $listing->topPrize()?->name ?? $c->title }}</span>
        @endif
        @if ($listing->status() === 'sold_out')
            <span class="tag tag-brand">Sold out</span>
        @else
            <span class="tag tag-dark"><x-sf.icon name="clock" :size="12" /><span data-countdown="{{ $listing->closesIso() }}" data-format="short">{{ \App\Support\LocalTime::human($c->closes_at) }}</span></span>
        @endif
    </div>
    <div class="body">
        <div class="row wrap" style="--gap:6px">
            @if ($listing->instantWinCount())
                <span class="tag tag-tint"><x-sf.icon name="bolt" :size="12" />{{ number_format($listing->instantWinCount()) }} instant wins</span>
            @endif
            @if ($listing->wasPrice())
                <span class="tag tag-brand">Sale</span>
            @endif
            @if ($listing->bundles())
                <span class="tag tag-tint">Multi-buy</span>
            @endif
            @if ($c->draw_mode === 'live')
                <span class="tag tag-tint"><span class="dot"></span>Live draw</span>
            @endif
        </div>
        <h3 class="hf">{{ $c->title }}</h3>
        @if ($c->subtitle)<p class="mu" style="font-size:13px">{{ $c->subtitle }}</p>@endif
        <div class="row" style="margin-top:auto;--gap:10px">
            <div class="bar" style="flex:1"><i style="width:{{ max($listing->soldPercent(), 1) }}%"></i></div>
            <span style="font-size:11px;font-weight:700">{{ $listing->soldPercent() }}%</span>
        </div>
    </div>
    <div class="perf" style="margin:0 8px"></div>
    <div class="foot">
        <span>@if ($listing->wasPrice())<s class="mu" style="font-size:12px;margin-right:4px">{{ $listing->wasPrice() }}</s>@endif<span class="hf bc price">{{ $listing->price() }}</span>@if ($listing->unitPence())<span class="mu" style="font-size:11px"> / entry</span>@endif</span>
        <span class="btn btn-sm">{{ $listing->status() === 'sold_out' ? 'View' : 'Enter' }}</span>
    </div>
</a>
