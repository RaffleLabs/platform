@php
    $filter = $s['filter'];
    $list = $filter === 'all' ? $all : $all->filter(fn ($l) => in_array($filter, explode(' ', $l->kinds()), true));
    $shown = $list->take($s['limit'])->values();
    $withFilters = $s['show_filters'] && $filter === 'all' && $all->count() > 3;
@endphp
@if ($shown->isNotEmpty())
<section class="w section" @if ($withFilters) data-filter-root @endif>
    <x-sf.section-head :eyebrow="$s['eyebrow']" :heading="$s['heading']">
        @if ($list->count() > $shown->count())<a href="{{ url('/competitions') }}" class="ghost btn-sm">View all {{ $list->count() }}</a>@endif
    </x-sf.section-head>
    @if ($withFilters)
        <div class="tiles" role="tablist" aria-label="Filter competitions" data-tiles data-in>
            @foreach ($tiles as $i => $t)
                <button type="button" @class(['tile', 'on' => $i === 0]) data-filter="{{ $t['key'] }}" role="tab" aria-selected="{{ $i === 0 ? 'true' : 'false' }}">
                    <span class="tile-top"><span class="tile-ic"><x-sf.icon :name="$t['icon']" :size="15" /></span><b class="hf">{{ $t['count'] }}</b></span>
                    <span class="tile-label hf">{{ $t['label'] }}</span>
                    <span class="tile-note">
                        @if (! empty($t['countdown']))<span class="dot" style="background:var(--bad)"></span>Next <b data-countdown="{{ $t['countdown'] }}" data-format="clock" style="color:var(--bad)"></b>
                        @else{{ $t['note'] ?? '' }}@endif
                    </span>
                    <span class="tile-fan" aria-hidden="true">@foreach ($t['images'] as [$img, $l])<span>@if ($img)<img src="{{ $img }}" alt="" loading="lazy">@else<x-sf.art :listing="$l" size="sm" />@endif</span>@endforeach</span>
                </button>
            @endforeach
        </div>
        <div class="filterbar" data-filterbar hidden>
            <div class="w filterbar-row">
                <div class="filterbar-chips">
                    @foreach ($tiles as $i => $t)
                        <button type="button" @class(['on' => $i === 0]) data-filter="{{ $t['key'] }}"><x-sf.icon :name="$t['icon']" :size="13" />{{ $t['label'] }} <span>{{ $t['count'] }}</span></button>
                    @endforeach
                </div>
                <span class="filterbar-count show-md">Showing <b data-shown>{{ $shown->count() }}</b> of {{ $shown->count() }}</span>
            </div>
        </div>
    @endif
    <div class="grid-cards" data-cards>
        @foreach ($shown as $i => $l)
            <div data-in style="--d:{{ min($i % 6, 5) * 0.05 }}s" data-kinds="{{ $l->kinds() }}"><x-sf.card :listing="$l" /></div>
        @endforeach
    </div>
    <p class="mu filter-empty" data-filter-empty hidden>Nothing here right now. <button type="button" class="link" data-filter="all">Show all competitions</button></p>
</section>
@endif
