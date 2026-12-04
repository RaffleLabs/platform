@php($faqs = $content->get('faqs'))
@php($cat = $content->catalog())
@php($plan = $content->plan())
@php($monthly = $plan['monthly_price'] ?? 'Price coming soon')
@php($perOrder = $plan['per_order_fee'] ?? 'Price coming soon')
<x-mk.layout title="Prize Competition & Raffle Website Pricing | RaffleLabs"
    description="Competition website pricing: {{ $monthly }} a month plus {{ $perOrder }} per order, every feature included. Free to set up yourself, or we build it for {{ $content->package('we_build')['setup_price'] ?? '' }}."
    :path="$path" :schema="[$content->packagesSchema(), \App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Pricing', '/pricing/']]">
    {{-- H1 and wording kept from the live rafflelabs.co.uk/pricing/ (Dec 2026); prices are today's, from the catalogue. --}}
    <x-mk.page-hero eyebrow="Pricing" title="Pricing that scales with your competition"
        lead="Launch fast on our fully supported platform, with instant wins and player wallets on every site, or go fully bespoke for complete freedom over design, features and support. No hidden fees, and everything you need to go live is included as standard. Every competition site on RaffleLabs is {{ $monthly }} a month plus {{ $perOrder }} per paid order.">
        <ul class="hero-points mu">
            <li class="check">{{ $monthly }} a month, {{ $perOrder }} per paid order</li>
            <li class="check">Free to set up yourself</li>
            <li class="check">Everything you need to launch, included</li>
            <li class="check">Upgrade or bolt on features as you grow</li>
            <li class="check">Rolling monthly, 30 days’ notice</li>
        </ul>
        <div style="display:flex;gap:10px;margin-top:22px;flex-wrap:wrap"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a live demo</a><a href="/contact/" class="btn btn-lg">Talk to our team</a></div>
    </x-mk.page-hero>

    <section class="s" style="padding-top:40px">
        <div class="w">
            @if ($plan)
                <span id="growth" class="anchor" aria-hidden="true"></span><div id="monthly" class="cd pad" style="scroll-margin-top:90px;display:grid;gap:18px;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));align-items:center">
                    <div>
                        <h2 class="d" style="font-size:30px">{{ $plan['name'] }}</h2>
                        <p style="margin-top:8px"><span class="price d" style="font-size:44px">{{ $monthly }}</span><span class="mu"> /month</span></p>
                        <p class="mu" style="margin-top:4px">plus {{ $perOrder }} per paid order. Free postal entries and orders paid with site credit don’t count.</p>
                    </div>
                    <ul>@foreach ($plan['features'] as $f)<li class="check">{{ $f }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="sh left" style="margin:40px 0 24px"><h2 class="d" style="font-size:30px">How would you like to set it up?</h2><p class="mu">A one-off choice. Whichever you pick, you get the same platform and pay the same monthly price.</p></div>
            <x-mk.packages :packages="$cat['packages']" :plan="$plan" heading-level="h3" />

            @if ($cat['addons'])
                <div id="bolt-ons" class="cd pad" style="margin-top:28px;scroll-margin-top:90px">
                    <h2 class="d" style="font-size:24px">Optional bolt-ons</h2>
                    <p class="mu" style="margin-top:6px">Available on any package - add extra firepower as your business grows.</p>
                    <div class="bolt-list">
                        @foreach ($cat['addons'] as $a)
                            <div class="bolt"><div><h3 class="bolt-t">{{ $a['name'] }}</h3>@if ($a['description'])<p class="mu" style="font-size:14px">{{ $a['description'] }}</p>@endif</div><b style="white-space:nowrap">{{ $a['price'] }}</b></div>
                        @endforeach
                    </div>
                </div>
            @endif
            <p class="su" style="margin-top:22px;font-size:13px">{{ $cat['vat_inclusive'] ? 'All prices include VAT.' : 'Prices exclude VAT.' }} No monthly charge until your site goes live.</p>
        </div>
    </section>

    <section class="s" style="padding-top:0">
        <div class="w">
            <div class="cd pad">
                <h2 class="d" style="font-size:24px">Want a fully bespoke platform you own?</h2>
                <p class="mu" style="margin-top:8px">For competition businesses that want full freedom over design and layout, specialised features and tighter ongoing support, we build <a class="link" href="/custom-platforms/">custom platforms you own outright</a>, with no per-order fees from us.</p>
                <ul class="hero-points mu"><li class="check">Fully bespoke design &amp; custom layouts</li><li class="check">Specialised feature development</li><li class="check">Custom game types</li><li class="check">Advanced reporting &amp; analytics</li><li class="check">Priority onboarding &amp; dedicated support</li><li class="check">Hands-on marketing &amp; compliance guidance</li></ul>
                <p style="margin-top:16px"><a class="btn" href="/contact/">Contact us</a></p>
            </div>
        </div>
    </section>

    <x-mk.testimonials title="What our clients say" />
    <x-mk.reading path="/pricing/" />
    <x-mk.faq :faqs="$faqs" />
    <x-mk.cta title="Looking to get started? Wanting to migrate from your existing setup?" text="Whether you’re launching a brand-new competition business or moving on from an existing platform, our team will get you set up and running with confidence." />
</x-mk.layout>
