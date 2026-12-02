@php($faqs = [
    ['Do I need any experience running competitions?', 'No. We guide you through everything, from the first consultation to payments and launch.'],
    ['Who owns the website?', 'You do. It’s your business and your brand, and you can sell it if you ever want to.'],
    ['Will the site cope when I post to my followers?', 'Yes. Our sites are lightweight and built for sudden spikes, without the big servers a WooCommerce setup would need.'],
    ['How quickly can I launch?', 'It depends how much you want customised. Callum Abroad’s site was live within a week; you’ll get a timeline at your consultation.'],
    ['Can I advertise my competitions on Instagram and Facebook?', 'Yes, once you have Meta’s RMG approval, and we can get you licensed.'],
    ['Can you build a game around my content?', 'Yes. Use our mini games styled to your brand, or have a custom game built for your audience.'],
    ['What does it cost?', 'Everything’s on the pricing page: one monthly price for the platform, and a choice of how your site is set up. Book a call and we’ll help you pick.'],
    ['What happens after launch?', 'We stay on hand for admin questions, new competition formats and growing your site.'],
])
<x-mk.layout title="Prize Competition Websites for Influencers | RaffleLabs"
    description="Competition websites for influencers: turn your following into a prize competition business, fully managed, with custom mini games. Live in about a week."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['For Influencers', '/influencers/']]">
    <x-mk.page-hero eyebrow="For influencers" title="Turn your following into a prize competition business."
        lead="A fully managed competition website, with mini games built around your content. You bring the audience; we handle the rest.">
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a live demo</a><a href="/contact/" class="btn btn-lg">Talk to us</a><a href="/platform/" class="btn btn-lg">Or start on the pay-monthly platform</a></div>
    </x-mk.page-hero>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">You’ve already built the hardest part</h2></div>
            <div class="g3">
                <div class="cd pad tile"><h3 style="margin-top:0">The trust is already there</h3><p class="mu">Your followers know you, so a competition from you feels like a natural next step.</p></div>
                <div class="cd pad tile"><h3 style="margin-top:0">An audience ready to enter</h3><p class="mu">One post can sell out a competition when the site behind it can keep up.</p></div>
                <div class="cd pad tile"><h3 style="margin-top:0">Prizes that match your content</h3><p class="mu">Offer the cars, trips and kit your audience already sees you with.</p></div>
            </div>
        </div>
    </section>
    <section class="s" id="case-study" style="scroll-margin-top:90px">
        <div class="w">
            <div class="band">
                <div><span class="pill">Case study</span><h2 class="d">Callum Abroad: live in a week, first competition sold out</h2><p class="mu" style="margin-top:8px">After years promoting other people’s competitions, Callum came to us to launch his own. His site was live about a week after our first call, and his first competition sold out.</p></div>
                <a href="/portfolio/ca-competitions/" class="btn btn-lg">CA Competitions case study</a>
            </div>
        </div>
    </section>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Everything handled, so you can keep creating</h2></div>
            <div class="g3">
                @foreach ([['Fully managed for you', 'Build, hosting, payments and support, all handled.'], ['You own the website', 'It’s your business, and you can sell it as a going concern.'], ['Built for launch-day spikes', 'Lightweight pages that stay fast when your post goes out.'], ['Custom mini games', 'Instant wins revealed as games in your branding.'], ['Payments set up with you', 'We get your merchant account live with you.'], ['Ready to advertise', 'We can get you Meta RMG approval for paid ads.']] as [$t, $d])
                    <div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>
                @endforeach
            </div>
        </div>
    </section>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">From your first call to your first draw</h2></div>
            <div class="g4">@foreach (['Consultation', 'Build & branding', 'Payments & setup', 'Launch to your followers'] as $i => $t)<div class="cd pad tile"><span class="num d">0{{ $i + 1 }}</span><h3>{{ $t }}</h3></div>@endforeach</div>
        </div>
    </section>
    <x-mk.testimonials :only="['ca-competitions']" title="From promoting others to selling out" />
    <x-mk.reading path="/influencers/" />
    <x-mk.faq :faqs="$faqs" :open="0" />
    <x-mk.cta title="Ready to launch your own competitions?" />
</x-mk.layout>
