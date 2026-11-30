<x-sf.layout title="Competitions" active="competitions">
    <div class="w">
        <div class="page-head stack" style="--gap:16px" data-in>
            <span class="lab">{{ $listings->count() }} live now</span>
            <h1 class="hf page-title">All competitions</h1>
            <div class="row between wrap" style="--gap:12px">
                <nav class="chips" aria-label="Filter competitions">
                    <a href="{{ url('/competitions') }}" @class(['chip', 'on' => $category === '' && ! $instant])>All</a>
                    <a href="{{ url('/competitions?instant=1') }}" @class(['chip', 'on' => $instant])><x-sf.icon name="bolt" :size="13" />Instant wins</a>
                    @foreach ($categories as $cat)
                        <a href="{{ url('/competitions?category='.$cat->slug) }}" @class(['chip', 'on' => $category === $cat->slug])>{{ $cat->name }}</a>
                    @endforeach
                </nav>
                @if ($listings->count() > 3)
                    <label class="search">
                        <x-sf.icon name="search" :size="15" />
                        <span class="sr-only">Search prizes</span>
                        <input type="search" placeholder="Search prizes" data-search>
                    </label>
                @endif
            </div>
        </div>
        @if ($listings->isEmpty())
            <div class="card panel" style="text-align:center;padding:48px">
                <p class="mu">Nothing here right now. New competitions launch all the time.</p>
                <a href="{{ url('/competitions') }}" class="link" style="display:inline-block;margin-top:10px">See all competitions</a>
            </div>
        @else
            <div class="grid-cards" data-search-list>
                @foreach ($listings as $i => $l)
                    <div data-in style="--d:{{ min($i, 7) * 0.05 }}s" data-search-text="{{ \Illuminate\Support\Str::lower($l->competition->title.' '.($l->topPrize()?->name ?? '')) }}"><x-sf.card :listing="$l" :level="2" /></div>
                @endforeach
            </div>
            <p class="mu" style="text-align:center;padding:40px 0" data-search-empty hidden>No competitions match that search.</p>
        @endif
    </div>
</x-sf.layout>
