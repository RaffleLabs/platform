@php($faqs = $content->get('faqs'))
@php($cat = $content->catalog())
@php($starter = $content->package('starter'))
<x-mk.layout title="Prize Competition & Raffle Website Pricing | RaffleLabs"
    description="Competition website pricing: Starter {{ $starter['setup_price'] ?? '' }}, Growth {{ $content->package('growth')['setup_price'] ?? '' }}, Bespoke quoted, then {{ $starter['hosting_monthly'] ?? '' }}/month and 0p per order. Or pay monthly."
    :path="$path" :schema="[$content->packagesSchema(), \App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Pricing', '/pricing/']]">
    <x-mk.page-hero eyebrow="Pricing" title="Pricing that scales with your competition"
        lead="Launch fast with Starter, move up to Growth for instant wins and player wallets, or commission a fully bespoke build. Prefer to build it yourself? Pay monthly instead.">
        <ul style="display:flex;flex-wrap:wrap;gap:8px 22px;margin-top:20px" class="mu">
            <li class="check">From {{ $starter['setup_price'] ?? '' }} setup, then {{ $starter['hosting_monthly'] ?? '' }} a month</li>
            <li class="check">0p per order on done-for-you packages</li>
            <li class="check">Everything you need to launch is included</li>
            <li class="check">Upgrade or add features as you grow</li>
        </ul>
    </x-mk.page-hero>

    <section class="s" style="padding-top:40px">
        <div class="w">
            <div class="tabs" role="tablist" aria-label="How you’d like to pay">
                <button type="button" role="tab" id="tab-done-btn" aria-controls="tab-done" aria-selected="true">Done for you</button>
                <button type="button" role="tab" id="tab-monthly-btn" aria-controls="tab-monthly" aria-selected="false">Pay monthly</button>
            </div>

            <div id="tab-done" role="tabpanel" aria-labelledby="tab-done-btn" style="margin-top:28px">
                <div class="sh left" style="margin-bottom:24px"><h2 class="d" style="font-size:30px">Done-for-you websites</h2><p class="mu">We design, build, host and support your site. You pay a one-off setup fee, then {{ $starter['hosting_monthly'] ?? '' }} a month (rolling, 30 days’ notice).</p></div>
                <x-mk.packages :packages="$cat['packages']" heading-level="h2" />
                <p class="mu" style="margin-top:18px">You can upgrade from Starter to Growth at any time by paying the difference. Starter and Growth are hosted and managed by us; self-hosting is available with a bespoke build.</p>

                <div id="bolt-ons" class="cd pad" style="margin-top:28px;scroll-margin-top:90px">
                    <h2 class="d" style="font-size:24px">Optional bolt-ons</h2>
                    <p class="mu" style="margin-top:6px">Add to any package.</p>
                    <div style="margin-top:12px">
                        @foreach ($cat['addons'] as $a)
                            <div class="bolt"><div><h3 style="font-size:16px;font-weight:600">{{ $a['name'] }}</h3>@if ($a['description'])<p class="mu" style="font-size:14px">{{ $a['description'] }}</p>@endif</div><b style="white-space:nowrap">{{ $a['price'] }}</b></div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div id="tab-monthly" role="tabpanel" aria-labelledby="tab-monthly-btn" style="margin-top:28px">
                <div id="monthly" class="sh left" style="margin-bottom:24px;scroll-margin-top:90px"><h2 class="d" style="font-size:30px">Pay-monthly platform</h2><p class="mu">Build your own competition site in our builder. No setup fee: a monthly plan plus a small fee per order.</p></div>
                <div class="g3" style="align-items:start">
                    @foreach ($cat['plans'] as $plan)
                        <div id="plan-{{ $plan['key'] }}" @class(['cd', 'pkg', 'pop' => $plan['key'] === 'growth'])>
                            @if ($plan['key'] === 'growth')<span class="pill badge">Most popular</span>@endif
                            <h3 class="d">{{ $plan['name'] }}</h3>
                            <div><span class="price d" style="font-size:{{ $plan['monthly_price_pence'] === null ? '28px' : '40px' }}">{{ $plan['monthly_price'] }}</span>@if ($plan['monthly_price_pence'] !== null)<span class="mu"> /month</span>@endif
                                @if ($plan['per_order_fee_pence'] !== null)<p class="mu" style="margin-top:8px;font-size:14px">plus {{ $plan['per_order_fee'] }} per order</p>@endif</div>
                            @if ($plan['description'])<p class="mu" style="font-size:14px">{{ $plan['description'] }}</p>@endif
                            <ul>@foreach ($plan['features'] as $f)<li class="check">{{ $f }}</li>@endforeach</ul>
                            <a href="https://{{ config('platform.app_host') }}/get-started?plan={{ $plan['key'] }}" @class(['btn', 'btn-lime' => $plan['key'] === 'growth']) style="margin-top:auto">Start your site</a>
                        </div>
                    @endforeach
                </div>
                <p class="mu" style="margin-top:18px">No charge until your site goes live. <a class="link" href="/platform/">How the platform works</a></p>
            </div>
            <p class="su" style="margin-top:22px;font-size:13px">{{ $cat['vat_inclusive'] ? 'All prices include VAT.' : 'Prices exclude VAT.' }}</p>
        </div>
    </section>

    <x-mk.faq :faqs="$faqs" />
    <x-mk.cta title="Not sure which package fits?" text="Book a free live demo and we’ll walk you through the options for your competition." />
</x-mk.layout>
