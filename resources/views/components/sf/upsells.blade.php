@props(['listings', 'place', 'headline' => 'Fancy another go?'])
@if ($listings->isNotEmpty())
    <section class="upsells card panel" aria-label="{{ $headline }}">
        <h2 class="hf upsells-title">{{ $headline }}</h2>
        <ul class="upsells-list">
            @foreach ($listings as $listing)
                @php($c = $listing->competition)
                <li class="upsell">
                    <a href="{{ $listing->url() }}" class="thumb">@if ($listing->image())<img src="{{ $listing->image() }}" alt="" loading="lazy">@else<x-sf.art :listing="$listing" size="sm" />@endif</a>
                    <div class="upsell-text">
                        <a href="{{ $listing->url() }}" class="hf upsell-name">{{ $c->title }}</a>
                        <span class="mu">{{ $listing->price() }} · ends {{ \Illuminate\Support\Str::lower($listing->drawLabel()) }}</span>
                    </div>
                    <form method="POST" action="{{ url('/basket') }}">
                        @csrf
                        <input type="hidden" name="competition" value="{{ $c->id }}">
                        <input type="hidden" name="quantity" value="1">
                        <input type="hidden" name="via" value="{{ $place }}">
                        <button class="ghost upsell-add" aria-label="Add a ticket for {{ $c->title }}"><x-sf.icon name="plus" :size="14" />Add</button>
                    </form>
                </li>
            @endforeach
        </ul>
    </section>
@endif
