@php($faqs = $content->get('faqs'))
@php($cat = $content->catalog())
@php($plan = $content->plan())
@php($monthly = $plan['monthly_price'] ?? 'Price coming soon')
@php($perOrder = $plan['per_order_fee'] ?? 'Price coming soon')
@php($starter = $content->package('starter'))
@php($build = $content->packages('build'))
@php($platform = $content->packages('platform'))
<x-mk.layout title="Prize Competition & Raffle Website Pricing | RaffleLabs"
    description="Competition website pricing: Starter from {{ $starter['setup_price'] ?? 'Price coming soon' }} to set up, then {{ $starter['hosting_monthly'] ?? 'Price coming soon' }} a month with 0p per order. Or pay monthly from {{ $monthly }} a month."
    :path="$path" :schema="[$content->packagesSchema(), \App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Pricing', '/pricing/']]">
    {{-- H1 and wording kept from the live rafflelabs.co.uk/pricing/ (Dec 2026); prices come from the catalogue. --}}
    <x-mk.page-hero eyebrow="Pricing" title="Pricing that scales with your competition"
        lead="Launch fast with our fully supported Starter package, step up to Growth for instant wins and player wallets, or go fully bespoke for complete freedom over design, features and support. No hidden per-order fees, and everything you need to go live is included as standard.">
        <ul class="hero-points mu">
            <li class="check">From {{ $starter['setup_price'] ?? 'Price coming soon' }} to set up, then {{ $starter['hosting_monthly'] ?? 'Price coming soon' }} a month</li>
            <li class="check">{{ $starter['per_order_fee'] ?? '0p' }} per order fees</li>
            <li class="check">Everything you need to launch, included</li>
            <li class="check">Upgrade or bolt on features as you grow</li>
            <li class="check">Or pay monthly from {{ $monthly }} a month</li>
        </ul>
        <div style="display:flex;gap:10px;margin-top:22px;flex-wrap:wrap"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a live demo</a><a href="/contact/" class="btn btn-lg">Talk to our team</a></div>
    </x-mk.page-hero>

    <section class="s" id="packages" style="padding-top:40px;scroll-margin-top:70px">
        <div class="w">
            <div class="sh left"><h2 class="d" style="font-size:30px">Pick the package that fits your business</h2><p class="mu">Start with a proven, fully supported raffle platform, add the features that drive repeat play, or go fully bespoke. Whatever the size of your competition business, our builds scale with you.</p></div>
            <x-mk.packages :packages="$build" heading-level="h3" />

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
        </div>
    </section>

    <section class="s" id="pay-monthly" style="scroll-margin-top:70px">
        <div class="w">
            <div class="sh left"><span class="pill">New</span><h2 class="d" style="font-size:30px;margin-top:10px">Or pay monthly</h2><p class="mu">Prefer a smaller upfront cost? Run your competitions on the RaffleLabs platform for {{ $monthly }} a month plus {{ $perOrder }} per paid order, with every feature included. Build it yourself for free, or have us set it up.</p></div>
            @if ($plan)
                <div id="monthly" class="cd pad" style="scroll-margin-top:90px;display:grid;gap:18px;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));align-items:center">
                    <div>
                        <h3 class="d" style="font-size:30px">{{ $plan['name'] }}</h3>
                        <p style="margin-top:8px"><span class="price d" style="font-size:44px">{{ $monthly }}</span><span class="mu"> /month</span></p>
                        <p class="mu" style="margin-top:4px">plus {{ $perOrder }} per paid order. Free postal entries and orders paid with site credit don’t count. Rolling monthly, 30 days’ notice.</p>
                    </div>
                    <ul>@foreach ($plan['features'] as $f)<li class="check">{{ $f }}</li>@endforeach</ul>
                </div>
            @endif
            <div class="sh left" style="margin:32px 0 20px"><h3 class="d" style="font-size:24px">How would you like to set it up?</h3><p class="mu">A one-off choice. Whichever you pick, you get the same platform and pay the same monthly price.</p></div>
            <x-mk.packages :packages="$platform" :plan="$plan" heading-level="h4" />
            <p class="su" style="margin-top:22px;font-size:13px">{{ $cat['vat_inclusive'] ? 'All prices include VAT.' : 'Prices exclude VAT.' }} On pay monthly, there’s no monthly charge until your site goes live.</p>
        </div>
    </section>

    <x-mk.testimonials title="What our clients say" />
    <x-mk.reading path="/pricing/" />
    <x-mk.faq :faqs="$faqs" />
    <x-mk.cta title="Looking to get started? Wanting to migrate from your existing setup?" text="Whether you’re launching a brand-new competition business or moving on from an existing platform, our team will get you set up and running with confidence." />
</x-mk.layout>
