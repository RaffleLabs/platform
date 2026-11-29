@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Winners" active="winners">
    <div class="w">
        <div class="page-head stack" style="--gap:10px" data-in>
            <span class="lab">Winners</span>
            <h1 class="hf page-title">Real winners, <span class="bc">real prizes</span></h1>
            <p class="mu">Every result links to its draw certificate, so you can check it yourself.</p>
        </div>
        @if ($winners->isEmpty())
            <div class="card panel" style="text-align:center;padding:56px" data-in>
                <span class="stat-icon" style="margin:0 auto 14px"><x-sf.icon name="trophy" :size="18" /></span>
                <p class="mu">Our first winners will appear here.</p>
            </div>
        @else
            <section class="stats" style="--n:4;margin-top:0" aria-label="Winners at a glance">
                @foreach ([
                    ['wallet', $M::format($stats['paid']), 'won by players'],
                    ['trophy', number_format($stats['winners']), $stats['winners'] === 1 ? 'winner so far' : 'winners so far'],
                    ['shield', number_format($stats['draws']), $stats['draws'] === 1 ? 'main draw winner' : 'main draw winners'],
                    ['bolt', number_format($stats['instant']), $stats['instant'] === 1 ? 'instant win' : 'instant wins'],
                ] as $i => [$icon, $value, $label])
                    @continue($value === '0')
                    <div class="card stat" data-in style="--d:{{ $i * 0.06 }}s">
                        <span class="stat-icon"><x-sf.icon :name="$icon" :size="18" /></span>
                        <span class="stack" style="--gap:0"><b class="hf bc">{{ $value }}</b><span class="mu" style="font-size:12.5px">{{ $label }}</span></span>
                    </div>
                @endforeach
            </section>

            <div class="section" style="margin-top:28px" data-filter-root>
                <div class="row between wrap" style="margin-bottom:20px">
                    <div class="chips" role="tablist" aria-label="Filter winners">
                        <button type="button" class="on" data-filter="all" role="tab" aria-selected="true">All winners</button>
                        @if ($stats['draws'])<button type="button" data-filter="end" role="tab" aria-selected="false">Main draws</button>@endif
                        @if ($stats['instant'])<button type="button" data-filter="instant" role="tab" aria-selected="false">Instant wins</button>@endif
                    </div>
                </div>
                <div class="grid-cards">
                    @foreach ($winners as $i => $w)
                        @php($who = $w->display_name ?: $w->publicName())
                        <div data-in style="--d:{{ min($i, 7) * 0.05 }}s" data-kinds="all {{ $w->kind }}">
                            <article class="card win-card">
                                <div class="win-top" style="--h:{{ crc32($w->prize_name) % 360 }}">
                                    @if ($w->competition?->image_path)<img src="{{ \App\Competitions\CompetitionPresenter::imageUrl($w->competition->image_path) }}" alt="" loading="lazy">@endif
                                    <span class="win-badge"><x-sf.icon name="trophy" :size="22" /></span>
                                    <span class="tag tag-dark">{{ $w->kind === 'instant' ? 'Instant win' : 'Main draw' }}</span>
                                </div>
                                <div class="stack" style="--gap:4px;padding:14px 8px">
                                    <b style="font-size:16px">{{ $who }}</b>
                                    <b class="bc" style="font-size:14px">{{ $w->prize_name }}</b>
                                    <span class="mu" style="font-size:12.5px">{{ $w->competition?->title }} · {{ $w->won_at?->setTimezone(\App\Support\LocalTime::zone())->format('j M') }}</span>
                                </div>
                                <div class="perf" style="margin:0 8px"></div>
                                <div class="row between" style="padding:12px 8px">
                                    <span class="mono mu">Ticket #{{ number_format($w->ticket_number) }}</span>
                                    @if ($w->competition?->verity_ref)
                                        <a href="{{ url('/verify/'.$w->competition->verity_ref) }}" class="tag tag-tint"><x-sf.icon name="shield" :size="12" />Verified</a>
                                    @endif
                                </div>
                            </article>
                        </div>
                    @endforeach
                </div>
                <div style="margin-top:24px">{{ $winners->links() }}</div>
            </div>
        @endif
    </div>
</x-sf.layout>
