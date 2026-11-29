<x-sf.layout active="home">
    <div class="w">
        @if ($featured)
            @php($c = $featured->competition)
            <section class="card hero glow" aria-labelledby="featured-title">
                <a href="{{ $featured->url() }}" class="media">
                    @if ($featured->image())
                        <img src="{{ $featured->image() }}" alt="">
                    @else
                        <span class="media-fallback hf" style="font-size:34px">{{ $featured->topPrize()?->name ?? $c->title }}</span>
                    @endif
                </a>
                <div class="stack" style="--gap:18px">
                    <span class="lab">Featured competition</span>
                    <h1 id="featured-title" class="hf">{{ $c->title }}</h1>
                    @if ($c->subtitle)<p class="mu" style="font-size:16px">{{ $c->subtitle }}</p>@endif
                    <div class="countdown" data-countdown="{{ $featured->closesIso() }}" aria-label="Time left">
                        @foreach (['d' => 'Days', 'h' => 'Hours', 'm' => 'Mins', 's' => 'Secs'] as $u => $label)
                            <div><b class="hf" data-unit="{{ $u }}">00</b><span>{{ $label }}</span></div>
                        @endforeach
                    </div>
                    <div class="stack" style="--gap:8px">
                        <div class="row between"><span class="mu" style="font-size:13px">{{ number_format($featured->sold()) }} of {{ number_format($c->max_tickets) }} sold</span><span style="font-size:13px;font-weight:700">{{ $featured->soldPercent() }}%</span></div>
                        <div class="bar"><i style="width:{{ max($featured->soldPercent(), 1) }}%"></i></div>
                    </div>
                    <div class="row wrap">
                        <a href="{{ $featured->url() }}" class="btn btn-lg">Enter for {{ $featured->price() }}</a>
                        <a href="{{ url('/how-it-works') }}" class="ghost">How it works</a>
                    </div>
                </div>
            </section>
        @else
            <section class="page-head stack" style="--gap:12px;text-align:center;padding:80px 0">
                <h1 class="hf page-title">{{ $operator->name }}</h1>
                <p class="mu">New competitions are on their way. Check back soon.</p>
            </section>
        @endif

        @if ($endingSoon->count() > 1)
            <section class="section">
                <div class="section-head"><div><span class="lab">Don’t miss out</span><h2 class="hf">Ending soon</h2></div><a href="{{ url('/competitions') }}" class="ghost">View all</a></div>
                <div class="grid-cards">@foreach ($endingSoon as $l)<x-sf.card :listing="$l" />@endforeach</div>
            </section>
        @endif

        @if ($instant->isNotEmpty())
            <section class="section">
                <div class="section-head"><div><span class="lab">Win straight away</span><h2 class="hf">Instant wins</h2><p class="mu" style="margin-top:6px">Reveal your tickets the moment you buy. Every ticket stays in the main draw too.</p></div><a href="{{ url('/competitions?instant=1') }}" class="ghost">All instant wins</a></div>
                <div class="grid-cards">@foreach ($instant as $l)<x-sf.card :listing="$l" />@endforeach</div>
            </section>
        @endif

        @if ($all->count() > 0)
            <section class="section">
                <div class="section-head"><div><span class="lab">On sale now</span><h2 class="hf">All competitions</h2></div></div>
                <div class="grid-cards">@foreach ($all as $l)<x-sf.card :listing="$l" />@endforeach</div>
            </section>
        @endif

        @if ($recentWinners->isNotEmpty())
            <section class="section">
                <div class="section-head"><div><span class="lab">Real winners</span><h2 class="hf">Recent winners</h2></div><a href="{{ url('/winners') }}" class="ghost">All winners</a></div>
                <div class="grid-cards">
                    @foreach ($recentWinners as $w)
                        <div class="card panel stack" style="--gap:6px">
                            <span class="tag tag-tint" style="align-self:flex-start"><x-sf.icon name="trophy" :size="12" />{{ $w->kind === 'instant' ? 'Instant win' : 'Draw winner' }}</span>
                            <b class="hf" style="font-size:17px">{{ $w->prize_name }}</b>
                            <span class="mu" style="font-size:13px">{{ $w->display_name ?? 'Ticket #'.$w->ticket_number }} · {{ $w->competition?->title }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="section card panel glow" style="display:grid;gap:18px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
            <div class="stack" style="--gap:8px"><span class="lab">Fair by design</span><h2 class="hf" style="font-size:24px">Every draw is verifiable</h2></div>
            <p class="mu">Before a competition goes on sale its draw is locked in with a public commitment. Winners come from drand, a public randomness beacon nobody controls, and anyone can re-run the draw from the results page.</p>
            <div class="row" style="align-self:center"><a href="{{ url('/results') }}" class="btn">See the results</a></div>
        </section>
    </div>
</x-sf.layout>
