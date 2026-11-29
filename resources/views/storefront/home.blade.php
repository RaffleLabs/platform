<x-sf.layout active="home">
    @if ($all->isEmpty() && $recentWinners->isEmpty())
        <section class="w empty-home" data-in>
            <h1 class="hf page-title">{{ $operator->name }}</h1>
            <p class="mu">New competitions are on their way. Check back soon.</p>
        </section>
    @endif
    @foreach ($theme->sections() as $section)
        @continue(! $section['enabled'])
        <div class="hs hs-{{ $section['type'] }}" id="sec-{{ $section['id'] }}" data-section="{{ $section['id'] }}">
            @include('storefront.sections.'.$section['type'], ['s' => $section['settings'], 'sid' => $section['id']])
        </div>
    @endforeach
</x-sf.layout>
