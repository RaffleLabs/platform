@php($faqs = $content->get('faqs'))
@php($packages = $content->catalog()['packages'])
<x-mk.layout title="Prize Competition & Raffle Website Development | RaffleLabs"
    description="Prize competition & raffle websites from {{ $content->package('starter')['setup_price'] ?? '£1,995' }}: instant wins, payments, RMG licensing and verified draws. Done for you or pay monthly."
    :path="$path" :schema="[$content->packagesSchema(), \App\Marketing\MarketingContent::faqSchema($faqs)]">
    <section class="hero">
        <div class="w">
            <span class="pill">Prize competition &amp; raffle websites · built in the UK</span>
            <h1 class="d">Experts in raffle web design <span class="lime">&amp; development.</span></h1>
            <p class="lead mu">Prize competition websites, payment gateways, META RMG licensing and funding, as ready-made packages or fully bespoke builds. Or build your own on our pay-monthly platform.</p>
            <div class="ctas"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a live demo</a><a href="#packages" class="btn btn-lg">View our packages</a></div>
        </div>
    </section>

    <section class="s" style="padding-top:56px">
        <div class="w" style="text-align:center">
            <p class="su" style="font-size:13px;margin-bottom:16px">Trusted by UK competition operators</p>
            <div class="clients">@foreach ($content->get('portfolio') as $slug => $p)<a href="/portfolio/{{ $slug }}/">{{ $p['name'] }}</a>@endforeach</div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">Services</span><h2 class="d">Our prize competition solutions</h2><p class="mu">Everything you need to launch, take payments, advertise and grow.</p></div>
            <div class="g4">
                @foreach ([
                    ['Web Design & Development', 'Branded competition websites: a proven template package or a fully bespoke build.', '/features/'],
                    ['Payment Processing & Gateways', 'Merchant accounts and checkout set up for prize competitions, with next-day payouts.', '/payment-gateway/'],
                    ['META RMG Licensing', 'Get approved to run paid ads for your competitions on Facebook and Instagram.', '/licensing/'],
                    ['Funding', 'Funding for bigger prizes and growth, repaid as a share of your card sales.', '/funding/'],
                ] as [$t, $d, $href])
                    <a href="{{ $href }}" class="cd pad tile"><span class="icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg></span><h3>{{ $t }}</h3><p class="mu">{{ $d }}</p><p class="link" style="margin-top:10px;font-size:14px">Learn more →</p></a>
                @endforeach
            </div>
        </div>
    </section>

    <section class="s" id="packages">
        <div class="w">
            <div class="sh"><span class="pill">Done for you</span><h2 class="d">Pick the package that fits your business</h2><p class="mu">We design, build, host and support your site. One setup fee, then a monthly fee, with no per-order charges.</p></div>
            <x-mk.packages :packages="$packages" />
            <p class="su" style="text-align:center;margin-top:18px;font-size:14px">Optional bolt-ons available on every package. <a class="link" href="/pricing/#bolt-ons">See bolt-ons</a></p>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="band">
                <div><span class="pill">New · Pay monthly</span><h2 class="d">Prefer to build it yourself? Try the pay-monthly platform.</h2><p class="mu" style="margin-top:8px">Set up your own competition site in our builder, with verified draws, instant wins and card payments. No big upfront fee.</p></div>
                <a href="/platform/" class="btn btn-lime btn-lg">Explore the platform</a>
            </div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">Mini games</span><h2 class="d">Make every instant win a game</h2><p class="mu">Eight ways to reveal an instant win, styled to your brand and built for mobile.</p></div>
            <div class="g4">@foreach (array_slice($content->get('games'), 1, 4) as [$id, $name, $desc])<a href="/mini-games/#{{ $id }}" class="cd pad tile"><div class="shot" style="aspect-ratio:16/9;font-size:16px">{{ $name }}</div><h3>{{ $name }}</h3><p class="mu">{{ $desc }}</p></a>@endforeach</div>
            <p style="text-align:center;margin-top:18px"><a href="/mini-games/" class="link">See all 8 games →</a></p>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">Features</span><h2 class="d">Our raffle website builds</h2></div>
            <div class="g4">@foreach ($content->get('features') as [$id, $t, $d])<a href="/features/#{{ $id }}" class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></a>@endforeach</div>
        </div>
    </section>

    <section class="s">
        <div class="w g2">
            <div class="cd pad"><span class="pill">For influencers</span><h2 class="d" style="font-size:26px;margin-top:12px">Turn your following into a competition business</h2><p class="mu" style="margin-top:8px">A managed competition site with custom mini games, built around your audience. Callum Abroad’s site was live within a week, and his first competition sold out.</p><p style="margin-top:14px"><a class="link" href="/influencers/">Competition websites for influencers →</a></p></div>
            <div class="cd pad"><span class="pill">Startups or migrations</span><h2 class="d" style="font-size:26px;margin-top:12px">Launching, or moving from another platform?</h2><p class="mu" style="margin-top:8px">We help new competition businesses launch from scratch and move existing ones across, planned around your draws, customers and data.</p><p style="margin-top:14px"><a class="link" href="/migrate-from-rafflex/">Moving from RaffleX →</a></p></div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">How it works</span><h2 class="d">From first contact to live in four steps</h2></div>
            <div class="g4">@foreach ($content->get('steps') as $i => [$t, $d])<div class="cd pad tile"><span class="num d">0{{ $i + 1 }}</span><h3>{{ $t }}</h3><p class="mu">{{ $d }}</p></div>@endforeach</div>
        </div>
    </section>

    <x-mk.faq :faqs="$faqs" />
    <x-mk.cta />
</x-mk.layout>
