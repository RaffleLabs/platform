@php($slideList = $slides($s['source'], $s['limit']))
@php($full = ($s['style'] ?? 'full') === 'full')
@if ($slideList->isNotEmpty())
<section @class(['hero-wrap', 'w' => ! $full, 'is-full' => $full]) aria-roledescription="carousel" aria-label="Featured competitions">
    <div class="hero-slider" data-slider @if ($s['autoplay']) data-autoplay="6500" @endif>
        @if ($full && ! empty($s['video']))
            <video class="hero-video" src="{{ $s['video'] }}" autoplay muted loop playsinline preload="metadata" aria-hidden="true"></video>
        @endif
        <div class="hero-track" data-slider-track>
            @foreach ($slideList as $i => $l)
                @php($c = $l->competition)
                @php($words = preg_split('/\s+/', trim($c->title)))
                @php($hot = $theme->get('selling_fast') && app(\App\Storefront\StorefrontStats::class)->isSellingFast($c->id, (int) $c->max_tickets))
                <article class="hero-slide" aria-roledescription="slide" aria-label="{{ $i + 1 }} of {{ $slideList->count() }}">
                    <div class="hero-bg" aria-hidden="true">@if ($l->image() && ! ($full && ! empty($s['video'])))<img src="{{ $l->image() }}" alt="" @if ($i > 0) loading="lazy" @endif>@endif</div>
                    <div class="hero-inner @if ($full) w @endif">
                        <div class="hero-copy">
                            <div class="row wrap" style="--gap:6px">
                                @if ($c->is_featured)<span class="cc-badge is-brand"><x-sf.icon name="star" :size="11" />Featured</span>@endif
                                @if ($hot)<span class="cc-badge is-hot"><x-sf.icon name="flame" :size="11" />Selling fast</span>@endif
                                @if ($l->instantWinCount())<span class="cc-badge is-dark"><x-sf.icon name="bolt" :size="11" />{{ number_format($l->instantWinCount()) }} instant wins</span>@endif
                                @if ($c->draw_mode === 'live')<span class="cc-badge is-dark"><span class="dot live"></span>Live draw</span>@endif
                            </div>
                            <h2 class="hf hero-title">@if (count($words) > 1){{ implode(' ', array_slice($words, 0, -1)) }} <span class="bc">{{ end($words) }}</span>@else{{ $c->title }}@endif</h2>
                            @if ($c->subtitle)<p class="hero-sub">{{ $c->subtitle }}</p>@endif
                            @if ($full && ($s['countdown'] ?? true) && $l->closesIso())
                                <div class="countdown hero-count" data-countdown="{{ $l->closesIso() }}" role="timer" aria-label="Time left to enter">
                                    @foreach (['d' => 'Days', 'h' => 'Hours', 'm' => 'Mins', 's' => 'Secs'] as $u => $label)
                                        <div><b class="hf" data-unit="{{ $u }}">00</b><span>{{ $label }}</span></div>
                                    @endforeach
                                </div>
                            @endif
                            <div class="hero-facts">
                                <span><b class="hf bc">{{ $l->price() }}</b> per entry</span>
                                @if ($l->closesIso() && ! ($full && ($s['countdown'] ?? true)))<span><x-sf.icon name="clock" :size="14" /><b data-countdown="{{ $l->closesIso() }}" data-format="long">{{ $l->drawLabel() }}</b></span>@endif
                                <span><x-sf.icon name="trophy" :size="14" />Draw {{ $l->drawLabel() }}</span>
                            </div>
                            <div class="row wrap" style="--gap:12px">
                                <a href="{{ $l->url() }}" class="btn btn-lg btn-shine btn-pulse">Enter now <x-sf.icon name="star" :size="14" /></a>
                                <span class="hero-sold"><span class="bar"><i data-fill style="width:{{ max($l->soldPercent(), 1) }}%"></i></span>{{ $l->soldPercent() }}% sold</span>
                            </div>
                        </div>
                        <a href="{{ $l->url() }}" class="hero-art" tabindex="-1" aria-hidden="true">
                            @if ($l->image())<img src="{{ $l->image() }}" alt="" @if ($i > 0) loading="lazy" @endif>@else<x-sf.art :listing="$l" size="lg" />@endif
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
        @if ($slideList->count() > 1)
            <button type="button" class="hero-nav is-prev show-md" data-slider-prev aria-label="Previous"><x-sf.icon name="chevron-left" :size="20" /></button>
            <button type="button" class="hero-nav is-next show-md" data-slider-next aria-label="Next"><x-sf.icon name="chevron-right" :size="20" /></button>
            <div class="hero-dots" data-slider-dots>
                @foreach ($slideList as $i => $l)<button type="button" @class(['on' => $i === 0]) aria-label="Slide {{ $i + 1 }}"><i></i></button>@endforeach
            </div>
        @endif
    </div>
</section>
@endif
