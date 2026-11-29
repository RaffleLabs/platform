<x-sf.layout active="home">
    <div class="w">
        @if ($featured)
            @php($c = $featured->competition)
            @php($words = explode(' ', $c->title))
            <section class="hero2" aria-labelledby="featured-title">
                <div class="card hero2-copy" data-in>
                    <div class="hero2-aura" aria-hidden="true"></div>
                    <span class="tag tag-brand" style="align-self:flex-start">
                        <x-sf.icon name="bolt" :size="12" />Featured{{ $featured->instantWinCount() ? ' · '.number_format($featured->instantWinCount()).' instant wins' : '' }}
                    </span>
                    <h1 id="featured-title" class="hf">
                        @if (count($words) > 1){{ implode(' ', array_slice($words, 0, -1)) }} <span class="bc">{{ end($words) }}</span>@else<span class="bc">{{ $c->title }}</span>@endif
                    </h1>
                    @if ($c->subtitle)<p class="mu hero2-sub">{{ $c->subtitle }}</p>@endif
                    <div class="countdown" data-countdown="{{ $featured->closesIso() }}" aria-label="Time left">
                        @foreach (['d' => 'Days', 'h' => 'Hrs', 'm' => 'Mins', 's' => 'Secs'] as $u => $label)
                            <div><b class="hf" data-unit="{{ $u }}">00</b><span>{{ $label }}</span></div>
                        @endforeach
                    </div>
                    <div class="row wrap">
                        <a href="{{ $featured->url() }}" class="btn btn-lg btn-shine">Enter from {{ $featured->price() }}<x-sf.icon name="arrow" :size="16" /></a>
                        <a href="{{ url('/how-it-works') }}" class="ghost">How it works</a>
                    </div>
                    <p class="mu" style="font-size:12px">18+ UK · Free postal entry available</p>
                </div>
                <a href="{{ $featured->url() }}" class="card hero2-art" data-in style="--d:.12s">
                    <span class="hero2-media">
                        @if ($featured->image())
                            <img src="{{ $featured->image() }}" alt="">
                        @else
                            <x-sf.art :listing="$featured" size="lg" />
                        @endif
                    </span>
                    <div class="perf"></div>
                    <div class="row between hero2-foot">
                        <div class="stack" style="--gap:8px;flex:1">
                            <span style="font-size:13px;font-weight:700">{{ number_format($featured->sold()) }} of {{ number_format($c->max_tickets) }} sold</span>
                            <div class="bar"><i data-fill style="width:{{ max($featured->soldPercent(), 1) }}%"></i></div>
                        </div>
                        <span class="mu" style="font-size:12px">{{ $featured->soldPercent() }}%</span>
                        <span class="stack" style="--gap:0;text-align:right"><b class="hf bc" style="font-size:24px">{{ $featured->price() }}</b><span class="mu" style="font-size:11px">per entry</span></span>
                    </div>
                </a>
            </section>

            @if ($stats['paid'] > 0 || $stats['winners'] > 0 || $stats['draws'] > 0)
                <section class="stats" aria-label="At a glance" style="--n:{{ collect($stats)->filter()->count() }}">
                    @foreach (collect([
                        ['wallet', \App\Pricing\Money::format($stats['paid']), 'won by players', $stats['paid']],
                        ['trophy', number_format($stats['winners']), $stats['winners'] === 1 ? 'winner so far' : 'winners so far', $stats['winners']],
                        ['shield', number_format($stats['draws']), $stats['draws'] === 1 ? 'draw verified' : 'draws verified', $stats['draws']],
                        ['ticket', number_format($stats['live']), $stats['live'] === 1 ? 'competition live' : 'competitions live', $stats['live']],
                    ])->filter(fn ($s) => $s[3] > 0)->values() as $i => [$icon, $value, $label])
                        <div class="card stat" data-in style="--d:{{ $i * 0.06 }}s">
                            <span class="stat-icon"><x-sf.icon :name="$icon" :size="18" /></span>
                            <span class="stack" style="--gap:0"><b class="hf">{{ $value }}</b><span class="mu" style="font-size:12.5px">{{ $label }}</span></span>
                        </div>
                    @endforeach
                </section>
            @endif
        @else
            <section class="page-head stack" style="--gap:12px;text-align:center;padding:96px 0">
                <h1 class="hf page-title">{{ $operator->name }}</h1>
                <p class="mu">New competitions are on their way. Check back soon.</p>
            </section>
        @endif

        @if ($all->count() > 0)
            @php($instantCount = $all->filter(fn ($l) => $l->instantWinCount() > 0)->count())
            @php($liveCount = $all->filter(fn ($l) => $l->competition->draw_mode === 'live')->count())
            @php($soonCount = $all->filter(fn ($l) => $l->competition->closes_at && $l->competition->closes_at->lt(now()->addDays(3)))->count())
            <section class="section" data-filter-root>
                <div class="section-head" data-in>
                    <div><span class="lab">Competitions</span><h2 class="hf">Live now</h2><p class="mu" style="margin-top:6px">{{ $all->count() }} {{ $all->count() === 1 ? 'competition' : 'competitions' }} open.</p></div>
                    <div class="chips" role="tablist" aria-label="Filter competitions">
                        <button type="button" class="on" data-filter="all" role="tab" aria-selected="true">All <span>{{ $all->count() }}</span></button>
                        @if ($instantCount)<button type="button" data-filter="instant" role="tab" aria-selected="false">Instant wins <span>{{ $instantCount }}</span></button>@endif
                        @if ($liveCount)<button type="button" data-filter="live" role="tab" aria-selected="false">Live draws <span>{{ $liveCount }}</span></button>@endif
                        @if ($soonCount)<button type="button" data-filter="soon" role="tab" aria-selected="false">Ending soon <span>{{ $soonCount }}</span></button>@endif
                    </div>
                </div>
                <div class="grid-cards">
                    @foreach ($all->take(12) as $i => $l)
                        <div data-in style="--d:{{ min($i, 7) * 0.05 }}s" data-kinds="all{{ $l->instantWinCount() ? ' instant' : '' }}{{ $l->competition->draw_mode === 'live' ? ' live' : '' }}{{ $l->competition->closes_at && $l->competition->closes_at->lt(now()->addDays(3)) ? ' soon' : '' }}">
                            <x-sf.card :listing="$l" />
                        </div>
                    @endforeach
                </div>
                @if ($all->count() > 12)
                    <div class="row" style="justify-content:center;margin-top:26px"><a href="{{ url('/competitions') }}" class="ghost">View all {{ $all->count() }} competitions</a></div>
                @endif
            </section>
        @endif

        @if ($endingSoon->count() > 1)
            <section class="section">
                <div class="section-head" data-in><div><span class="lab">Last chance</span><h2 class="hf">Ending soon</h2></div><a href="{{ url('/competitions') }}" class="ghost">See all</a></div>
                <div class="grid-mini">
                    @foreach ($endingSoon as $i => $l)
                        <a href="{{ $l->url() }}" class="card mini" data-in style="--d:{{ $i * 0.06 }}s">
                            <span class="mini-media">
                                @if ($l->image())<img src="{{ $l->image() }}" alt="" loading="lazy">@else<x-sf.art :listing="$l" size="sm" />@endif
                            </span>
                            <span class="stack" style="--gap:6px;min-width:0;flex:1">
                                <span class="tag tag-brand" style="align-self:flex-start"><x-sf.icon name="clock" :size="12" /><span data-countdown="{{ $l->closesIso() }}" data-format="short">{{ \App\Support\LocalTime::human($l->competition->closes_at) }}</span></span>
                                <b class="mini-title">{{ $l->competition->title }}</b>
                                <span class="row between"><b class="hf bc" style="font-size:18px">{{ $l->price() }}</b><span class="mu" style="font-size:12px">{{ $l->soldPercent() }}% sold</span></span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($nextLive || $lastDraw)
            <section class="section card drawnight" data-in>
                <div class="stack" style="--gap:16px">
                    <span class="lab">Draw night</span>
                    <h2 class="hf">Every winner is drawn live <span class="bc">and verified</span></h2>
                    <p class="mu" style="max-width:520px">Entries are sealed when a competition closes. The winning number comes from a public random source nobody controls, and every draw comes with a certificate you can check yourself.</p>
                    @if ($nextLive)
                        <div class="countdown" data-countdown="{{ $nextLive->closesIso() }}" aria-label="Time to the next live draw" style="max-width:420px">
                            @foreach (['d' => 'Days', 'h' => 'Hrs', 'm' => 'Mins', 's' => 'Secs'] as $u => $label)
                                <div><b class="hf" data-unit="{{ $u }}">00</b><span>{{ $label }}</span></div>
                            @endforeach
                        </div>
                    @endif
                    <div class="row wrap">
                        @if ($nextLive)<a href="{{ $nextLive->url() }}" class="btn">Next draw: {{ $nextLive->competition->title }}</a>@endif
                        <a href="{{ url('/results') }}" class="ghost">How we draw</a>
                    </div>
                </div>
                @if ($lastDraw)
                    <a href="{{ url('/verify/'.$lastDraw->verity_ref) }}" class="cert">
                        <span class="row between"><span class="tag tag-tint"><x-sf.icon name="shield" :size="12" />Draw certificate</span><span class="mu" style="font-size:12px">{{ \App\Support\LocalTime::human($lastDraw->verity->drawn_at) }}</span></span>
                        <b class="hf" style="font-size:18px">{{ $lastDraw->title }}</b>
                        <dl>
                            <div><dt>Entries sealed</dt><dd class="mono">{{ number_format($lastDraw->verity->entries_count ?? 0) }}</dd></div>
                            @if ($lastDraw->verity->beacon_round)<div><dt>Random source</dt><dd class="mono">drand round {{ number_format($lastDraw->verity->beacon_round) }}</dd></div>@endif
                            @if ($lastDrawWinner)<div><dt>Winning ticket</dt><dd class="mono">#{{ number_format($lastDrawWinner->ticket_number) }}</dd></div>@endif
                            <div><dt>Certificate</dt><dd class="mono">verify/{{ $lastDraw->verity_ref }}</dd></div>
                        </dl>
                    </a>
                @endif
            </section>
        @endif

        <section class="section">
            <div class="section-head" data-in><div><span class="lab">Four steps</span><h2 class="hf">How it works</h2></div></div>
            <ol class="steps">
                @foreach ([
                    ['Pick a prize', 'Every competition shows the price, the number of tickets and the draw date.'],
                    ['Choose tickets', 'Pick a bundle or your lucky numbers. Free postal entry on every competition.'],
                    ['Instant wins reveal', 'If a ticket is an instant winner, you find out the moment you buy.'],
                    ['Watch the draw', 'Main prizes are drawn on the date shown, and every draw is verified.'],
                ] as $i => [$t, $b])
                    <li data-in style="--d:{{ $i * 0.08 }}s">
                        <span class="step-n hf">{{ $i + 1 }}</span>
                        <b>{{ $t }}</b>
                        <p class="mu">{{ $b }}</p>
                    </li>
                @endforeach
            </ol>
        </section>

        @if ($recentWinners->isNotEmpty())
            <section class="section winners2">
                <div class="stack" style="--gap:12px" data-in>
                    <span class="lab">Winners</span>
                    <h2 class="hf">Latest winners</h2>
                    <p class="mu">Every result links to its draw certificate.@if ($stats['paid'] > 0) <b style="color:var(--tx)">{{ \App\Pricing\Money::format($stats['paid']) }}</b> won so far.@endif</p>
                    <div class="row"><a href="{{ url('/winners') }}" class="ghost">All winners</a></div>
                </div>
                <ul class="wlist">
                    @foreach ($recentWinners as $i => $w)
                        @php($who = $w->display_name ?: 'Ticket #'.$w->ticket_number)
                        <li data-in style="--d:{{ $i * 0.05 }}s">
                            <span class="avatar">{{ mb_strtoupper(mb_substr($w->display_name ?: '#', 0, 1)) }}</span>
                            <span class="stack" style="--gap:0;min-width:0;flex:1">
                                <span><b>{{ $who }}</b> <span class="mu">won</span> <b class="bc">{{ $w->prize_name }}</b></span>
                                <span class="mu" style="font-size:12.5px">{{ $w->competition?->title }} · {{ $w->won_at?->diffForHumans() }}</span>
                            </span>
                            <span class="tag tag-tint"><x-sf.icon name="shield" :size="12" />Verified</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-sf.layout>
