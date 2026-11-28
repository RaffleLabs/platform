@php($faqs = [
    ['Can I move my competition site from RaffleX to RaffleLabs?', 'Yes. We plan the move around your live competitions, so nothing is cut off mid-draw, and bring your customers across where we can.'],
    ['Do I have to wait for my current competitions to finish?', 'No. Competitions already on sale can finish where they are while new ones launch on your RaffleLabs site.'],
    ['Will I keep my domain?', 'Yes. We point your domain at your new site when you’re ready to switch.'],
    ['Can I move onto the pay-monthly platform rather than a done-for-you build?', 'Yes. Choose the platform if you’d rather run the site yourself, or a done-for-you package if you’d like us to build and look after it.'],
])
<x-mk.layout title="Move from RaffleX to RaffleLabs | Competition Website Migration"
    description="Moving your prize competition site from RaffleX? How a migration to RaffleLabs works: your domain, live competitions and customers, done for you or pay monthly."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Move from RaffleX', '/migrate-from-rafflex/']]">
    <x-mk.page-hero eyebrow="Migration" title="Move from RaffleX"
        lead="Thinking of moving your competition site? We plan the switch around your live competitions, your customers and your domain, so your players barely notice." >
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a live demo</a><a href="/contact/" class="btn btn-lg">Ask about migrating</a></div>
    </x-mk.page-hero>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">How the move works</h2></div>
            <div class="g4">
                @foreach ([['Review', 'We look at your current site, competitions and customer list.'], ['Build', 'Your new site is built and tested on a preview address.'], ['Overlap', 'Live competitions finish where they are; new ones launch on RaffleLabs.'], ['Switch', 'We point your domain at the new site and you’re moved.']] as $i => [$t, $d])
                    <div class="cd pad tile"><span class="num d">0{{ $i + 1 }}</span><h3>{{ $t }}</h3><p class="mu">{{ $d }}</p></div>
                @endforeach
            </div>
        </div>
    </section>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">What you get on RaffleLabs</h2></div>
            <div class="g3">
                @foreach ([['Verifiable draws', 'Every draw checkable by your players.', '/verity/'], ['Instant-win mini games', 'Eight branded ways to reveal a win.', '/mini-games/'], ['Done for you or pay monthly', 'A one-off build we host, or run it yourself monthly.', '/pricing/']] as [$t, $d, $href])
                    <a href="{{ $href }}" class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></a>
                @endforeach
            </div>
        </div>
    </section>
    <x-mk.faq :faqs="$faqs" :open="0" />
    <x-mk.cta />
</x-mk.layout>
