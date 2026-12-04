@php($faqs = $content->get('faqs'))
@php($packages = $content->catalog()['packages'])
<x-mk.layout title="Prize Competition & Raffle Website Development | RaffleLabs"
    description="RaffleLabs builds prize competition and raffle websites, from ready-to-launch sites to fully bespoke platforms. Secure payments, META RMG licensing and funding built in."
    :path="$path" :schema="[$content->platformSchema(), $content->packagesSchema(), \App\Marketing\MarketingContent::faqSchema($faqs)]">
    <section class="hero">
        <div class="w">
            <span class="pill">Prize competition &amp; raffle websites · built in the UK</span>
            <h1 class="d">Experts in raffle web design <span class="lime">&amp; development.</span></h1>
            <p class="lead mu">With over six years in the prize competition industry, we build competition websites, payment gateways and META RMG licensing (to advertise on Instagram and Facebook) - whether you want a ready-to-launch package or a fully bespoke platform.</p>
            <ul class="hero-points mu">
                <li class="check">Purpose-built for prize competitions</li>
                <li class="check">No per-order fees on custom platforms</li>
                <li class="check">Instant wins, wallets &amp; site credit built in</li>
                <li class="check">Ongoing support whenever you need it</li>
                <li class="check">Choose the packages that suit you</li>
            </ul>
            <div class="ctas"><a href="#packages" class="btn btn-lg">View our packages</a><a href="/book-a-demo/" class="btn btn-lime btn-lg btn-shine">Book a live demo</a><a href="/custom-platforms/" class="btn btn-lg">Custom platforms</a></div>
            <div class="dash" aria-hidden="true" data-in>
                <div class="dash-bar"><i></i><i></i><i></i><span>app.rafflelabs.co.uk</span></div>
                <div class="dash-body">
                    <nav class="dash-nav">
                        @foreach (['Dashboard', 'Competitions', 'Orders', 'Customers', 'Winners', 'Promotions', 'Website'] as $i => $n)<span @class(['on' => $i === 0])><b></b>{{ $n }}</span>@endforeach
                    </nav>
                    <div class="dash-main">
                        <div class="dash-kpis">
                            @foreach ([['Sales today', 841200, '+22%', true], ['Entries', 5640, '+18%', false], ['Instant wins paid', 123000, '64 winners', true]] as [$l, $v, $n, $money])
                                <div class="dash-kpi"><span>{{ $l }}</span><b data-count="{{ $v }}" data-money="{{ $money ? 1 : 0 }}">{{ $money ? '£'.number_format($v / 100) : number_format($v) }}</b><em>{{ $n }}</em></div>
                            @endforeach
                        </div>
                        <div class="dash-chart">
                            <svg viewBox="0 0 600 180" preserveAspectRatio="none">
                                <defs><linearGradient id="dg" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#b4f03c" stop-opacity=".32"/><stop offset="1" stop-color="#b4f03c" stop-opacity="0"/></linearGradient></defs>
                                <path class="dash-area" d="M0 140 L50 128 L100 132 L150 112 L200 116 L250 96 L300 102 L350 80 L400 76 L450 84 L500 58 L550 50 L600 32 L600 180 L0 180Z" fill="url(#dg)"/>
                                <path class="dash-line" pathLength="1" d="M0 140 L50 128 L100 132 L150 112 L200 116 L250 96 L300 102 L350 80 L400 76 L450 84 L500 58 L550 50 L600 32" fill="none" stroke="#b4f03c" stroke-width="2.5" stroke-linejoin="round"/>
                            </svg>
                            <span class="dash-dot"></span>
                        </div>
                        <div class="dash-feed">
                            <span><i></i>Amy W. won <b>£50 cash</b> · instant win</span>
                            <span><i></i>Order #10422 · 25 tickets · £12.25</span>
                            <span><i></i>Draw verified · Cash Vault · ticket #41,207</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="s" style="padding-top:56px">
        <div class="w" style="text-align:center">
            <p class="su" style="font-size:13px;margin-bottom:16px">Trusted by prize competition businesses across the UK</p>
            <div class="marquee"><div class="clients client-logos marquee-track">@foreach ([1, 2] as $copy)@foreach ($content->get('portfolio') as $slug => $p)<a href="/portfolio/{{ $slug }}/" title="{{ $p['name'] }} case study" @if ($copy === 2) aria-hidden="true" tabindex="-1" @endif>@if ($logo = @getimagesize(public_path("images/clients/{$slug}.webp")))<img src="/images/clients/{{ $slug }}.webp" alt="{{ $copy === 1 ? $p['name'] : '' }}" width="{{ round($logo[0] * 56 / $logo[1]) }}" height="56" loading="lazy" decoding="async">@else{{ $p['name'] }}@endif</a>@endforeach @endforeach</div></div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">Services</span><h2 class="d">Our Prize Competition Solutions</h2><p class="mu">From the website itself to processing payments and getting licensed, we cover the full build - so you can launch your competition and grow it with confidence.</p></div>
            <div class="g4 rail">
                @foreach ([
                    ['Web Design & Development', 'Competition websites built around your brand - fast, reliable, and free of WordPress bottlenecks. Start with a ready-to-launch package or go fully bespoke, with a custom platform you own outright.', '/custom-platforms/'],
                    ['Payment Processing & Gateways', 'The right payment setup for prize competitions - our solution understands the sector and keeps your checkout running through every draw.', '/payment-gateway/'],
                    ['META RMG Licensing', 'META RMG licensing so you can safely run paid advertising on your prize competitions via Instagram and Facebook without getting banned or restricted.', '/licensing/'],
                    ['Funding', 'Flexible funding to launch bigger draws or grow your prize budget, with repayments that flex around your takings - so your cash flow stays comfortable as you scale.', '/funding/'],
                ] as [$t, $d, $href])
                    @php($ico = ['/custom-platforms/' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 4v5"/>', '/payment-gateway/' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>', '/licensing/' => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>', '/funding/' => '<path d="M3 17 9 11l4 4 8-8"/><path d="M15 7h6v6"/>'][$href])
                    <a href="{{ $href }}" class="cd pad tile"><span class="icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $ico !!}</svg></span><h3>{{ $t }}</h3><p class="mu">{{ $d }}</p><p class="link" style="margin-top:10px;font-size:14px">Learn more →</p></a>
                @endforeach
            </div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">Mini games</span><h2 class="d">Make every instant win a game</h2><p class="mu">Players don’t just find out if they’ve won - they scratch, spin, pop and drop their way to the result. {{ ucfirst(\Illuminate\Support\Number::spell(count($content->get('games')))) }} mini games, styled to your brand and built for mobile.</p></div>
            <div class="g4 rail">@foreach (array_slice($content->get('games'), 0, 4) as [$id, $name, $desc])<a href="/games/#{{ $id }}" class="cd pad tile game-tile"><x-mk.game :id="$id" :name="$name" /><h3>{{ $name }}</h3><p class="mu">{{ $desc }}</p><span class="link game-play">Play it →</span></a>@endforeach</div>
            <div class="cd pad" style="margin-top:22px"><h3 style="margin-top:0">Want a game that’s all yours?</h3><p class="mu">We design and build bespoke mini games around your competitions and your business - from a reveal themed on your prizes to a brand-new game your players won’t find anywhere else.</p></div>
            <p style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:22px"><a href="/games/" class="btn btn-lime">Open the game studio</a><a href="/mini-games/" class="btn">See all {{ count($content->get('games')) }} games</a></p>
        </div>
    </section>

    <section class="s" id="packages">
        <div class="w">
            <div class="sh"><span class="pill">Packages</span><h2 class="d">Pick the package that fits your business</h2><p class="mu">Start with a proven, fully supported raffle platform, add the features that drive repeat play, or go fully bespoke. Whatever the size of your competition business, our builds scale with you. Every site on our platform is {{ $content->plan()['monthly_price'] ?? 'Price coming soon' }} a month plus {{ $content->plan()['per_order_fee'] ?? 'Price coming soon' }} per paid order; a <a class="link" href="/custom-platforms/">custom platform</a> you own has no per-order fees.</p></div>
            <x-mk.packages :packages="$packages" :rail="true" />
            <div class="cd pad" style="margin-top:22px">
                <h3 class="d" style="font-size:22px;margin-top:0">Bespoke</h3>
                <p class="mu">For competition businesses that want full freedom over design and layout, specialised features and tighter ongoing support, we build <a class="link" href="/custom-platforms/">custom platforms you own outright</a>.</p>
                <ul class="hero-points mu"><li class="check">Fully bespoke design &amp; custom layouts</li><li class="check">Specialised feature development</li><li class="check">Custom game types</li><li class="check">Advanced reporting &amp; analytics</li><li class="check">Priority onboarding &amp; dedicated support</li><li class="check">Hands-on marketing &amp; compliance guidance</li></ul>
                <p style="margin-top:14px"><a class="btn" href="/contact/">Contact us</a></p>
            </div>
            <div class="cd pad" style="margin-top:28px">
                <h3 class="d" style="font-size:22px;margin-top:0">Optional bolt-ons</h3>
                <p class="mu">Available on any package - add extra firepower as your business grows.</p>
                <div class="g3 no-rail" style="margin-top:14px">@foreach ($content->get('bolt_ons') as [$t, $d])<div><h4 style="margin:0 0 4px">{{ $t }}</h4><p class="mu" style="font-size:14px">{{ $d }}</p></div>@endforeach</div>
                <p class="su" style="margin-top:14px;font-size:14px"><a class="link" href="/pricing/#bolt-ons">See bolt-on prices</a></p>
            </div>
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
            <div class="sh"><span class="pill">Features</span><h2 class="d">Our Raffle Website Builds</h2><p class="mu">Our builds come loaded with the latest in prize competition development, from live draws and secure payments to responsible-play settings - with instant wins and site credit on every site.</p></div>
            {{-- A compact checklist rather than eight cards: the features page has the detail. --}}
            <ul class="feat-list">@foreach ($content->get('features') as [$id, $t, $d])<li><a href="/features/#{{ $id }}"><b>{{ $t }}</b><span class="mu">{{ $d }}</span></a></li>@endforeach</ul>
            <p style="text-align:center;margin-top:20px"><a href="/features/" class="link">See every feature →</a></p>
        </div>
    </section>

    <section class="s">
        <div class="w g2">
            <div class="cd pad"><span class="pill">For influencers</span><h2 class="d" style="font-size:clamp(22px,6vw,26px);margin-top:12px">Got a following? You’ve already done the hardest part</h2><p class="mu" style="margin-top:8px">Building trust and selling tickets is the biggest challenge in prize competitions. Influencers start with both - so a competition site is a natural way to monetise your audience, with prizes that match their tastes.</p><ul class="stack-s mu" style="margin-top:10px"><li class="check">Your followers already trust you - the hardest part is done</li><li class="check">Fully managed, and the website is yours to grow or sell</li><li class="check">Built to handle the rush every time you post</li><li class="check">Custom mini games made for your audience</li></ul><p class="mu" style="margin-top:10px"><b>Callum Abroad</b>: live within a week - and his first competition sold out. <a class="link" href="/portfolio/ca-competitions/">Read the case study →</a></p><p style="margin-top:14px"><a class="link" href="/influencers/">See how it works for influencers →</a></p></div>
            <div class="cd pad"><span class="pill">Startups or migrations</span><h2 class="d" style="font-size:clamp(22px,6vw,26px);margin-top:12px">Looking to get started? Wanting to migrate from your existing setup?</h2><p class="mu" style="margin-top:8px">Whether you’re launching a brand-new competition business or moving on from an existing platform, our team will get you set up and running with confidence.</p><p style="margin-top:14px"><a class="link" href="/migrate/">See how moving to RaffleLabs works →</a></p><p style="margin-top:8px"><a class="btn btn-lime" href="/book-a-demo/">Book a live demo</a></p></div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">How it works</span><h2 class="d">From first contact to live in four steps</h2><p class="mu">A simple, collaborative process that takes your competition platform from idea to launch.</p></div>
            <div class="g4 steps-row">@foreach ($content->get('steps') as $i => [$t, $d])<div class="cd pad tile"><span class="num d">0{{ $i + 1 }}</span><h3>{{ $t }}</h3><p class="mu">{{ $d }}</p></div>@endforeach</div>
        </div>
    </section>

    <x-mk.testimonials :only="['vaultnine', 'pitlane-comps', 'ca-competitions']" lead="From competition businesses we’ve built for, in their own words." />
    <x-mk.faq :faqs="$faqs" />
    <div class="w"><p style="text-align:center;margin-top:18px"><a href="/contact/" class="link">Still unsure? Talk to our team →</a></p></div>
    <x-mk.cta title="Ready to launch your competition website?" />
</x-mk.layout>
