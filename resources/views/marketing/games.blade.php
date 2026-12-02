@push('head')
    @vite(['resources/js/games-showcase.tsx'])
@endpush
{{-- The game studio: every instant-win game, playable with sample results. Public and in the sitemap. --}}
<x-mk.layout title="Instant-Win Game Studio: Play Every Game | RaffleLabs"
    description="Play every RaffleLabs instant-win game with sample results: scratch cards, wheels, slots, Plinko, Claw Machine and more, in your own brand colour."
    :path="$path" :breadcrumbs="[['Game studio', '/games/']]">
    <section class="s gs-page">
        <div class="w">
            <div class="gs-intro">
                <span class="pill">Game studio · sample results</span>
                <h1 class="d">Try our instant-win games</h1>
                <p class="mu">Pick a game and play. Change the style and brand colour, and try a win or a no-win. Every game comes with every RaffleLabs site. This is a demo: the results are made up, and no tickets, payments or prizes are involved.</p>
            </div>
            <div id="games" class="gs-app">
                <p class="mu gs-loading" role="status">Loading the games…</p>
                <noscript><p class="mu">The games need JavaScript turned on.</p></noscript>
            </div>
            <p class="mu gs-more">Want to see a game before you play? <a class="link" href="/mini-games/">Watch every game played through</a>, or <a class="link" href="/book-a-demo/">book a live demo</a> to see them on a site in your brand.</p>
        </div>
    </section>
</x-mk.layout>
