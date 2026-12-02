@php($faqs = [
    ['What is Verity?', 'Verity is RaffleLabs’ draw engine. It picks winners for every competition on our sites in a way anyone can check afterwards.'],
    ['How does a verifiable draw work?', 'Before a competition goes on sale, Verity publishes a commitment to a secret seed. When entries close, the list of entries is frozen and the winner is drawn from a future round of drand, a public randomness beacon run by independent organisations. Once drawn, the seed is revealed so anyone can re-run the draw.'],
    ['Can the operator pick the winner?', 'No. The operator can’t know the drand round in advance, and the seed was fixed before any ticket was sold, so the result can’t be steered.'],
    ['How do instant wins stay fair?', 'Which ticket numbers win is fixed and committed to before sales open. Playing a game only reveals the outcome already set.'],
    ['How can a player check a draw?', 'Every drawn competition has a verification page. It downloads the public record and re-runs every check in the player’s own browser.'],
])
<x-mk.layout title="Verifiable Prize Draws with Verity | RaffleLabs"
    description="How Verity draws prize competition winners from a public random beacon, with the draw locked in before sales and checkable by anyone afterwards."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Verifiable draws', '/verity/']]">
    <x-mk.page-hero eyebrow="Verity" title="Verifiable prize draws"
        lead="Every competition on a RaffleLabs site is drawn by Verity. The draw is locked in before tickets go on sale, the winner comes from public randomness nobody controls, and anyone can check the result." />
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Fair you can prove, in three steps</h2></div>
            <div class="g3">
                <div class="cd pad tile"><span class="num d">01</span><h3>Committed before sales</h3><p class="mu">A secret seed is chosen and its fingerprint published before the first ticket is sold, along with any instant-win table.</p></div>
                <div class="cd pad tile"><span class="num d">02</span><h3>Drawn from drand</h3><p class="mu">When entries close, the entry list is frozen and the winner comes from the next round of drand, a public random beacon signed by independent organisations.</p></div>
                <div class="cd pad tile"><span class="num d">03</span><h3>Checked by anyone</h3><p class="mu">The seed is revealed and the full record published. A player’s browser re-runs the draw and every check itself.</p></div>
            </div>
        </div>
    </section>
    <section class="s">
        <div class="w g2">
            <div class="cd pad"><h2 class="d" style="font-size:24px">For players</h2><p class="mu" style="margin-top:8px">A verification page on every drawn competition, a personal entry code to find your tickets in the public list, and nothing personal ever published.</p></div>
            <div class="cd pad"><h2 class="d" style="font-size:24px">For operators</h2><p class="mu" style="margin-top:8px">Live draws on stream with a countdown to the round, automatic draws at close, and redraws for unclaimed prizes that are just as checkable.</p></div>
        </div>
    </section>
    <x-mk.reading path="/verity/" />
    <x-mk.faq :faqs="$faqs" :open="0" />
    <x-mk.cta title="Run competitions your players can trust" text="Every RaffleLabs site, done for you or pay monthly, draws with Verity." />
</x-mk.layout>
