@php($feed = \App\Storefront\Activity::recent($operator->id, 16))
@if (count($feed) > 0)
<section class="w section">
    <x-sf.section-head :eyebrow="$s['eyebrow']" :heading="$s['heading']">
        <span class="live-pill"><span class="dot live"></span>Live</span>
    </x-sf.section-head>
    <div class="feed" data-feed="{{ url('/activity') }}" data-in>
        <div class="feed-track">
            @foreach ([0, 1] as $copy)
                @foreach ($feed as $a)
                    <a href="{{ $a['url'] }}" @class(['feed-item', 'is-win' => $a['kind'] === 'win']) @if ($copy) aria-hidden="true" tabindex="-1" @endif>
                        <span class="feed-ic">@if ($a['kind'] === 'win')<x-sf.icon name="trophy" :size="16" />@else<x-sf.icon name="ticket" :size="16" />@endif</span>
                        <span class="feed-copy">
                            @if ($a['kind'] === 'win')
                                <b>{{ $a['name'] }}</b> won <b class="bc">{{ $a['prize'] }}</b>
                            @else
                                <b>{{ $a['name'] }}</b> entered with {{ $a['quantity'] }} {{ $a['quantity'] === 1 ? 'ticket' : 'tickets' }}
                            @endif
                            <span class="mu">{{ $a['title'] }} · <span data-ago="{{ $a['at'] }}">{{ \Carbon\CarbonInterval::seconds($a['ago'])->cascade()->forHumans(['parts' => 1, 'short' => true]) }} ago</span></span>
                        </span>
                    </a>
                @endforeach
            @endforeach
        </div>
    </div>
</section>
@endif
