@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Winners" active="winners">
    <div class="w">
        <div class="page-head stack" style="--gap:8px"><span class="lab">Real people, real prizes</span><h1 class="hf page-title">Winners</h1></div>
        @if ($winners->isEmpty())
            <div class="card panel" style="text-align:center;padding:48px"><p class="mu">Our first winners will appear here.</p></div>
        @else
            <div class="grid-cards">
                @foreach ($winners as $w)
                    <div class="card panel stack" style="--gap:8px">
                        <span class="tag tag-tint" style="align-self:flex-start"><x-sf.icon name="trophy" :size="12" />{{ $w->kind === 'instant' ? 'Instant win' : 'Draw winner' }}</span>
                        <b class="hf" style="font-size:18px">{{ $w->prize_name }}</b>
                        <span class="mu" style="font-size:13px">{{ $w->display_name ?? 'Ticket #'.$w->ticket_number }}</span>
                        @if ($w->competition)<a class="link" style="font-size:13px" href="{{ url('/competitions/'.$w->competition->slug) }}">{{ $w->competition->title }}</a>@endif
                        <span class="mu" style="font-size:12px">{{ \App\Support\LocalTime::human($w->won_at) }}</span>
                    </div>
                @endforeach
            </div>
            <div style="margin-top:20px">{{ $winners->links() }}</div>
        @endif
    </div>
</x-sf.layout>
