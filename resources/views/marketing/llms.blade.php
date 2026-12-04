@php($site = 'https://'.config('platform.marketing_host'))
@php($c = $content->get('company'))
@php($plan = $content->plan())
@php($m = $content->migrations())
# RaffleLabs

> {{ $c['definition'] }}

RaffleLabs is a trading name of {{ $c['legal_name'] }} (company no. {{ $c['company_number'] }}), England & Wales. Contact: {{ $c['email'] }}.

## Key facts
- Build packages (our main offer): Starter {{ $content->package('starter')['setup_price'] ?? '' }} to set up, Growth {{ $content->package('growth')['setup_price'] ?? '' }} to set up (adds instant wins, site credit and player wallets), Bespoke priced to requirements; all then {{ $content->package('starter')['hosting_monthly'] ?? '' }} a month hosting and support, with 0p per order.
- Custom platforms: we design and build bespoke competition platforms that the client owns outright once paid for (code, design and data), with no per-order fees from us. Priced to the brief. Optional hosting and support, or hand-over to the client's own hosting.
- Pay-monthly platform price: every site is {{ $plan['monthly_price'] ?? '' }} a month plus {{ $plan['per_order_fee'] ?? '' }} per paid order, every feature included ({{ $content->catalog()['vat_inclusive'] ? 'including VAT' : 'excluding VAT' }}). Free postal entries and orders paid with site credit don't count. Rolling monthly, 30 days' notice. No monthly charge until a site goes live.
- Setup: build it yourself (free), we build it from our template ({{ $content->package('we_build')['setup_price'] ?? '' }}), bespoke design ({{ $content->package('bespoke_design')['setup_price'] ?? '' }}), bespoke features (quoted).
- Draws: every draw runs on Verity, which locks the entries before the draw and picks the winner from a public random beacon, so players can verify results.
- Payments: Cashflows or DNA Payments, embedded checkout, Apple Pay and Google Pay. Credit cards are refused on instant-win competitions and capped at £250 per player per month, as the government's Voluntary Code asks.
- Compliance: free postal entry on every competition, 18+ checks, spending limits, cool-off periods and self-exclusion.
- Extras: help with payment gateway approval, Meta RMG licensing (advertising on Facebook and Instagram, {{ collect($content->catalog()['addons'])->firstWhere('key', 'rmg_licensing')['price'] ?? '' }} done for you) and funding.

## Pages
- [Custom competition platforms you own]({{ $site }}/custom-platforms/)
- [Pricing]({{ $site }}/pricing/)
- [Competition website builder (platform)]({{ $site }}/platform/)
- [Features]({{ $site }}/features/): instant wins, player wallets and site credit, secure payments, admin, analytics, play-safe limits.
- [Instant-win mini games]({{ $site }}/mini-games/)
- [Game studio: play every instant-win game]({{ $site }}/games/)
- [Help docs: how to run your site on RaffleLabs]({{ $site }}/docs/) (every page is also available as Markdown at /docs/{page}.md)
- [Verifiable draws (Verity)]({{ $site }}/verity/)
- [Portfolio]({{ $site }}/portfolio/)
@foreach ($content->get('portfolio') as $slug => $p)
  - [{{ $p['name'] }} case study]({{ $site }}/portfolio/{{ $slug }}/): {{ $p['summary'] }}
@endforeach
- [Payment gateway]({{ $site }}/payment-gateway/), [META RMG licensing]({{ $site }}/licensing/), [Funding]({{ $site }}/funding/), [For influencers]({{ $site }}/influencers/)

## Moving to RaffleLabs
- [How migration works]({{ $site }}/migrate/): customers, site-credit balances and domain moved for you; live competitions finish on the old platform; switch between draws; usually live within one to two weeks.
@foreach ($m['providers'] as $slug => $p)
- [Moving from {{ $p['name'] }}]({{ $site }}/migrate/{{ $slug }}/): {{ \App\Marketing\MarketingContent::plain($p['lead']) }}
@endforeach
- [Competition website platforms compared]({{ $site }}/compare/): RaffleLabs, RaffleX, CompEngine, Nera Marketing, Zap and WordPress, from published prices (prices last checked {{ app(\App\Marketing\MarketingContent::class)->pricesChecked() }}).

## Guides
@foreach ($content->guides() as $slug => $g)
- [{{ $g['h1'] }}]({{ $site }}/guides/{{ $slug }}/): {{ \App\Marketing\MarketingContent::plain($g['answer']) }}
@endforeach

## Tools and reference
- [Ticket price and break-even calculator]({{ $site }}/tools/ticket-price-calculator/): income, fees, profit and the tickets needed to break even for one competition.
- [Competition odds calculator]({{ $site }}/tools/odds-calculator/): the chance of winning a main draw or an instant win.
- [Prize competition glossary]({{ $site }}/glossary/): {{ count($content->glossary()) }} terms defined, from free draws and lotteries to the Voluntary Code.
- [Guides RSS feed]({{ $site }}/guides/feed.xml)

## Contact
- [Book a live demo]({{ $site }}/book-a-demo/)
- [Contact]({{ $site }}/contact/)
