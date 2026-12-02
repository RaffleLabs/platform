@php
    use App\Marketing\Calculators;
    $d = ['tickets' => 2000, 'sold' => 2000, 'mine' => 10, 'main' => 1, 'instant' => 20];
    $r = Calculators::odds($d['tickets'], $d['sold'], $d['mine'], $d['main'], $d['instant']);
    $pct = fn (float $c) => $c <= 0 ? '0%' : ($c < 0.001 ? '<0.1%' : rtrim(rtrim(number_format($c * 100, $c < 0.1 ? 2 : 1), '0'), '.').'%');
    $faqs = [
        ['How do you work out the odds of winning a competition?', 'For a main draw with one winner, divide the tickets you hold by the tickets sold. Ten tickets in a sold-out 2,000-ticket draw is 10 in 2,000, or 1 in 200. With more than one prize, or instant wins spread across all the tickets, the calculator works out the chance of winning at least one.'],
        ['Do I need to show the odds on my competitions?', 'The government’s Voluntary Code asks operators to show the likelihood of winning and how prizes are allocated where possible, with maximum ticket numbers as one example. Showing the maximum tickets on every competition lets players work it out.'],
        ['Does a free postal entry have the same odds?', 'It should. For a draw to stay outside lottery rules, free entries must be treated exactly like paid ones when prizes are given out, so each valid postal entry has the same chance as a paid ticket.'],
    ];
@endphp
<x-mk.layout title="Competition Odds Calculator: Your Chance of Winning | RaffleLabs"
    description="Free odds calculator for UK prize competitions: work out the chance of winning a main draw or an instant win from the tickets sold and the tickets you hold."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs), ['@type' => 'WebApplication', 'name' => 'Competition odds calculator', 'applicationCategory' => 'UtilitiesApplication', 'operatingSystem' => 'Any', 'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'GBP'], 'url' => 'https://'.config('platform.marketing_host').$path]]"
    :breadcrumbs="[['Tools', '/tools/'], ['Odds calculator', $path]]">
    <x-mk.page-hero eyebrow="Free tool" title="Competition odds calculator"
        lead="Work out the chance of winning a competition’s main draw or an instant win, from how many tickets are sold and how many you hold. Useful for players, and for operators showing clear odds." />
    <section class="s" style="padding-top:28px">
        <div class="w">
            <form class="calc cd pad" data-calc="odds" onsubmit="return false">
                <div class="calc-in">
                    <div class="field"><label for="o-tickets">Maximum tickets</label><input id="o-tickets" class="input" type="number" inputmode="numeric" min="1" step="1" name="tickets" value="{{ $d['tickets'] }}"></div>
                    <div class="field"><label for="o-sold">Tickets sold (including free entries)</label><input id="o-sold" class="input" type="number" inputmode="numeric" min="1" step="1" name="sold" value="{{ $d['sold'] }}"></div>
                    <div class="field"><label for="o-mine">Tickets you hold</label><input id="o-mine" class="input" type="number" inputmode="numeric" min="0" step="1" name="mine" value="{{ $d['mine'] }}"></div>
                    <div class="field"><label for="o-main">Main-draw prizes</label><input id="o-main" class="input" type="number" inputmode="numeric" min="0" step="1" name="main" value="{{ $d['main'] }}"></div>
                    <div class="field"><label for="o-instant">Instant-win prizes</label><input id="o-instant" class="input" type="number" inputmode="numeric" min="0" step="1" name="instant" value="{{ $d['instant'] }}"><span class="su calc-hint">Spread across all the tickets</span></div>
                </div>
                <div class="calc-out" aria-live="polite">
                    <p class="su">Chance of winning the main draw</p>
                    <p class="calc-big" data-out="main">{{ Calculators::oneIn($r['main']) }}</p>
                    <p class="mu" data-out="main_pct">{{ $pct($r['main']) }}</p>
                    <dl class="kv calc-kv">
                        <div><dt>At least one instant win</dt><dd data-out="instant">{{ Calculators::oneIn($r['instant']) }} ({{ $pct($r['instant']) }})</dd></div>
                    </dl>
                </div>
            </form>
            <p class="su" style="margin-top:10px;font-size:13px">Assumes every ticket has the same chance, as it must for paid and free entries alike, and that instant wins are spread at random across all the tickets.</p>

            <article class="prose" style="max-width:760px;margin-top:40px">
                <h2>How the odds are worked out</h2>
                <p>In a draw with one winner, every ticket has the same chance, so your chance is the number of tickets you hold divided by the number of tickets in the draw. Ten tickets in a competition that sold 2,000 is 10 in 2,000, which is 1 in 200 or 0.5%.</p>
                <p>When there’s more than one prize, the calculator works out the chance of winning at least one of them. It does this by working out the chance that none of your tickets is picked, then taking that away from 1. Instant wins work the same way: if 20 of 2,000 tickets carry an instant prize and you hold 10 tickets, the chance that at least one of yours is a winner is about 1 in 10.</p>
                <h2>Why tickets sold matters</h2>
                <p>A main draw is made from the tickets actually sold, so your chance is better if a competition doesn’t sell out. That’s why competitions show the maximum number of tickets: it tells you the worst case. Instant wins are different: the winning ticket numbers are usually set across all the tickets before sales start, so the calculator uses the maximum tickets for them.</p>
                <h2>Odds and the rules</h2>
                <p>The government’s <a class="link" href="/guides/prize-draw-voluntary-code/">Voluntary Code for prize draw operators</a> asks operators to show players their likelihood of winning and how prizes are allocated, where possible, before they enter. Showing the maximum number of tickets on every competition is the simplest way to do it. The code also asks for draws that are run by an independent person or a verifiably random, auditable process.</p>
                <p>For a free draw to stay outside lottery rules, free postal entries must be treated exactly like paid tickets when prizes are given out, so a postal entry has the same chance as any other ticket. See <a class="link" href="/guides/free-entry-route-and-skill-questions/">free entry routes and skill questions</a> for the detail.</p>
                <h2>For operators</h2>
                <p>Odds also shape how a competition sells. A huge prize with tens of thousands of tickets can look exciting but give each player a very long chance; smaller prizes with fewer tickets give regular players a realistic chance and keep them coming back. Use this alongside the <a class="link" href="/tools/ticket-price-calculator/">ticket price and break-even calculator</a> (or any of our <a class="link" href="/tools/">free tools</a>) to find a set-up that’s fair to players and still pays. Our guide to <a class="link" href="/guides/cost-to-start-a-competition-business/">what it costs to start a competition business</a> explains how prize size, ticket numbers and sell-through fit together.</p>
                <p>RaffleLabs builds pay-monthly websites for UK prize competition and raffle businesses. Every RaffleLabs competition shows its maximum tickets, and draws run on <a class="link" href="/verity/">Verity</a>, which publishes how each winner was picked.</p>
            </article>
        </div>
    </section>
    <x-mk.faq :faqs="$faqs" />
    <x-mk.cta />
</x-mk.layout>
