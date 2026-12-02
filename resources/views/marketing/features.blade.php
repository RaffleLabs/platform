@php($faqs = $content->get('faqs'))
<x-mk.layout title="Raffle & Prize Competition Website Features | RaffleLabs"
    description="Raffle website features: instant wins, player wallets and site credit, secure payments, admin, analytics, verified draws and play-safe limits."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Features', '/features/']]">
    <x-mk.page-hero eyebrow="Features" title="Everything your prize competition website needs, built in"
        lead="Every RaffleLabs build ships with the core competition features: instant wins, player wallets, payments, analytics and responsible-play controls.">
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a live demo</a><a href="/pricing/" class="btn btn-lg">See pricing</a></div>
    </x-mk.page-hero>

    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Our raffle website builds</h2></div>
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
            <div class="sh"><h2 class="d">Make every instant win a game</h2><p class="mu">{{ count($content->get('games')) }} mini games, styled to your brand and built for mobile. <a class="link" href="/games/">Play them in the game studio</a>.</p></div>
            <div class="g4">@foreach (array_slice($content->get('games'), 0, 4) as [$id, $name, $desc])<a href="/mini-games/#{{ $id }}" class="cd pad tile"><h3 style="margin-top:0">{{ $name }}</h3><p class="mu">{{ $desc }}</p></a>@endforeach</div>
            <div class="cd pad" style="margin-top:16px"><h3 style="font-size:17px;font-weight:700">Want a game that’s all yours?</h3><p class="mu" style="margin-top:6px">We design bespoke games around your competitions. <a class="link" href="/contact/">Talk to us</a></p></div>
        </div>
    </section>

    <section class="s" id="hosting-support" style="scroll-margin-top:70px">
        <div class="w">
            <div class="sh"><h2 class="d">We can host and look after your platform</h2></div>
            <div class="g3">@foreach ($content->get('hosting') as [$t, $d])<div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>@endforeach</div>
        </div>
    </section>

    <x-mk.testimonials :only="['vaultnine']" title="Instant wins, site credit and an admin that’s easy to use" />
    <x-mk.reading path="/features/" />
    <x-mk.faq :faqs="$faqs" />
    <x-mk.cta />
</x-mk.layout>
