<x-sf.layout title="Competitions" active="competitions">
    <div class="w">
        <div class="page-head stack" style="--gap:16px">
            <h1 class="hf page-title">Competitions</h1>
            <nav class="seg" aria-label="Filter competitions">
                <a href="{{ url('/competitions') }}" @class(['on' => $category === '' && ! $instant])>All</a>
                <a href="{{ url('/competitions?instant=1') }}" @class(['on' => $instant])><x-sf.icon name="bolt" :size="13" />Instant wins</a>
                @foreach ($categories as $cat)
                    <a href="{{ url('/competitions?category='.$cat->slug) }}" @class(['on' => $category === $cat->slug])>{{ $cat->name }}</a>
                @endforeach
            </nav>
        </div>
        @if ($listings->isEmpty())
            <div class="card panel" style="text-align:center;padding:48px">
                <p class="mu">Nothing here right now. New competitions launch all the time.</p>
                <a href="{{ url('/competitions') }}" class="link" style="display:inline-block;margin-top:10px">See all competitions</a>
            </div>
        @else
            <div class="grid-cards">@foreach ($listings as $l)<x-sf.card :listing="$l" />@endforeach</div>
        @endif
    </div>
</x-sf.layout>
