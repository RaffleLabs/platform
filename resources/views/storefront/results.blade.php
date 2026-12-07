<x-sf.layout title="Draws & results" active="results">
    <div class="w">
        <div class="page-head stack" style="--gap:8px">
            <span class="lab">Every draw, checkable</span>
            <h1 class="hf page-title">Draws &amp; results</h1>
            <p class="mu" style="max-width:640px">Each result links to its verification page, where your browser re-runs the draw from the public record: the commitment made before sales, the full entry list and the drand round.</p>
        </div>
        @forelse ($competitions as $c)
            <section class="card panel row between wrap" style="margin-bottom:12px">
                <div class="stack" style="--gap:6px">
                    <a href="{{ url('/competitions/'.$c->slug) }}" class="hf" style="font-size:17px">{{ $c->title }}</a>
                    <span class="mu" style="font-size:13px">
                        @if ($c->status() === 'drawn') Drawn {{ \App\Support\LocalTime::human($c->verity?->drawn_at) }} @elseif ($c->status() === 'void') Closed with no entries @elseif ($c->status() === 'cancelled') Cancelled, everyone refunded @elseif ($c->status() === 'carried') Moved to the next round @else Closed, drawing now @endif
                        · <span class="mono">{{ $c->verity_ref }}</span>
                    </span>
                    <div class="tickets">
                        @foreach ($winners[$c->id] ?? [] as $w)
                            <span class="ticket won">#{{ $w->ticket_number }} · {{ $w->prize_name }}</span>
                        @endforeach
                    </div>
                </div>
                <a href="{{ url('/verify/'.$c->verity_ref) }}" class="ghost"><x-sf.icon name="shield" :size="15" />Verify</a>
            </section>
        @empty
            <div class="card panel" style="text-align:center;padding:48px"><p class="mu">No draws yet.</p></div>
        @endforelse
    </div>
</x-sf.layout>
