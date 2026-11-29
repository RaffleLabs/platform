@php($wins = $recentWinners->take($s['limit']))
@if ($wins->isNotEmpty())
<section class="w section">
    <x-sf.section-head :eyebrow="$s['eyebrow']" :heading="$s['heading']">
        @if ($s['show_total'] && $stats['paid'] > 0)
            <div class="paid"><b class="hf" data-count="{{ intdiv($stats['paid'], 100) }}" data-prefix="£" data-suffix="+">{{ \App\Pricing\Money::format($stats['paid']) }}+</b><span>paid out to our winners</span></div>
        @endif
    </x-sf.section-head>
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
    <div style="text-align:center;margin-top:20px"><a href="{{ url('/results') }}" class="ghost">All draw results <x-sf.icon name="star" :size="13" /></a></div>
</section>
@endif
