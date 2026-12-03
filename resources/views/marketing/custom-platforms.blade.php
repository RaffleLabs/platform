@php
    $plan = $content->plan();
    $faqs = [
        ['Do I own the platform?', 'Yes. Once the build is paid for, the code and the platform are yours: the design, the features we built for you and the data. There’s no licence to renew and nothing to give back if you stop working with us.'],
        ['Can I host it myself?', 'Yes. We can host, monitor and support it for you on an optional monthly plan, or hand it over to your own hosting and developers. You can change your mind later.'],
        ['Do you charge a fee on every order?', 'No. On a custom platform we don’t take anything per order. You pay for the build, and for hosting and support only if you want us to run it. Your payment provider’s card fees are separate.'],
        ['How much does a custom platform cost?', 'It’s priced to your brief. Tell us what you need and we’ll send a fixed quote and a timeline before any work starts. If you’d rather pay monthly, our platform is '.($plan['monthly_price'] ?? '').' a month plus '.($plan['per_order_fee'] ?? '').' per paid order.'],
        ['How long does it take?', 'It depends on the design and the features. We give you a timeline with the quote, once we’ve reviewed your brief.'],
        ['Which payment providers can I use?', 'We’ll set you up with a UK payment provider that accepts prize competitions, and negotiate the rate on your behalf. If you already have a compatible gateway, we can use that instead.'],
        ['Will it follow the UK rules for prize competitions?', 'Every build includes a skill question or free entry route as you need, free postal entry on every competition, 18+ checks, spend limits and breaks, and the credit card rules from the government’s prize draw code. Take your own legal advice on your specific competitions.'],
    ];
    $examples = ['reg-raffle', 'wds-competitions', 'cash-grab-competitions', '74-competitions'];
