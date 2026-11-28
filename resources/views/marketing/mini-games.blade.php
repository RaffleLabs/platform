<x-mk.layout title="Instant Win Mini Games for Prize Competition Sites | RaffleLabs"
    description="Eight instant win mini games for prize competition sites: Scratch Card, Slots, Plinko, Spin the Wheel and more. Branded, mobile-first, fair by design."
    :path="$path" :breadcrumbs="[['Mini Games', '/mini-games/']]">
    <x-mk.page-hero eyebrow="Instant win mini games" title="Turn every instant win into a game"
        lead="Eight mini games, styled to your brand, built for mobile and fair by design.">
        <ul style="display:grid;gap:8px;margin-top:20px" class="mu">
            <li class="check">Offer all eight games, or a selection</li>
            <li class="check">Results are settled at checkout, before the game starts</li>
            <li class="check">Your colours and logo on every reveal</li>
            <li class="check">Bespoke games available</li>
        </ul>
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a live demo</a><a href="#mini-games" class="btn btn-lg">See all 8 games</a></div>
    </x-mk.page-hero>

    <section class="s" id="mini-games" style="scroll-margin-top:70px">
        <div class="w">
            <div class="sh"><h2 class="d">Eight ways to reveal an instant win</h2></div>
            <div class="g4">@foreach ($content->get('games') as [$id, $name, $desc])<div id="{{ $id }}" class="cd pad tile" style="scroll-margin-top:90px"><div class="shot" style="aspect-ratio:16/10;font-size:16px">{{ $name }}</div><h3>{{ $name }}</h3><p class="mu">{{ $desc }}</p></div>@endforeach</div>
            <div class="cd pad" style="margin-top:16px"><h3 style="font-size:17px;font-weight:700">Want a game that’s all yours?</h3><p class="mu" style="margin-top:6px">We design custom games around your competitions and your audience. Book a demo and we’ll send you a private link to try every game.</p></div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">Fair by design</span><h2 class="d">All the fun of the reveal, none of the doubt</h2></div>
            <div class="g4">
                @foreach ([['Decided at checkout', 'Results are settled when the entry is paid for, so nothing a player does in the game changes the outcome.'], ['No near-miss teasing', 'No near-miss slot spins, and no unwon prize amounts dangled on the wheel.'], ['Styled to your brand', 'Your colours and logo on every game.'], ['Built for every player', 'Phone-first, keyboard-playable, with a one-tap reveal option.']] as [$t, $d])
                    <div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>
                @endforeach
            </div>
        </div>
    </section>

    <x-mk.cta title="See every mini game in action" text="Book a live demo to walk through the games, and we’ll send you a private link to play them yourself." />
</x-mk.layout>
