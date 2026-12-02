@php($plans = $content->catalog()['plans'])
@php($faqs = [
    ['How is the pay-monthly platform different from a done-for-you build?', 'On the platform you set up and run your own site in our builder and pay monthly, plus a small fee per order. With a done-for-you package we design, build and host it for you for a one-off setup fee.'],
    ['Can I use my own domain?', 'Yes. Your site starts on a free address, and you can connect your own domain at any time. Secure certificates are set up for you.'],
    ['How are winners drawn?', 'Every draw runs on Verity: it’s locked in before tickets go on sale and the winner comes from a public random beacon, so anyone can check the result.'],
    ['Which payment provider does it use?', 'Card payments go through your own Cashflows account, with Apple Pay and Google Pay. You can try your whole site with the built-in test checkout first.'],
    ['Can I move to a done-for-you build later?', 'Yes. Talk to us and we’ll plan it with you.'],
])
<x-mk.layout title="Prize Competition Website Builder | Pay Monthly | RaffleLabs"
    description="Build your own prize competition website and pay monthly: your brand, verified draws, instant wins, discount codes and card payments. Start free."
    :path="$path" :schema="[$content->platformSchema(), \App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Platform', '/platform/']]">
    <section class="hero">
        <div class="w">
            <span class="pill">New · Pay monthly</span>
            <h1 class="d">Prize competition website builder</h1>
            <p class="lead mu">Launch your own competition site in an afternoon: pick your colours, add your competitions and start selling, with draws anyone can verify.</p>
            <div class="ctas"><a href="https://{{ config('platform.app_host') }}/get-started" class="btn btn-lime btn-lg">Start your site</a><a href="/pricing/#monthly" class="btn btn-lg">See plans</a></div>
        </div>
    </section>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Everything a competition business needs</h2></div>
            <div class="g3">
                @foreach ([
                    ['Your brand, your site', 'One brand colour drives buttons, prices and frames; choose fonts, corners and your logo, and preview it live.'],
                    ['Verified draws', 'Automatic draws at close, or live on stream, from a public random beacon. Players can check every result.'],
                    ['Instant wins', 'Hidden among the ticket numbers before sales open, revealed as soon as tickets are bought.'],
                    ['Card payments', 'Your own Cashflows account, with Apple Pay and Google Pay, plus a test checkout to try it first.'],
                    ['Offers that sell', 'Sale prices, multi-buy bundles, discount codes and refer a friend.'],
                    ['Player accounts', 'Tickets, wins, site credit, spending limits and breaks, all in their account.'],
                    ['Free postal entry', 'A postal entry page and route on every site, as UK prize competitions need.'],
                    ['Reports', 'Sales by day, best-selling competitions and what your offers cost.'],
                    ['Your own domain', 'Start on a free address and connect your own whenever you like.'],
                ] as [$t, $d])
                    <div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>
                @endforeach
            </div>
        </div>
    </section>
    @if ($plans)
        <section class="s">
            <div class="w">
                <div class="sh"><h2 class="d">One simple price</h2><p class="mu">Every feature on every site. Free to set up yourself, and no charge until your site goes live.</p></div>
                <div class="g3">@foreach ($plans as $plan)<div class="cd pad tile"><h3 style="margin-top:0">{{ $plan['name'] }}</h3><p class="d" style="font-size:28px;font-weight:800">{{ $plan['monthly_price'] }}@if ($plan['monthly_price_pence'] !== null)<span class="mu" style="font-size:15px;font-weight:500"> /month</span>@endif</p>@if ($plan['per_order_fee_pence'] !== null)<p class="mu">plus {{ $plan['per_order_fee'] }} per paid order</p>@endif @if ($plan['description'])<p class="mu">{{ $plan['description'] }}</p>@endif</div>@endforeach</div>
                <p style="text-align:center;margin-top:18px"><a class="link" href="/pricing/">See pricing →</a> · <a class="link" href="/docs/">Read the help docs →</a></p>
            </div>
        </section>
    @endif
    <section class="s"><div class="w"><div class="band"><div><h2 class="d">Rather we built it for you?</h2><p class="mu" style="margin-top:8px">We can set your site up from our template, or design one just for you.</p></div><a href="/pricing/#we_build" class="btn btn-lg">Setup options</a></div></div></section>
    <x-mk.testimonials :only="['vaultnine']" title="Built for busy draw days" />
    <x-mk.reading path="/platform/" />
    <x-mk.faq :faqs="$faqs" :open="0" />
</x-mk.layout>