@endphp
<x-mk.layout title="Custom Competition Platforms You Own | Bespoke Raffle Websites | RaffleLabs"
    description="Bespoke prize competition and raffle platforms, designed and built around your brand and your draw rules. Once it’s paid for, the code is yours. No per-order fees."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Custom platforms', '/custom-platforms/']]">
    <section class="hero">
        <div class="w">
            <span class="pill">Bespoke builds · you own it</span>
            <h1 class="d">Custom competition platforms <span class="lime">you own.</span></h1>
            <p class="lead mu">Your own prize competition platform, designed and built around your brand, your prizes and your draw rules. Once it’s paid for, it’s yours: the code, the design and the data. No per-order fees, no lock-in.</p>
            <div class="ctas"><a href="/book-a-demo/" class="btn btn-lime btn-lg btn-shine">Talk to us about your build</a><a href="/portfolio/" class="btn btn-lg">See what we’ve built</a></div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><span class="pill">Two ways to work with us</span><h2 class="d">Own it outright, or pay monthly</h2><p class="mu">Most of our clients own their platform. If you want to start small, the pay-monthly platform gets you live fast.</p></div>
            <div class="g2 no-rail">
                <div class="cd pad tile" style="border-color:rgba(180,240,60,.45)">
                    <span class="pill">Most popular</span>
                    <h3>Custom platform</h3>
                    <p class="mu">Designed and built for you. You own it once it’s paid for.</p>
                    <ul class="stack-s mu" style="margin-top:12px">
                        <li class="check">Your code, your design, your data</li>
                        <li class="check">A design made for your brand, not a template</li>
                        <li class="check">Features built to your brief and your draw rules</li>
                        <li class="check">No per-order fees from us</li>
                        <li class="check">Host it with us, or anywhere you like</li>
                        <li class="check">Priced to your brief, with a fixed quote up front</li>
                    </ul>
                    <p style="margin-top:16px"><a href="/book-a-demo/" class="btn btn-lime">Get a quote</a></p>
                </div>
                <div class="cd pad tile">
                    <span class="pill">Pay monthly</span>
                    <h3>Our platform</h3>
                    <p class="mu">Build your own site in our builder, or have us set it up for you.</p>
                    <ul class="stack-s mu" style="margin-top:12px">
                        <li class="check">{{ $plan['monthly_price'] ?? '' }} a month plus {{ $plan['per_order_fee'] ?? '' }} per paid order</li>
                        <li class="check">Live in a day if you build it yourself</li>
                        <li class="check">Every feature included and updated for you</li>
                        <li class="check">We host it and look after it</li>
                        <li class="check">Move to a custom platform later if you outgrow it</li>
                    </ul>
                    <p style="margin-top:16px"><a href="/platform/" class="btn">Explore the platform</a></p>
                </div>
            </div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">What’s in a custom build</h2><p class="mu">Everything a competition business needs on day one, plus whatever makes yours different.</p></div>
            <div class="g3">
                @foreach ([
                    ['Bespoke design', 'Designed around your brand and your audience, mobile first. See how different <a class="link" href="/portfolio/wild-win/">WildWinUK</a> and <a class="link" href="/portfolio/74-competitions/">74 Competitions</a> look.'],
                    ['Your own draw rules', 'Number plates as tickets, minimum entries with rollovers, sequential numbers across online, postal and event sales: if it’s your idea, we build it. See <a class="link" href="/portfolio/reg-raffle/">The Reg Raffle</a>.'],
                    ['Instant wins and games', 'Winning numbers set before sales open, revealed as <a class="link" href="/mini-games/">branded instant-win games</a>, plus custom games built for you.'],
                    ['Draws anyone can check', 'Live draws on stream, automatic draws at close, and published results, with <a class="link" href="/verity/">Verity</a> if you want verifiable draws.'],
                    ['Payments set up for you', 'We set up a <a class="link" href="/payment-gateway/">payment gateway</a> that accepts prize competitions, with Apple Pay and Google Pay, or use your own.'],
                    ['Player accounts and credit', 'Tickets, wins, site credit wallets, discount codes, bundles and spend limits in every account.'],
                    ['Built for the rules', 'Skill questions, free postal entry, 18+ checks and the credit card rules in the <a class="link" href="/guides/prize-draw-voluntary-code/">prize draw code</a>.'],
                    ['Ready to advertise', 'We help you apply for <a class="link" href="/licensing/">Meta RMG approval</a> so you can run Facebook and Instagram ads.'],
                    ['Support after launch', 'We stay on hand after launch, with an optional hosting and support plan if you’d like us to run it.'],
                ] as [$t, $d])
                    <div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{!! $d !!}</p></div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">How a custom build works</h2></div>
            <ol class="g3 no-rail steps-list">
                @foreach ([
                    ['A call about your idea', 'Your prizes, your audience, your draw rules and when you want to launch.'],
                    ['A fixed quote and timeline', 'In writing, before any work starts. Nothing hidden.'],
                    ['Design', 'We design the key pages for you to see and change before we build.'],
                    ['Build and test', 'We build it, test every draw and payment, and you try it in test mode.'],
                    ['Launch', 'Payments, legal pages and your domain set up, and your first competitions loaded.'],
                    ['Yours to keep', 'The platform is yours. We can host and support it, or hand it over.'],
                ] as $i => [$t, $d])
                    <li class="cd pad"><span class="su" style="font-size:13px">Step {{ $i + 1 }}</span><h3 style="margin-top:4px">{{ $t }}</h3><p class="mu">{{ $d }}</p></li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Custom platforms we’ve built</h2><p class="mu">Every one designed from scratch and owned by the client.</p></div>
            <div class="g4 rail">
                @foreach ($examples as $slug)
                    @php($p = $content->get('portfolio')[$slug])
                    <a href="/portfolio/{{ $slug }}/" class="cd tile" style="overflow:hidden"><x-mk.shot :slug="$slug" :name="$p['name']" /><div class="pad"><h3 style="margin-top:0">{{ $p['name'] }}</h3><p class="mu">{{ $p['summary'] }}</p><span class="link" style="font-size:14px">Read the case study →</span></div></a>
                @endforeach
            </div>
        </div>
    </section>

    <x-mk.faq :faqs="$faqs" title="Custom platform questions" />
    <x-mk.cta title="Got an idea for a competition platform?" text="Book a free 30-minute call. We’ll talk through your idea and send you a fixed quote." />
</x-mk.layout>
