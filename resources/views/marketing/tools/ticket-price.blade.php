@php
    use App\Marketing\Calculators;
    use App\Pricing\Money;
    $plan = $content->plan();
    $perOrder = (int) ($plan['per_order_fee_pence'] ?? 0);
    $d = ['prize' => 100000, 'price' => 99, 'tickets' => 2000, 'tpo' => 5, 'card' => 0, 'marketing' => 0];
    $r = Calculators::ticket($d['prize'], $d['price'], $d['tickets'], $perOrder, $d['card'], $d['tpo'], $d['marketing']);
    $gbp = fn (int $p) => ($p < 0 ? '−' : '').Money::format(abs($p));
    $pounds = fn (int $p) => number_format($p / 100, 2, '.', '');
    $faqs = [
        ['How many tickets do I need to sell to break even?', 'Divide the prize cost (plus any marketing for that competition) by what you keep from each ticket after card and platform fees. The calculator does this for you and rounds up, because you can’t sell part of a ticket.'],
        ['What’s a good ticket price for a competition?', 'There’s no single right price. Work back from your prize and from how many tickets your audience can realistically buy before the draw: a lower price with more tickets needs a bigger audience, a higher price with fewer tickets needs a prize people really want.'],
        ['Does the calculator include VAT?', 'It uses the figures you enter. Ask your accountant how VAT applies to your ticket income and costs, and enter costs as you actually pay them.'],
    ];
