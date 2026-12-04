@php($faqs = $content->get('faqs'))
@php($games = $content->get('games'))
<x-mk.layout title="Raffle & Prize Competition Website Features | RaffleLabs"
    description="Every RaffleLabs build includes instant wins, player wallets, site credit, secure payments, built-in analytics and responsible-play limits as standard."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Features', '/features/']]">
    {{-- Wording kept from the live rafflelabs.co.uk/features/ (Dec 2026), which ranks for it. --}}
    <x-mk.page-hero eyebrow="Features" title="Everything your prize competition needs, built in"
        lead="Every RaffleLabs build ships with the features modern competition businesses rely on - from instant wins and player wallets to secure payments, analytics, and responsible-play controls.">
        <ul class="hero-points mu">
            <li class="check">Built specifically to scale with your draws</li>
            <li class="check">Instant wins and site credit as standard</li>
            <li class="check">Secure, compliant payment gateway</li>
            <li class="check">Easy-to-use admin with built-in analytics</li>
        </ul>
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a live demo</a><a href="/pricing/" class="btn btn-lg">See pricing</a></div>
    </x-mk.page-hero>

    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Our Raffle Website Builds</h2><p class="mu">Our builds come loaded with the latest in prize competition development, from live draws and secure payments to responsible-play settings - with instant wins and site credit from Growth upwards.</p></div>
            <div class="g4 no-rail">@foreach ($content->get('features') as [$id, $t, $d])<div id="{{ $id }}" class="cd pad tile" style="scroll-margin-top:90px"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>@endforeach</div>
        </div>
    </section>

    <section class="s" id="draws">
        <div class="w">
            <div class="band">
                <div><span class="pill">Verified draws</span><h2 class="d">Every draw can be checked by your players</h2><p class="mu" style="margin-top:8px">Draws run on Verity: locked in before a ticket is sold, drawn from a public random beacon, and re-checkable by anyone in their browser.</p></div>
                <a href="/verity/" class="btn btn-lg">How Verity works</a>
            </div>
        </div>
    </section>

    <section class="s" id="mini-games">
        <div class="w">
            <div class="sh"><h2 class="d">Make every instant win a game</h2><p class="mu">Players don’t just find out if they’ve won - they scratch, spin, pop and drop their way to the result. {{ ucfirst(\Illuminate\Support\Number::spell(count($games))) }} mini games, styled to your brand and built for mobile. <a class="link" href="/games/">Play them in the game studio</a>.</p></div>
            <div class="g4">@foreach (array_slice($games, 0, 4) as [$id, $name, $desc])<a href="/mini-games/#{{ $id }}" class="cd pad tile"><h3 style="margin-top:0">{{ $name }}</h3><p class="mu">{{ $desc }}</p></a>@endforeach</div>
            <div class="cd pad" style="margin-top:16px"><h3 style="font-size:17px;font-weight:700">Want a game that’s all yours?</h3><p class="mu" style="margin-top:6px">We design and build bespoke mini games around your competitions and your business - from a reveal themed on your prizes to a brand-new game your players won’t find anywhere else.</p><p style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px"><a class="btn btn-lime" href="/book-a-demo/">Book a live demo</a><a class="btn" href="/mini-games/">See all {{ count($games) }} games</a></p></div>
        </div>
    </section>

    <section class="s" id="hosting-support" style="scroll-margin-top:70px">
        <div class="w">
            <div class="sh"><h2 class="d">We can host and look after your platform</h2><p class="mu">Go live with confidence and stay there. Our optional hosting and support keeps your competition platform fast, secure, and running smoothly - so you can focus on running draws.</p></div>
            <div class="g3">@foreach ($content->get('hosting') as [$t, $d])<div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>@endforeach</div>
        </div>
    </section>

    <x-mk.testimonials title="Instant wins, site credit and an admin that’s easy to use" />
    <x-mk.reading path="/features/" />
    <x-mk.faq :faqs="$faqs" />
    <x-mk.cta title="Looking to get started? Wanting to migrate from your existing setup?" text="Whether you’re launching a brand-new competition business or moving on from an existing platform, our team will get you set up and running with confidence." />
</x-mk.layout>
