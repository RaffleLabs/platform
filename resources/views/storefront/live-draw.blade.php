<x-sf.layout :title="'Live draw: '.$competition->title" active="results">
    <div class="w">
        <div class="page-head stack" style="--gap:8px;text-align:center;align-items:center">
            <span class="tag tag-tint"><span class="dot live"></span>Live draw</span>
            <h1 class="hf page-title">{{ $competition->title }}</h1>
        </div>
        <section class="card glow draw-stage" data-live-draw="{{ url('/draws/'.$ref.'/status') }}" data-max="{{ $competition->max_tickets }}" aria-live="polite">
            <div class="hf bc draw-number" data-draw-number>?</div>
            <p class="mu" style="margin-top:14px;font-size:16px" data-draw-caption>
                @if (in_array($competition->status(), ['live', 'sold_out'])) The draw starts when entries close. Stay on this page. @else Waiting for the draw… @endif
            </p>
            <ul class="tickets" style="justify-content:center;margin-top:18px" data-draw-winners></ul>
        </section>
        <p class="mu" style="text-align:center;margin-top:16px;font-size:13px">The number is only shown once the draw is made from the committed drand round. <a class="link" href="{{ url('/verify/'.$ref) }}">Verify this draw</a></p>
    </div>
</x-sf.layout>
