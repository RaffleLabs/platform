@php($faqs = $content->get('faqs'))
@php($packages = $content->catalog()['packages'])
<x-mk.layout title="Prize Competition & Raffle Website Development | RaffleLabs"
    description="Prize competition & raffle websites for {{ $content->plan()['monthly_price'] ?? '£80' }} a month: instant wins, verified draws, payments and every feature. Build it yourself or we’ll build it for you."
    :path="$path" :schema="[$content->platformSchema(), $content->packagesSchema(), \App\Marketing\MarketingContent::faqSchema(array_slice($faqs, 0, 6))]">
    <section class="hero">
        <div class="w">
            <span class="pill">Prize competition &amp; raffle websites · built in the UK</span>
            <h1 class="d">Experts in raffle web design <span class="lime">&amp; development.</span></h1>
            <p class="lead mu">Custom competition platforms designed around your brand and owned by you, or a pay-monthly site with every feature included. Built in the UK by the team behind the sites below.</p>
            <div class="ctas"><a href="/book-a-demo/" class="btn btn-lime btn-lg btn-shine">Book a live demo</a><a href="/custom-platforms/" class="btn btn-lg">Custom platforms</a><a href="#packages" class="btn btn-lg">See pricing</a></div>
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
            <p class="su" style="font-size:13px;margin-bottom:16px">Trusted by UK competition operators</p>
            <div class="marquee"><div class="clients client-logos marquee-track">@foreach ([1, 2] as $copy)@foreach ($content->get('portfolio') as $slug => $p)<a href="/portfolio/{{ $slug }}/" title="{{ $p['name'] }} case study" @if ($copy === 2) aria-hidden="true" tabindex="-1" @endif>@if ($logo = @getimagesize(public_path("images/clients/{$slug}.webp")))<img src="/images/clients/{{ $slug }}.webp" alt="{{ $copy === 1 ? $p['name'] : '' }}" width="{{ round($logo[0] * 56 / $logo[1]) }}" height="56" loading="lazy" decoding="async">@else{{ $p['name'] }}@endif</a>@endforeach @endforeach</div></div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">Services</span><h2 class="d">Our prize competition solutions</h2><p class="mu">Everything you need to launch, take payments, advertise and grow.</p></div>
            <div class="g4 rail">
                @foreach ([
                    ['Custom Platforms', 'Bespoke competition platforms designed and built for you. Once it’s paid for, you own it outright.', '/custom-platforms/'],
                    ['Payment Processing & Gateways', 'Merchant accounts and checkout set up for prize competitions, with next-day payouts.', '/payment-gateway/'],
                    ['META RMG Licensing', 'Get approved to run paid ads for your competitions on Facebook and Instagram.', '/licensing/'],
                    ['Funding', 'Funding for bigger prizes and growth, repaid as a share of your card sales.', '/funding/'],
                ] as [$t, $d, $href])
                    @php($ico = ['/custom-platforms/' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 4v5"/>', '/payment-gateway/' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>', '/licensing/' => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>', '/funding/' => '<path d="M3 17 9 11l4 4 8-8"/><path d="M15 7h6v6"/>'][$href])
                    <a href="{{ $href }}" class="cd pad tile"><span class="icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $ico !!}</svg></span><h3>{{ $t }}</h3><p class="mu">{{ $d }}</p><p class="link" style="margin-top:10px;font-size:14px">Learn more →</p></a>
                @endforeach
            </div>
        </div>
    </section>

    <section class="s" id="packages">
        <div class="w">
            <div class="sh"><span class="pill">Pricing</span><h2 class="d">One price, four ways to get started</h2><p class="mu">Every site is {{ $content->plan()['monthly_price'] ?? '' }} a month plus {{ $content->plan()['per_order_fee'] ?? '' }} per paid order. Choose how you’d like it set up.</p></div>
            <x-mk.packages :packages="$packages" :rail="true" />
            <p class="su" style="text-align:center;margin-top:18px;font-size:14px">Optional extras available on every site. <a class="link" href="/pricing/#bolt-ons">See extras</a></p>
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
            <div class="sh"><span class="pill">Mini games</span><h2 class="d">Make every instant win a game</h2><p class="mu">{{ count($content->get('games')) }} ways to reveal an instant win, styled to your brand and built for mobile.</p></div>
            <div class="g4 rail">@foreach (array_slice($content->get('games'), 0, 4) as [$id, $name, $desc])<a href="/games/#{{ $id }}" class="cd pad tile game-tile"><x-mk.game :id="$id" :name="$name" /><h3>{{ $name }}</h3><p class="mu">{{ $desc }}</p><span class="link game-play">Play it →</span></a>@endforeach</div>
            <p style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:22px"><a href="/games/" class="btn btn-lime">Open the game studio</a><a href="/mini-games/" class="btn">See all {{ count($content->get('games')) }} games</a></p>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">Features</span><h2 class="d">Everything included, on every site</h2></div>
            {{-- A compact checklist rather than eight cards: the features page has the detail. --}}
            <ul class="feat-list">@foreach ($content->get('features') as [$id, $t, $d])<li><a href="/features/#{{ $id }}"><b>{{ $t }}</b><span class="mu">{{ $d }}</span></a></li>@endforeach</ul>
            <p style="text-align:center;margin-top:20px"><a href="/features/" class="link">See every feature →</a></p>
        </div>
    </section>

    <section class="s">
        <div class="w g2">
            <div class="cd pad"><span class="pill">For influencers</span><h2 class="d" style="font-size:clamp(22px,6vw,26px);margin-top:12px">Turn your following into a competition business</h2><p class="mu" style="margin-top:8px">A managed competition site with custom mini games, built around your audience. Callum Abroad’s site was live within a week, and his first competition sold out.</p><p style="margin-top:14px"><a class="link" href="/influencers/">Competition websites for influencers →</a></p></div>
            <div class="cd pad"><span class="pill">Startups or migrations</span><h2 class="d" style="font-size:clamp(22px,6vw,26px);margin-top:12px">Launching, or moving from another platform?</h2><p class="mu" style="margin-top:8px">We help new competition businesses launch from scratch and move existing ones across, planned around your draws, customers and data.</p><p style="margin-top:14px"><a class="link" href="/migrate/">See how moving to RaffleLabs works →</a></p></div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">How it works</span><h2 class="d">From first contact to live in four steps</h2></div>
            <div class="g4 steps-row">@foreach ($content->get('steps') as $i => [$t, $d])<div class="cd pad tile"><span class="num d">0{{ $i + 1 }}</span><h3>{{ $t }}</h3><p class="mu">{{ $d }}</p></div>@endforeach</div>
        </div>
    </section>

    <x-mk.testimonials :only="['vaultnine', 'pitlane-comps', 'ca-competitions']" lead="From competition businesses we’ve built for, in their own words." />
    <x-mk.faq :faqs="array_slice($faqs, 0, 6)" />
    <div class="w"><p style="text-align:center;margin-top:18px"><a href="/pricing/#faq" class="link">More questions and answers →</a></p></div>
    <x-mk.cta />
</x-mk.layout>
