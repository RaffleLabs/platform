@php($soonList = $all->filter(fn ($l) => $l->isOnSale() && $l->closesIso())->sortBy(fn ($l) => $l->closesIso())->take($s['limit'])->values())
@if ($soonList->count() > 1)
<section class="w section">
    <x-sf.section-head :eyebrow="$s['eyebrow']" :heading="$s['heading']"><a href="{{ url('/competitions') }}" class="ghost btn-sm">See all</a></x-sf.section-head>
    <div class="rail" data-in>
        @foreach ($soonList as $l)<div class="rail-item"><x-sf.card :listing="$l" /></div>@endforeach
    </div>
</section>
@endif
