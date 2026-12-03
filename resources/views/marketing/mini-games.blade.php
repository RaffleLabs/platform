<x-mk.layout title="Instant Win Mini Games for Prize Competition Sites | RaffleLabs"
    description="{{ count($content->get('games')) }} instant win mini games for prize competition sites: Scratch Card, Slots, Plinko, Spin the Wheel, Claw Machine and more. Watch each one played, then try them in the game studio."
    :path="$path" :breadcrumbs="[['Mini Games', '/mini-games/']]">
    <x-mk.page-hero eyebrow="Instant win mini games" title="Turn every instant win into a game"
        lead="{{ count($content->get('games')) }} mini games, styled to your brand, built for mobile and fair by design. Watch each one below, then play them yourself in the game studio.">
        <ul style="display:grid;gap:8px;margin-top:20px" class="mu">
            <li class="check">Offer every game, or a selection</li>
            <li class="check">Results are settled at checkout, before the game starts</li>
            <li class="check">Your colours and logo on every reveal</li>
            <li class="check">Bespoke games available</li>
        </ul>
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="/games/" class="btn btn-lime btn-lg">Open the game studio</a><a href="/book-a-demo/" class="btn btn-lg">Book a live demo</a></div>
    </x-mk.page-hero>

    <section class="s" id="mini-games" style="scroll-margin-top:70px">
        <div class="w">
            <div class="sh"><h2 class="d">{{ count($content->get('games')) }} ways to reveal an instant win</h2><p class="mu">Each clip is the real game playing three sample tickets through to the result. Tap any game to play it.</p></div>
            <div class="g3 no-rail games-grid">@foreach ($content->get('games') as [$id, $name, $desc])<a href="/games/#{{ $id }}" id="{{ $id }}" class="cd pad tile game-tile" style="scroll-margin-top:90px"><x-mk.game :id="$id" :name="$name" /><h3>{{ $name }}</h3><p class="mu">{{ $desc }}</p><span class="link game-play">Play it →</span></a>@endforeach</div>
            <div class="cd pad" style="margin-top:16px"><h3 style="font-size:17px;font-weight:700">Want a game that’s all yours?</h3><p class="mu" style="margin-top:6px">We design custom games around your competitions and your audience. Book a demo and we’ll talk through what it could look like.</p></div>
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

    <x-mk.reading path="/mini-games/" />
    <x-mk.cta title="See every mini game on your own site" text="Book a live demo and we’ll show you the games in your brand, alongside the rest of the platform." />
</x-mk.layout>
