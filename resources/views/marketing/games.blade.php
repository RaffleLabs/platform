@push('head')
    {{-- An unlisted demo link for prospective clients: kept out of search results. --}}
    <meta name="robots" content="noindex, nofollow">
    @vite(['resources/js/games-showcase.tsx'])
@endpush
<x-mk.layout title="Try our instant-win games | RaffleLabs"
    description="Play every RaffleLabs instant-win game with sample results: scratch cards, wheels, slots and more, in your own brand colour."
    :path="$path">
    <section class="s gs-page">
        <div class="w">
            <div class="gs-intro">
                <span class="pill">Demo · sample results</span>
                <h1 class="d">Try our instant-win games</h1>
                <p class="mu">Pick a game and play. Change the style and brand colour, and try a win or a no-win. This is a demo: the results are made up, and no tickets, payments or prizes are involved.</p>
            </div>
            <div id="games" class="gs-app">
                <p class="mu gs-loading" role="status">Loading the games…</p>
                <noscript><p class="mu">The games need JavaScript turned on.</p></noscript>
            </div>
        </div>
    </section>
</x-mk.layout>
