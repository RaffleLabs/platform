@php($faqs = $content->get('faqs'))
@php($cat = $content->catalog())
@php($plan = $content->plan())
@php($monthly = $plan['monthly_price'] ?? 'Price coming soon')
@php($perOrder = $plan['per_order_fee'] ?? 'Price coming soon')
<x-mk.layout title="Prize Competition & Raffle Website Pricing | RaffleLabs"
    description="Competition website pricing: {{ $monthly }} a month plus {{ $perOrder }} per order, every feature included. Free to set up yourself, or we build it for {{ $content->package('we_build')['setup_price'] ?? '' }}."
    :path="$path" :schema="[$content->packagesSchema(), \App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Pricing', '/pricing/']]">
    <x-mk.page-hero eyebrow="Pricing" title="Simple pricing, every feature included"
        lead="Every competition site on RaffleLabs is {{ $monthly }} a month plus {{ $perOrder }} per paid order. Choose how you’d like to set it up.">
        <ul style="display:flex;flex-wrap:wrap;gap:8px 22px;margin-top:20px" class="mu">
            <li class="check">{{ $monthly }} a month, {{ $perOrder }} per paid order</li>
            <li class="check">Free to set up yourself</li>
            <li class="check">Every feature on every site</li>
            <li class="check">Rolling monthly, 30 days’ notice</li>
        </ul>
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
                    <h2 class="d" style="font-size:24px">Optional extras</h2>
                    <div style="margin-top:12px">
                        @foreach ($cat['addons'] as $a)
                            <div class="bolt"><div><h3 style="font-size:16px;font-weight:600">{{ $a['name'] }}</h3>@if ($a['description'])<p class="mu" style="font-size:14px">{{ $a['description'] }}</p>@endif</div><b style="white-space:nowrap">{{ $a['price'] }}</b></div>
                        @endforeach
                    </div>
                </div>
            @endif
            <p class="su" style="margin-top:22px;font-size:13px">{{ $cat['vat_inclusive'] ? 'All prices include VAT.' : 'Prices exclude VAT.' }} No monthly charge until your site goes live.</p>
        </div>
    </section>

    <x-mk.testimonials :only="['pitlane-comps']" title="Done right the first time" />
    <x-mk.reading path="/pricing/" />
    <x-mk.faq :faqs="$faqs" />
    <x-mk.cta title="Not sure which option fits?" text="Book a free live demo and we’ll walk you through the platform and the setup options." />
</x-mk.layout>
