@php($wins = $recentWinners->take($s['limit']))
@if ($wins->isNotEmpty())
<section class="w section">
    <x-sf.section-head :eyebrow="$s['eyebrow']" :heading="$s['heading']">
        @if ($s['show_total'] && $stats['paid'] > 0)
            <div class="paid"><b class="hf" data-count="{{ intdiv($stats['paid'], 100) }}" data-prefix="£" data-suffix="+">{{ \App\Pricing\Money::format($stats['paid']) }}+</b><span>paid out to our winners</span></div>
        @endif
    </x-sf.section-head>
    @if (($s['style'] ?? 'wall') === 'carousel')
    <div class="wins-carousel" data-in>
        <div class="wins-track">
            @foreach ([0, 1] as $copy)
                @foreach ($wins as $w)
                    <a href="{{ $w->competition?->verity_ref ? url('/verify/'.$w->competition->verity_ref) : url('/winners') }}" class="win-slide" @if ($copy) aria-hidden="true" tabindex="-1" @endif>
                        <span class="win-slide-pic">@if ($w->competition?->image_path)<img src="{{ \App\Competitions\CompetitionPresenter::imageUrl($w->competition->image_path) }}" alt="" loading="lazy">@else<x-sf.icon name="trophy" :size="34" />@endif
                            <span class="cc-badge {{ $w->kind === 'instant' ? 'is-brand' : 'is-accent' }}">@if ($w->kind === 'instant')<x-sf.icon name="bolt" :size="11" />Instant win @else<x-sf.icon name="trophy" :size="11" />Winner @endif</span>
                        </span>
                        <span class="win-slide-copy">
                            <b class="hf">{{ $w->publicName() }}</b>
                            <span class="bc win-slide-prize">{{ $w->prize_name }}</span>
                            <span class="mu">{{ $w->won_at?->diffForHumans() }}@if ($w->prize_value_pence) · worth {{ \App\Pricing\Money::format($w->prize_value_pence) }}@endif</span>
                        </span>
                    </a>
                @endforeach
            @endforeach
        </div>
    </div>
    @else
    <div class="fame" data-in>
        @foreach ($wins as $i => $w)
            <a href="{{ $w->competition?->verity_ref ? url('/verify/'.$w->competition->verity_ref) : url('/winners') }}" class="fame-card" style="--d:{{ $i * 0.05 }}s">
                <span class="fame-star">
                    <span class="fame-pic">@if ($w->competition?->image_path)<img src="{{ \App\Competitions\CompetitionPresenter::imageUrl($w->competition->image_path) }}" alt="" loading="lazy">@else<x-sf.icon name="trophy" :size="22" />@endif</span>
                </span>
                <b class="hf">{{ $w->publicName() }}</b>
                <span class="fame-prize">{{ $w->prize_name }}</span>
                <span class="mu fame-when">{{ $w->won_at?->diffForHumans() }}</span>
            </a>
        @endforeach
    </div>
    @endif
    <div style="text-align:center;margin-top:20px"><a href="{{ url('/results') }}" class="ghost">All draw results <x-sf.icon name="star" :size="13" /></a></div>
</section>
@endif
