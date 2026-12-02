@php
    use App\Marketing\MarketingContent as MC;
    $m = $content->migrations();
    $c = $m['compare'];
    $plan = $content->plan();
    $rows = $content->feeTable()['rows'];
    $ours = collect($rows)->firstWhere('ours', true);
    // Where CompEngine's 5p rate overtakes ours on fees alone (both including VAT).
    $breakEven = null;
    $lowest = false;
    if ($plan && $plan['monthly_price_pence'] !== null && $plan['per_order_fee_pence'] !== null) {
        $vat = $content->catalog()['vat_inclusive'] ? 1 : 1.2;
        [$m1, $p1] = [$plan['monthly_price_pence'] * $vat, $plan['per_order_fee_pence'] * $vat];
        [$m2, $p2] = [20000 * 1.2, 5 * 1.2];
        $breakEven = $p1 > $p2 ? (int) ceil(($m2 - $m1) / ($p1 - $p2)) : null;
        $lowest = $m1 < 8900 && $m1 < $m2; // RaffleX DIY is £89 including VAT
    }
    $faqs = [
        ['Which competition website platform is cheapest?', 'It depends on how many orders you take. '.($lowest ? 'On published prices, RaffleLabs has the lowest monthly charge of the platforms that publish theirs, at ' : 'RaffleLabs is ').($plan['monthly_price'] ?? '').' a month plus '.($plan['per_order_fee'] ?? '').' per paid order.'.($breakEven ? ' CompEngine’s lowest 5p rate only works out cheaper on fees alone above about '.number_format($breakEven).' paid orders a month, and it carries a £999 + VAT build fee.' : '').' Always add setup costs and card processing.'],
        ['Which platforms publish their prices?', 'RaffleLabs, RaffleX and CompEngine publish monthly and per-order fees. Nera Marketing publishes starting prices for builds and hosting. Zap doesn’t publish its prices.'],
        ['Do all competition platforms charge per order?', 'Most hosted platforms charge a monthly fee and a fee per order. Agencies that build bespoke sites usually charge for the build and hosting instead. WordPress sites have no platform fee, but you pay for plugins, hosting and upkeep.'],
        ['Can I move between platforms?', 'Yes. See [moving to RaffleLabs](/migrate/) for how we switch your site, customers and domain between draws.'],
    ];
@endphp
<x-mk.layout title="Competition Website Platforms Compared: UK Prices (2026)"
    description="RaffleLabs, RaffleX, CompEngine, Nera Marketing, Zap and WordPress compared: monthly fees, order fees, setup, payments and draws, from published prices."
    :path="$path" image="/images/og/compare.png" :breadcrumbs="[['Compare platforms', '/compare/']]" :schema="[MC::faqSchema($faqs)]">
    <x-mk.page-hero eyebrow="Compare" title="Competition website platforms compared"
        lead="What the main UK competition website platforms charge and include, side by side, from the prices each one publishes. Prices last checked {{ app(\App\Marketing\MarketingContent::class)->pricesChecked() }}." />

    <section class="s" style="padding-top:32px">
        <div class="w">
            <div class="tbl-wrap"><table class="tbl tbl-compare">
                <caption class="sr-only">Competition website platforms compared</caption>
                <thead><tr><th scope="col"><span class="sr-only">Feature</span></th>@foreach ($c['columns'] as $i => $col)<th scope="col" @class(['ours' => $i === 0])>{{ $col }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($c['rows'] as [$label, $cells])
                        <tr><th scope="row">{{ $label }}</th>@foreach ($cells as $i => $cell)<td @class(['ours' => $i === 0])>{{ $cell }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table></div>
            <p class="su" style="font-size:13px;margin-top:10px">{{ $content->catalog()['vat_inclusive'] ? 'RaffleLabs prices include VAT.' : 'RaffleLabs prices exclude VAT.' }} Other providers’ prices are shown as they publish them. Sources:
                @foreach ($c['sources'] as $i => [$name, $url, $checked])<a class="link" href="{{ $url }}" rel="noopener nofollow" target="_blank">{{ $name }}</a> (checked {{ \App\Marketing\MarketingContent::checkedOn($checked) }}){{ $loop->last ? '.' : ', ' }}@endforeach
                Prices change, so check each provider’s site before you decide.</p>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">What you’d pay each month</h2><p class="mu">Platform fees at different numbers of paid orders, for the providers that publish both a monthly fee and a fee per order.</p></div>
            <x-mk.fee-table caption="Monthly platform fees by number of orders" />
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Thinking of switching?</h2><p class="mu">See what moving to RaffleLabs looks like from your current platform.</p></div>
            <div class="g3">
                @foreach ($m['providers'] as $slug => $prov)
                    <a href="/migrate/{{ $slug }}/" class="cd pad tile"><h3 style="margin-top:0">Moving from {{ $prov['name'] }}</h3><p class="mu">{{ $prov['lead'] }}</p><p class="link" style="margin-top:10px;font-size:14px">See the move →</p></a>
                @endforeach
                <a href="/guides/competition-website-cost/" class="cd pad tile"><h3 style="margin-top:0">What a competition site really costs</h3><p class="mu">Setup, monthly fees, payments, terms and prizes: everything to budget for.</p><p class="link" style="margin-top:10px;font-size:14px">Read the guide →</p></a>
            </div>
        </div>
    </section>

    <x-mk.faq :faqs="$faqs" :open="0" />
    <x-mk.cta title="See RaffleLabs for yourself" text="Book a free 30-minute live demo. We’ll show you the platform and work out your costs with your real numbers." />
</x-mk.layout>