@endphp
<x-mk.layout title="Competition Ticket Price and Break-even Calculator | RaffleLabs"
    description="Free calculator for UK prize competitions: enter your prize, ticket price and ticket numbers to see income, fees, profit and how many tickets you must sell to break even."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs), ['@type' => 'WebApplication', 'name' => 'Ticket price and break-even calculator', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Any', 'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'GBP'], 'url' => 'https://'.config('platform.marketing_host').$path]]"
    :breadcrumbs="[['Tools', '/tools/'], ['Ticket price calculator', $path]]">
    <x-mk.page-hero eyebrow="Free tool" title="Ticket price and break-even calculator"
        lead="Enter a prize, a ticket price and how many tickets you’ll sell to see what a competition takes, what it costs and how many tickets you need to sell before it makes money." />
    <section class="s" style="padding-top:28px">
        <div class="w">
            <form class="calc cd pad" data-calc="ticket" data-per-order="{{ $perOrder }}" onsubmit="return false">
                <div class="calc-in">
                    <div class="field"><label for="c-prize">Prize cost (£)</label><input id="c-prize" class="input" type="number" inputmode="decimal" min="0" step="0.01" name="prize" value="{{ $pounds($d['prize']) }}"></div>
                    <div class="field"><label for="c-price">Ticket price (£)</label><input id="c-price" class="input" type="number" inputmode="decimal" min="0.01" step="0.01" name="price" value="{{ $pounds($d['price']) }}"></div>
                    <div class="field"><label for="c-tickets">Maximum tickets</label><input id="c-tickets" class="input" type="number" inputmode="numeric" min="1" step="1" name="tickets" value="{{ $d['tickets'] }}"></div>
                    <div class="field"><label for="c-tpo">Average tickets per order</label><input id="c-tpo" class="input" type="number" inputmode="numeric" min="1" step="1" name="tpo" value="{{ $d['tpo'] }}"></div>
                    <div class="field"><label for="c-card">Card fees (% of sales)</label><input id="c-card" class="input" type="number" inputmode="decimal" min="0" max="100" step="0.01" name="card" value="{{ $d['card'] }}"><span class="su calc-hint">From your payment provider’s quote</span></div>
                    <div class="field"><label for="c-fee">Platform fee per order (£)</label><input id="c-fee" class="input" type="number" inputmode="decimal" min="0" step="0.01" name="fee" value="{{ $pounds($perOrder) }}"><span class="su calc-hint">RaffleLabs: {{ $plan['per_order_fee'] ?? 'Price coming soon' }}</span></div>
                    <div class="field"><label for="c-marketing">Marketing for this competition (£)</label><input id="c-marketing" class="input" type="number" inputmode="decimal" min="0" step="0.01" name="marketing" value="{{ $pounds($d['marketing']) }}"></div>
                </div>
                <div class="calc-out" aria-live="polite">
                    <p class="su">If it sells out</p>
                    <p class="calc-big" data-out="profit">{{ $gbp($r['profit']) }}</p>
                    <p class="mu">left after the prize and fees</p>
                    <dl class="kv calc-kv">
                        <div><dt>Ticket income</dt><dd data-out="income">{{ $gbp($r['income']) }}</dd></div>
                        <div><dt>Prize and costs</dt><dd data-out="costs">{{ $gbp($r['costs']) }}</dd></div>
                        <div><dt>Break-even</dt><dd data-out="break_even">{{ $r['break_even'] !== null ? number_format($r['break_even']).' tickets ('.round($r['break_even_share'] * 100).'%)' : 'Not reached even at sell-out' }}</dd></div>
                        <div><dt>If 75% sell</dt><dd data-out="at75">{{ $gbp($r['at'][75]) }}</dd></div>
                        <div><dt>If 50% sell</dt><dd data-out="at50">{{ $gbp($r['at'][50]) }}</dd></div>
                    </dl>
                </div>
            </form>
            <p class="su" style="margin-top:10px;font-size:13px">An illustration, not financial advice. It leaves out your fixed monthly costs (such as a platform’s monthly fee), postage, VAT and tax.</p>

            <article class="prose" style="max-width:760px;margin-top:40px">
                <h2>How the calculator works</h2>
                <p>Every competition follows the same sum. Your income is the number of tickets sold times the ticket price. From that you pay the prize, a card fee on every payment, your platform’s fee on every paid order and whatever you spent promoting that competition. What’s left goes towards your monthly running costs and, eventually, profit.</p>
                <p>The break-even figure is the number of tickets you need to sell before that sum turns positive. The calculator works out what you keep from each ticket after card and platform fees, divides the prize and marketing cost by it, and rounds up. If what you keep per ticket is less than nothing, or the break-even point is higher than your maximum tickets, it tells you the competition can’t break even as set up.</p>
                <h2>Why break-even matters more than profit at sell-out</h2>
                <p>Profit at sell-out is the best case. The government’s <a class="link" href="/guides/prize-draw-voluntary-code/">Voluntary Code</a> says operators shouldn’t cut a prize, extend the end date or cancel a draw because tickets haven’t sold, so the prize cost is fixed whatever happens. A competition that needs 90% of its tickets to sell before it breaks even is a big risk for a new site; one that breaks even at 50% leaves room for a slow week.</p>
                <p>That’s why the calculator also shows what happens at 75% and 50% sold. If the 50% figure is a loss you couldn’t comfortably absorb, try a smaller prize, fewer tickets at a higher price, or more tickets at a lower price, and watch how the break-even point moves.</p>
                <h2>Choosing the numbers to enter</h2>
                <ul>
                    <li><strong>Prize cost</strong> is what the prize costs you, including delivery, not its retail price.</li>
                    <li><strong>Average tickets per order</strong> matters because platform fees are usually charged per order, not per ticket. If players typically buy five tickets at a time, enter 5.</li>
                    <li><strong>Card fees</strong> vary by provider and are usually quoted after they review your business. Use your quote, or leave it at zero to see the figure before card fees. See <a class="link" href="/guides/payment-gateways-for-competition-websites/">payment gateways for competition websites</a>.</li>
                    <li><strong>Marketing</strong> is anything you spent to sell this competition: ads, giveaways or influencer fees.</li>
                </ul>
                <h2>What it leaves out</h2>
                <p>The calculator looks at one competition at a time. It doesn’t include your fixed monthly costs, such as a platform’s monthly fee, accountancy or your own time, or any VAT and tax. Use it to compare set-ups side by side, then add your fixed costs across a month of competitions. Our guide to <a class="link" href="/guides/cost-to-start-a-competition-business/">what it costs to start a competition business, and whether they make money</a> walks through the whole picture, and <a class="link" href="/guides/competition-website-cost/">what a competition website costs</a> compares platform fees.</p>
                <p>RaffleLabs builds pay-monthly websites for UK prize competition and raffle businesses. Free postal entries and orders paid entirely with site credit don’t count towards our per-order fee, so they don’t appear here as costs. To check your players’ chances instead, try the <a class="link" href="/tools/odds-calculator/">odds calculator</a>, or see <a class="link" href="/tools/">all our free tools</a>.</p>
            </article>
        </div>
    </section>
    <x-mk.faq :faqs="$faqs" />
    <x-mk.cta title="Want to run the numbers with us?" text="Book a free 30-minute demo and we’ll look at prices, ticket numbers and fees for your first competitions." />
</x-mk.layout>
