@php($site = 'https://'.config('platform.marketing_host'))
@php($c = $content->get('company'))
@php($plan = $content->plan())
# RaffleLabs

> {{ $c['definition'] }}

RaffleLabs is a trading name of {{ $c['legal_name'] }} (company no. {{ $c['company_number'] }}), England & Wales. Contact: {{ $c['email'] }}.

## Pricing
- [Pricing]({{ $site }}/pricing/): every site is {{ $plan['monthly_price'] ?? '' }}/month plus {{ $plan['per_order_fee'] ?? '' }} per paid order. Setup: do it yourself (free), we build it ({{ $content->package('we_build')['setup_price'] ?? '' }}), bespoke design ({{ $content->package('bespoke_design')['setup_price'] ?? '' }}), bespoke features (quoted).
- [Features]({{ $site }}/features/): instant wins, player wallets and site credit, secure payments, admin, analytics, play-safe limits.
- [Mini games]({{ $site }}/mini-games/): eight instant-win reveal games, results settled at checkout.
- [Portfolio]({{ $site }}/portfolio/): competition sites RaffleLabs has launched.

## Pay-monthly platform
- [Platform]({{ $site }}/platform/): build your own competition site, pay monthly.
- [Verifiable draws]({{ $site }}/verity/): how Verity draws winners from a public random beacon that anyone can check.
- [Moving from RaffleX]({{ $site }}/migrate-from-rafflex/)

## Services for any competition business
- [Payment gateway]({{ $site }}/payment-gateway/): merchant accounts for prize competitions.
- [META RMG licensing]({{ $site }}/licensing/): approval to advertise on Facebook and Instagram, done for you.
- [Funding]({{ $site }}/funding/): revenue-based funding repaid from card sales.
- [For influencers]({{ $site }}/influencers/)

## Contact
- [Book a live demo]({{ $site }}/book-a-demo/)
- [Contact]({{ $site }}/contact/)
