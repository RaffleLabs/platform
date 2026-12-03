@php
    use App\Marketing\MarketingContent as MC;
    $m = $content->migrations();
    $p = $hub ? null : $providers[$current];
    $plan = $content->plan();
    $monthly = $plan['monthly_price'] ?? 'Price coming soon';
    $perOrder = $plan['per_order_fee'] ?? 'Price coming soon';
    $faqs = $hub ? $m['faqs'] : array_merge($p['faqs'], $m['faqs']);
    $title = $hub ? 'Migrate Your Competition Website to RaffleLabs' : $p['title'];
    $description = $hub
        ? 'Switch your competition site to RaffleLabs from RaffleX, CompEngine, WordPress, Nera Marketing or Zap. Customers, credit and domain moved, between draws.'
        : $p['description'];
    $crumbs = $hub ? [['Migrate to RaffleLabs', '/migrate/']] : [['Migrate to RaffleLabs', '/migrate/'], ['From '.$p['name'], $path]];
    $theirs = $p ? collect($content->feeTable()['rows'])->filter(fn ($r) => ! $r['ours'] && str_starts_with($r['label'], $p['name']))->pluck('label')->all() : [];
    $ours = collect($content->feeTable()['rows'])->firstWhere('ours', true);
    $howTo = [
        '@type' => 'HowTo',
        'name' => $hub ? 'How to move your competition website to RaffleLabs' : 'How to move from '.$p['name'].' to RaffleLabs',
        'step' => array_map(fn ($s, $i) => ['@type' => 'HowToStep', 'position' => $i + 1, 'name' => $s[0], 'text' => $s[1]], $m['steps'], array_keys($m['steps'])),
    ];
