@php($games = $content->get('games'))
@php($n = ucfirst(\Illuminate\Support\Number::spell(count($games))))
<x-mk.layout title="Instant Win Mini Games for Prize Competition Sites | RaffleLabs"
    description="{{ $n }} instant-win mini games for prize competition websites - scratch cards, slots, Plinko, spin the wheel and more. Styled to your brand, built for mobile, and fair by design."
    :path="$path" :breadcrumbs="[['Mini Games', '/mini-games/']]">
    {{-- Wording kept from the live rafflelabs.co.uk/mini-games/ (Dec 2026), which ranks for it; the game count is today's. --}}
    <x-mk.page-hero eyebrow="Instant win mini games" title="Turn every instant win into a game"
        lead="Players don’t just find out if they’ve won - they scratch, spin, pop and drop their way to the result. {{ $n }} mini games, styled to your brand, built for mobile and fair by design.">
        <ul class="hero-points mu">
            <li class="check">{{ $n }} games ready to go, or offer a few</li>
            <li class="check">Results settled at checkout, every time</li>
            <li class="check">Your colours and logo on every reveal</li>
            <li class="check">Bespoke games designed around your brand</li>
        </ul>
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a live demo</a><a href="/games/" class="btn btn-lg">Open the game studio</a><a href="#mini-games" class="btn btn-lg">See all {{ count($games) }} games</a></div>
    </x-mk.page-hero>

    <section class="s" id="mini-games" style="scroll-margin-top:70px">
        <div class="w">
            <div class="sh"><h2 class="d">{{ $n }} ways to reveal an instant win</h2><p class="mu">Pick the reveal that suits your site, or offer a few. Every one is fair by design: the result is decided and credited at checkout, and the game simply plays it back. Each clip is the real game playing three sample tickets through to the result. Tap any game to play it.</p></div>
            <div class="g3 no-rail games-grid">@foreach ($games as [$id, $name, $desc])<a href="/games/#{{ $id }}" id="{{ $id }}" class="cd pad tile game-tile" style="scroll-margin-top:90px"><x-mk.game :id="$id" :name="$name" /><h3>{{ $name }}</h3><p class="mu">{{ $desc }}</p><span class="link game-play">Play it →</span></a>@endforeach</div>
            <div class="cd pad" style="margin-top:16px"><h3 style="margin-top:0">Classic</h3><p class="mu" style="margin-top:6px">Prefer no game at all? The classic reveal shows each ticket’s result as a simple tile. Quick, clear and perfect for big bundles.</p></div>
            <div class="cd pad" style="margin-top:16px"><h3 style="font-size:17px;font-weight:700">Want a game that’s all yours?</h3><p class="mu" style="margin-top:6px">We design and build bespoke mini games around your competitions and your business - from a reveal themed on your prizes to a brand-new game your players won’t find anywhere else.</p><p class="mu" style="margin-top:6px">Want to play them yourself? Open the <a class="link" href="/games/">game studio</a>, or book a live demo and we’ll send you a private link to try every game.</p><p style="margin-top:12px"><a class="btn btn-lime" href="/book-a-demo/">Book a live demo</a></p></div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">Fair by design</span><h2 class="d">All the fun of the reveal, none of the doubt</h2><p class="mu">Mini games make instant wins more exciting without changing how they work. Here’s what every one of them has in common.</p></div>
            <div class="g4">
                @foreach ([
                    ['Decided at checkout', 'Every result is settled and credited the moment the entry is paid for. The game simply plays it back, so nothing a player taps, scratches or aims can change the outcome.'],
                    ['No near-miss teasing', 'Losing slot spins never land two of a kind, and the wheel never shows prize amounts nobody has won. Players get the fun of the reveal without being strung along.'],
                    ['Styled to your brand', 'Your colours and your logo on every game, so the reveal feels like part of your site - not a bolt-on from somewhere else.'],
                    ['Built for every player', 'Made for phones first, playable with a keyboard, and every game has a one-tap reveal for anyone who just wants the result.'],
                ] as [$t, $d])
                    <div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>
                @endforeach
            </div>
        </div>
    </section>

    <x-mk.testimonials title="What our clients say" />
    <x-mk.reading path="/mini-games/" />
    <x-mk.cta title="See every mini game in action" text="Book a live demo and we’ll walk you through the games, show you how they’re styled to your brand, and send you a private link to play them all." />
</x-mk.layout>
