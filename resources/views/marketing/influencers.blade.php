{{-- Wording kept from the live rafflelabs.co.uk/influencers/ (Dec 2026), which ranks for it. --}}
@php($faqs = [
    ['Do I need any experience running competitions?', 'No. We take you through the whole process, from a consultation that explains how everything works to payment setup and launch. Callum Abroad came to us after years of promoting other people’s competitions - his site was live within a week and his first competition sold out.'],
    ['Who owns the website?', 'You do. It’s your business and your brand. You can grow it for as long as you like and, if you decide to, sell it on.'],
    ['Will the site cope when I post to my followers?', 'Yes. Our sites are built to be very lightweight, so a rush of your audience arriving at once is handled comfortably, without the large servers a traditional WooCommerce setup would need.'],
    ['How quickly can I launch?', 'It depends on how much you want customised, but it can be quick - Callum Abroad’s site went live within a week. We’ll give you a clear timeline at your consultation.'],
    ['Can I advertise my competitions on Instagram and Facebook?', 'Advertising prize competitions on Meta’s platforms needs their real-money gaming (RMG) approval. We can help you get licensed - see our [RMG licensing service](/licensing/).'],
    ['Can you build a game around my content?', 'Yes. Every site can use our range of instant win mini games, styled to your brand, and we can design and build bespoke games specifically for you and your audience.'],
    ['What does it cost?', 'Our packages are laid out on our [pricing page](/pricing/). Book a call and we’ll recommend the right fit for your audience and plans.'],
    ['What happens after launch?', 'We stay on hand. You’ll have ongoing support whenever you need it, whether that’s a question about your admin, a new competition format or growing the site.'],
])
@php($games = $content->get('games'))
<x-mk.layout title="Prize Competition Websites for Influencers | RaffleLabs"
    description="Competition websites for influencers: turn your following into a prize competition business, fully managed, with custom mini games. Live in about a week."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['For Influencers', '/influencers/']]">
    <x-mk.page-hero eyebrow="For influencers" title="Turn your following into a prize competition business"
        lead="The hardest part of running prize competitions is building trust and selling tickets. As an influencer, you’ve already done it. We build and run the website so you can offer your audience competitions that match their tastes - and add a new income stream to your brand.">
        <ul class="hero-points mu">
            <li class="check">Fully managed - we handle the build, hosting and payments</li>
            <li class="check">You own the website, and can sell it on</li>
            <li class="check">Built to handle the rush when you post</li>
            <li class="check">Custom mini games for your audience</li>
        </ul>
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a live demo</a><a href="/contact/" class="btn btn-lg">Talk to us</a><a href="/platform/" class="btn btn-lg">Or start on the pay-monthly platform</a></div>
    </x-mk.page-hero>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">You’ve already built the hardest part</h2><p class="mu">Most competition businesses spend years and a lot of ad budget earning players’ trust. Influencer-led sites are some of the strongest performers we build, because that trust comes with you on day one.</p></div>
            <div class="g3">
                <div class="cd pad tile"><h3 style="margin-top:0">The trust is already there</h3><p class="mu">Building trust and selling tickets is the hardest part of running prize competitions. Your followers already know you, so your draws start with the credibility most sites take years to earn.</p></div>
                <div class="cd pad tile"><h3 style="margin-top:0">An audience ready to enter</h3><p class="mu">Every post, story and video is a launch. Instead of paying to find players, you’re sharing a draw with people who already follow what you do.</p></div>
                <div class="cd pad tile"><h3 style="margin-top:0">Prizes that match your content</h3><p class="mu">Travel, cars, tech, gaming, cash - run competitions your audience actually wants, and turn your following into another income stream that fits your brand.</p></div>
            </div>
        </div>
    </section>
    <section class="s" id="case-study" style="scroll-margin-top:90px">
        <div class="w">
            <div class="band">
                <div><span class="pill">Case study</span><h2 class="d">Callum Abroad: live in a week, first competition sold out</h2>
                    <ul class="hero-points mu"><li class="check"><b>1 week</b>&nbsp;from first call to live website</li><li class="check"><b>Sold out</b>&nbsp;his very first competition</li></ul></div>
                <a href="/portfolio/ca-competitions/" class="btn btn-lg">CA Competitions case study</a>
            </div>
        </div>
    </section>
    <x-mk.testimonials :only="['ca-competitions']" title="From promoting others to selling out" />
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Everything handled, so you can keep creating</h2><p class="mu">You bring the audience. We bring a platform that’s built for prize competitions and a team that runs it with you.</p></div>
            <div class="g3">
                @foreach ([
                    ['Fully managed for you', 'We handle the build, hosting, payment setup and ongoing support, and walk you through everything from your first consultation to launch day. You focus on your content.'],
                    ['You own the website', 'It’s your business, not a rented platform. Build it up on your own terms and, if you ever want to, sell it on as a going concern.'],
                    ['Built for launch-day spikes', 'When you post, everyone arrives at once. Our sites are super lightweight, so they take the rush in their stride - the kind of spike that brings traditional WooCommerce setups down or needs very large servers to survive.'],
                    ['Custom mini games', 'Instant wins your audience will love, styled to your brand - or a bespoke game built around you and your content that players won’t find anywhere else.'],
                    ['Payments set up with you', 'Card payments from a gateway that understands prize competitions, set up alongside your build so you can take entries from day one.'],
                    ['Ready to advertise', 'Want to promote your draws with ads on Instagram and Facebook? We can help you get Meta’s RMG licensing in place.'],
                ] as [$t, $d])
                    <div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>
                @endforeach
            </div>
        </div>
    </section>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Make every instant win a game</h2><p class="mu">Players don’t just find out if they’ve won - they scratch, spin, pop and drop their way to the result. {{ ucfirst(\Illuminate\Support\Number::spell(count($games))) }} mini games, styled to your brand and built for mobile.</p></div>
            <div class="g4">@foreach (array_slice($games, 0, 4) as [$id, $name, $desc])<a href="/mini-games/#{{ $id }}" class="cd pad tile"><h3 style="margin-top:0">{{ $name }}</h3><p class="mu">{{ $desc }}</p></a>@endforeach</div>
            <div class="cd pad" style="margin-top:16px"><h3 style="font-size:17px;font-weight:700">Want a game that’s all yours?</h3><p class="mu" style="margin-top:6px">We design and build bespoke mini games around your competitions and your business - from a reveal themed on your prizes to a brand-new game your players won’t find anywhere else.</p><p style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px"><a class="btn btn-lime" href="/book-a-demo/">Book a live demo</a><a class="btn" href="/mini-games/">See all {{ count($games) }} games</a></p></div>
        </div>
    </section>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">From your first call to your first draw</h2><p class="mu">A clear, guided process - no technical knowledge needed.</p></div>
            <div class="g4">
                @foreach ([
                    ['Consultation', 'We talk through your audience, your ideas for prizes and how prize competitions work, so you know exactly what you’re launching.'],
                    ['Build & branding', 'We build your site in your brand, with the instant win games and features that suit your audience.'],
                    ['Payments & setup', 'We set up card payments and your admin with you, and show you how to launch and manage competitions.'],
                    ['Launch to your followers', 'Share your first draw with your audience. We’re on hand before, during and after launch.'],
                ] as $i => [$t, $d])
                    <div class="cd pad tile"><span class="num d">0{{ $i + 1 }}</span><h3>{{ $t }}</h3><p class="mu">{{ $d }}</p></div>
                @endforeach
            </div>
        </div>
    </section>
    <x-mk.reading path="/influencers/" />
    <x-mk.faq :faqs="$faqs" :open="0" />
    <x-mk.cta title="Ready to launch your own competitions?" text="Book a live demo and we’ll show you the platform, talk through your audience and plans, and map out what your launch could look like." />
</x-mk.layout>