@endphp
<x-mk.layout :title="$title" :description="$description" :path="$path" :breadcrumbs="$crumbs" :image="'/images/og/migrate/'.($hub ? 'index' : $current).'.png'"
    :schema="[$howTo, MC::faqSchema($faqs)]">
    <section class="page-hero mig-hero">
        <div class="w">
            <span class="pill">Migration</span>
            <h1 class="d">{{ $hub ? 'Move your competition site to RaffleLabs' : $p['h1'] }}</h1>
            <p class="lead mu">{{ $hub ? 'Switch from RaffleX, CompEngine, WordPress, Nera Marketing, Zap or anywhere else. We move your customers, site credit and domain for you, and your live competitions are never interrupted.' : $p['lead'] }}</p>
            <div class="ctas-left"><a href="/book-a-demo/" class="btn btn-lime btn-lg">Book a free migration call</a><a href="#steps" class="btn btn-lg">How the move works</a></div>
            <ul class="assure">
                <li class="check">Live competitions untouched</li>
                <li class="check">Your domain stays yours</li>
                <li class="check">No monthly charge until you’re live</li>
                <li class="check">Rolling monthly, 30 days’ notice</li>
            </ul>
        </div>
    </section>

    <section class="s mig-tabs-wrap" id="tabs" aria-label="Choose where you’re moving from">
        <div class="w">
            <p class="mig-tabs-h">Where are you moving from?</p>
            <nav class="mig-tabs" aria-label="Moving from">
                <a href="/migrate/#tabs" @if ($hub) aria-current="page" @endif>Overview</a>
                @foreach ($providers as $slug => $prov)
                    <a href="/migrate/{{ $slug }}/#tabs" @if ($current === $slug) aria-current="page" @endif>{{ $prov['name'] }}</a>
                @endforeach
            </nav>

            @if ($hub)
                {{-- What switching saves, from each platform's published prices (the same figures as /compare/). --}}
                @php
                    $fees = $content->feeTable();
                    $at = array_search(1000, $fees['volumes'], true);
                    $oursRow = collect($fees['rows'])->firstWhere('ours', true);
                    $savings = $oursRow && $at !== false ? collect($fees['rows'])->reject(fn ($r) => $r['ours'])->map(fn ($r) => ['label' => $r['label'], 'save' => $r['costs'][$at] - $oursRow['costs'][$at]])->values() : collect();
                @endphp
                @if ($savings->isNotEmpty())
                    <div class="mig-save">
                        <div class="sh left"><h2 class="d">What you could save</h2><p class="mu">Monthly platform fees at 1,000 paid orders a month, from each platform’s published prices, including VAT. Card processing is charged by your payment provider whichever platform you use.</p></div>
                        <div class="g4 no-rail mig-save-grid">
                            @foreach ($savings as $row)
                                <div class="cd pad">
                                    <p class="su">From {{ $row['label'] }}</p>
                                    @if ($row['save'] > 0)
                                        <p class="d mig-save-n">{{ \App\Pricing\Money::format($row['save']) }}<span class="mu"> a month</span></p>
                                        <p class="mu">{{ \App\Pricing\Money::format($row['save'] * 12) }} a year</p>
                                    @else
                                        <p class="mu" style="margin-top:8px">About the same at this volume. See every volume in the comparison.</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        <p class="mu" style="margin-top:12px;font-size:14px">Savings change with your volume. <a class="link" href="/compare/">See the full comparison</a>, or pick your platform above for its details.</p>
                    </div>
                @endif
                <div class="cd pad mig-else">
                    <h2 class="d" style="font-size:20px">Moving from somewhere else?</h2>
                    <p class="mu" style="margin-top:6px">A custom build, Shopify, a developer who’s gone quiet? If you can export your customers, we can move you. <a class="link" href="/contact/">Tell us about your site →</a></p>
                </div>
            @else
                <div class="mig-panel g2">
                    <div class="cd pad">
                        <h2 class="d" style="font-size:24px">About {{ $p['name'] }}</h2>
                        <p class="mu" style="margin-top:8px">{{ $p['about'] }}</p>
                        <h3 style="margin-top:18px;font-size:16px">{{ $current === 'wordpress' ? 'What it costs to run' : 'Its published pricing' }}</h3>
                        <dl class="kv">
                            @foreach ($p['published'] as [$k, $v])<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endforeach
                        </dl>
                        @if ($current === 'wordpress')
                        <p class="su" style="font-size:13px;margin-top:12px">Costs depend on your plugin, hosting and developer. Example plugin: <a class="link" href="{{ $p['site'] }}" rel="noopener nofollow" target="_blank">Competitions for WooCommerce</a>, checked {{ \App\Marketing\MarketingContent::checkedOn($p['checked']) }}.</p>
                        @else
                        <p class="su" style="font-size:13px;margin-top:12px">As published on <a class="link" href="{{ $p['site'] }}" rel="noopener nofollow" target="_blank">{{ parse_url($p['site'], PHP_URL_HOST) }}</a>, checked {{ \App\Marketing\MarketingContent::checkedOn($p['checked']) }}. Prices can change, so check their site for the latest.</p>
                        @endif
                    </div>
                    <div class="cd pad mig-ours">
                        <h2 class="d" style="font-size:24px">On RaffleLabs</h2>
                        <p style="margin-top:8px"><span class="price d" style="font-size:40px">{{ $monthly }}</span><span class="mu"> /month</span></p>
                        <p class="mu">plus {{ $perOrder }} per paid order. Free postal entries and site-credit orders don’t count.</p>
                        <ul style="margin-top:14px" class="stack-s">
                            <li class="check">Free to set up yourself, or {{ $content->package('we_build')['setup_price'] ?? 'quoted' }} for us to build it</li>
                            <li class="check">Every feature on every site</li>
                            <li class="check">Cashflows or DNA Payments</li>
                            <li class="check">Draws your players can verify</li>
                        </ul>
                        <p class="su" style="font-size:13px;margin-top:12px">{{ $content->catalog()['vat_inclusive'] ? 'Our prices include VAT.' : 'Our prices exclude VAT.' }}</p>
                    </div>
                </div>

                @if ($theirs && $ours)
                    <div class="cd pad" style="margin-top:20px">
                        <h2 class="d" style="font-size:22px">What you’d pay each month</h2>
                        <p class="mu" style="margin-top:6px">Platform fees at different numbers of paid orders.</p>
                        <x-mk.fee-table :only="$theirs" :caption="'Monthly platform fees: RaffleLabs and '.$p['name']" />
                        <p style="margin-top:8px"><a class="link" href="/compare/">Compare every platform →</a></p>
                    </div>
                @endif

                <div class="sh left" style="margin:48px 0 20px"><h2 class="d">What you get when you switch</h2></div>
                <div class="g4">
                    @foreach ($p['reasons'] as [$t, $d])<div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>@endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">What we bring across</h2>@if (! $hub)<p class="mu">{{ $p['export'] }}</p>@endif</div>
            <div class="g3">@foreach ($m['moves'] as [$t, $d])<div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>@endforeach</div>
        </div>
    </section>

    <section class="s" id="steps" style="scroll-margin-top:90px">
        <div class="w">
            <div class="sh"><span class="pill">The switch</span><h2 class="d">How the move works</h2><p class="mu">Planned around your draws, so your players barely notice.</p></div>
            <ol class="timeline">
                @foreach ($m['steps'] as $i => [$t, $d, $when])
                    <li class="cd pad"><span class="num d">0{{ $i + 1 }}</span><div><p class="when">{{ $when }}</p><h3>{{ $t }}</h3><p class="mu">{{ $d }}</p></div></li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Why competition businesses choose RaffleLabs</h2></div>
            <div class="g3">
                @foreach ($m['why'] as [$t, $d, $href])
                    <a href="{{ $href }}" class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p><p class="link" style="margin-top:10px;font-size:14px">Learn more →</p></a>
                @endforeach
            </div>
        </div>
    </section>

    <x-mk.testimonials :only="['pitlane-comps']" title="Switching to RaffleLabs, in a client’s words" />

    <x-mk.faq :faqs="$faqs" :open="0" :title="$hub ? 'Migration questions' : 'Moving from '.$p['name'].': your questions'" />
    <x-mk.cta :title="$hub ? 'Ready to make the move?' : 'Ready to move from '.$p['name'].'?'" text="Book a free 30-minute migration call. We’ll look at your current site and give you a plan and a go-live date." />
</x-mk.layout>
