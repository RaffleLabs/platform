<x-sf.layout :title="'Live draw: '.$competition->title" active="results">
    @php($drawn = $competition->status() === 'drawn')
    <div class="w">
        <div class="page-head stack" style="--gap:8px;text-align:center;align-items:center">
            <span class="tag tag-tint"><span class="dot live"></span>{{ $drawn ? 'Draw result' : 'Live draw' }}</span>
            <h1 class="hf page-title">{{ $competition->title }}</h1>
        </div>
        <section class="card glow draw-stage" data-live-draw="{{ url('/draws/'.$ref.'/status') }}" data-max="{{ $competition->max_tickets }}" data-drawn="{{ $drawn ? 1 : 0 }}" aria-live="polite">
            <span class="draw-rays" aria-hidden="true"></span>
            <div class="hf draw-reel" data-draw-reel><span class="digit">?</span></div>
            <p class="draw-caption" data-draw-caption>
                @if (in_array($competition->status(), ['live', 'sold_out'])) The draw starts when entries close. Stay on this page. @else Waiting for the draw… @endif
            </p>
            <ul class="tickets" style="justify-content:center;margin-top:18px" data-draw-winners></ul>
            <div class="row" style="--gap:10px;justify-content:center;margin-top:18px">
                <button type="button" class="ghost" data-draw-share hidden><x-sf.icon name="share" :size="14" />Share the result</button>
                <a class="ghost" href="{{ url('/verify/'.$ref) }}"><x-sf.icon name="shield" :size="14" />Verify this draw</a>
            </div>
        </section>
        <p class="mu" style="text-align:center;margin-top:16px;font-size:13px">The number is only shown once the draw is made from the committed drand round. The spinning numbers are just for fun: the winner comes from the draw.</p>
    </div>
</x-sf.layout>
