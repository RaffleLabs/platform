<?php

/*
| The RaffleLabs website's words, in one place, so every page states the same facts (SEO plan: "use the same
| facts everywhere"). Prices are NOT here: they come from the live catalogue (Plans & add-ons in the admin).
| Placeholders like {starter_price} are filled in from the catalogue by App\Marketing\MarketingContent.
*/

return [
    'company' => [
        'brand' => 'RaffleLabs',
        'legal_name' => 'StartPoint Web Design Ltd',
        'company_number' => '15611247',
        'address' => '75 Pinders Road, Hastings, England, TN35 5HE',
        'email' => 'info@rafflelabs.co.uk',
        'definition' => 'RaffleLabs builds prize competition and raffle websites for UK operators, either done for you or on a pay-monthly platform.',
        'socials' => [],
    ],

    // The nine questions repeated on the home, features and pricing pages (the site's strongest long-tail content).
    'faqs' => [
        ['What does RaffleLabs build?', 'We build prize competition and raffle websites. Choose the Starter package for a proven template, Growth for instant wins and player wallets from day one, a fully bespoke platform designed around your business, or build it yourself on our pay-monthly platform.'],
        ['How much does a competition website cost?', 'Starter is {starter_price} setup, then {hosting} a month. Growth is {growth_price} setup{growth_was}, then {hosting} a month, and adds instant wins and player wallets. Bespoke is priced to your requirements, then {hosting} a month. There are no per-order fees on our done-for-you packages.'],
        ['I’m starting a brand-new competition business – can you help me launch from scratch?', 'Yes. Starter is built for new businesses and we guide you through the features and going live. If you want instant wins and site credit from the start, choose Growth.'],
        ['Can you migrate my existing competition site to a new platform?', 'Yes. We plan the move around your existing draws, customers and data, onto Starter, Growth or a bespoke build.'],
        ['What features come as standard?', 'Starter includes a template design and build, live draw winner reveal, auto draws, discount codes, responsible-play controls, an admin dashboard with reporting, payment gateway setup and a Facebook (Meta) RMG licence application. Growth adds instant wins, site credit and player wallets, and bolt-ons are available as you grow.'],
        ['How are draws and winners chosen?', 'Draws run from your admin dashboard: scheduled auto draws, live winner reveals on stream, or instant wins. Every draw is made by Verity, our verifiable draw engine, so players can check any result for themselves.'],
        ['How long does it take to build and launch?', 'Starter and Growth sites usually go live within a few weeks. Bespoke builds take longer, and we give you a timeline once we’ve reviewed your requirements. Priority Build is available if you need to launch sooner.'],
        ['Do you host the website, or do I?', 'We host and manage Starter and Growth sites for you. Hosting it yourself is only available with a bespoke build.'],
        ['Will my platform be compliant with UK prize-competition rules?', 'Our platforms support compliant models, including free postal entry routes and responsible-play limits, and every package includes a Meta RMG licence application. Take your own legal advice on your specific competitions.'],
    ],

    'features' => [
        ['scale', 'Built specifically to scale', 'Lightweight pages and a platform built for launch-day traffic spikes and big draw nights.'],
        ['instant-wins', 'Instant wins', 'Reveal-and-win prizes alongside your main draws, played as branded mini games.'],
        ['site-credit', 'Site credit', 'Player wallets: credit prizes, refunds and rewards that bring winners back to play again.'],
        ['payments', 'Secure payment gateway', 'PCI-compliant hosted checkout with fraud protection, Apple Pay and Google Pay.'],
        ['admin', 'Easy to use admin', 'Launch competitions, run draws, manage winners and customers from one dashboard.'],
        ['analytics', 'Built-in analytics', 'Sales by day, best-selling competitions, orders, customers and what offers cost you.'],
        ['compliance', 'Fully compliant', 'Designed around UK prize-competition rules, with free postal entry on every competition.'],
        ['play-safe', 'Play safe limits', 'Spending limits, cool-off periods and self-exclusion that players control themselves.'],
    ],

    'hosting' => [
        ['Deployment', 'Updates go live without downtime.'],
        ['Backups', 'Automated backups of your site and data.'],
        ['Uptime', 'Hosting and monitoring sized for traffic spikes.'],
        ['Email', 'Order confirmations and winner emails delivered reliably.'],
        ['General support', 'Day-to-day help when you need it.'],
        ['Dedicated support', 'A named contact and priority response (bolt-on).'],
    ],

    'games' => [
        ['classic', 'Classic', 'Ticket numbers roll like a departure board, then land on the result.'],
        ['scratch', 'Scratch Card', 'Scratch away branded foil with a finger or mouse, or tap to reveal instantly.'],
        ['slots', 'Slots', 'One spin per ticket, with no near-miss teasing on losing spins.'],
        ['bingo', 'Bingo Cards', 'Every ticket gets a card and numbers are called until a line lands, or doesn’t.'],
        ['balloon-pop', 'Balloon Pop', 'One labelled balloon per ticket, so a pick never seems to change the result.'],
        ['gems', 'Gems', 'Two hammer strikes open each stone. Works by touch or keyboard.'],
        ['plinko', 'Plinko', 'Slide the chute and drop a puck per ticket. The result was settled at checkout.'],
        ['wheel', 'Spin the Wheel', 'A WIN / NO WIN wheel, one spin per ticket, with no unwon prizes dangled.'],
    ],

    'steps' => [
        ['Contact our team', 'Tell us about your competition business, or book a live demo.'],
        ['Discuss your requirements', 'We agree the package, features, payments and licensing you need.'],
        ['We bring your ideas to life', 'We design and build your site, set up payments and apply for your RMG licence.'],
        ['Launch', 'We host and manage Starter and Growth sites. Bespoke builds can be self-hosted.'],
    ],

    // Case studies: /portfolio/{slug}/. Add a screenshot at public/images/portfolio/{slug}.jpg to show it.
    'portfolio' => [
        'topnotch-superior-prizes' => ['name' => 'Topnotch & Superior Prizes', 'url' => null, 'summary' => 'Home makeovers, landscaping, tools, tech and cash prizes, launched from scratch with round-the-clock support.', 'services' => ['Website build', 'Instant wins', 'Launch support', 'Ongoing support']],
        '74-competitions' => ['name' => '74 Competitions', 'url' => null, 'summary' => 'A bold, high-energy competition site with instant wins, built to the owner’s specification.', 'services' => ['Website build', 'Instant wins']],
        'ftp-competitions' => ['name' => 'FTP Competitions', 'url' => null, 'summary' => 'Weekly sport, lifestyle and cash prizes, with capped ticket numbers and live draws.', 'services' => ['Website build']],
        'wild-win' => ['name' => 'Wild Win', 'url' => null, 'summary' => 'A self-built mock-up turned into a polished, launch-ready competition site in a couple of weeks.', 'services' => ['Website build', 'Launch support', 'Legal & licensing']],
        'ca-competitions' => ['name' => 'CA Competitions', 'url' => 'https://cacompetitions.co.uk', 'summary' => 'Built for Callum Abroad and live within a week of the first call. The first competition sold out.', 'services' => ['Website build', 'Payments', 'Launch support']],
        'pitlane-comps' => ['name' => 'Pitlane Comps', 'url' => null, 'summary' => 'A clean, professional rebuild after a poor experience with a previous developer.', 'services' => ['Website build', 'Migration']],
        'vaultnine' => ['name' => 'VaultNine Competitions', 'url' => 'https://vaultninecompetitions.co.uk', 'summary' => 'A competition platform built from the ground up, with instant wins and site credit, that handles busy draw days.', 'services' => ['Website build', 'Instant wins', 'Site credit']],
    ],

    'volumes' => ['Startup business', '£0 – £5,000', '£5,000 – £20,000', '£20,000 – £50,000', '£50,000+'],
];
