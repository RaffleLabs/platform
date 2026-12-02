<?php

/*
| Moving to RaffleLabs: /migrate/ and one page per provider (/migrate/{slug}/), plus the /compare/ table.
|
| Other providers' prices are as THEY publish them, with the date we checked (ISO 'checked', per provider and per
| source) and the page we read. QualityGateTest fails once any check is more than 60 days old. Keep them
| factual and dated (comparative advertising must be accurate and checkable), and re-check before changing them.
| Fees are in pence; 'vat' says whether the published figure includes VAT ('inc'), excludes it ('ex') or doesn't say (null).
| RaffleLabs' own prices are never here: they come from the live catalogue.
*/

return [
    // What we bring across, on every move.
    'moves' => [
        ['Your domain', 'Your web address stays yours. We point it at your new site at a quiet moment, so players arrive at the same address.'],
        ['Your customers', 'We import your customer list from your current provider’s export, so players can sign in and carry on.'],
        ['Site-credit balances', 'Where your provider’s export includes balances, we carry them over as site credit and check every total with you before go-live.'],
        ['Your competitions', 'We set up your upcoming competitions, prizes and instant wins on the new site, ready to sell.'],
        ['Your winners', 'Past winners can go on your new winners page, so the proof players look for is still there.'],
        ['Your look', 'Your logo, colours and fonts, on our template or a bespoke design.'],
    ],

    // The switch, step by step (hub and every provider page).
    'steps' => [
        ['Free migration call', 'A 30-minute call. We look at your current site, live competitions, customer numbers and payment provider, and give you a plan and a date.', 'Day 1'],
        ['Build on a preview address', 'Your new site is built on a private address with your branding, competitions and customer list, so you can check every page before anyone else sees it.', 'Week 1–2'],
        ['Payments approved', 'We help you open or connect your Cashflows or DNA Payments account, so card payments are ready before the switch.', 'Alongside the build'],
        ['Test everything', 'Run real journeys with the built-in test checkout: buy tickets, win an instant prize, use site credit. Nothing is charged.', 'Before go-live'],
        ['Switch at a quiet moment', 'Competitions already on sale finish where they are. New ones launch on RaffleLabs, and we point your domain across between draws.', 'Go-live day'],
        ['Settle in', 'We stay close for the first draws on your new site, and your monthly charge only starts once it’s live.', 'First weeks'],
    ],

    // Reasons that apply whoever you’re moving from.
    'why' => [
        ['Draws your players can check', 'Every draw runs on Verity: the entries are locked before the draw and the winner comes from a public random beacon, so any player can check the result for themselves.', '/verity/'],
        ['Built around the government’s code', 'Free postal entry, spending limits and breaks, 18+ checks, no credit cards on instant wins and a £250 monthly credit card limit per player, built in.', '/guides/prize-draw-voluntary-code/'],
        ['A choice of payment providers', 'Take payments through Cashflows or DNA Payments, with the card form embedded in your own checkout, Apple Pay and Google Pay.', '/payment-gateway/'],
        ['Instant wins as games', 'Reveal instant wins as branded mini games, with the result settled at checkout before the game starts.', '/mini-games/'],
        ['Published, simple pricing', 'One monthly price and one small fee per order, every feature on every site, rolling monthly with 30 days’ notice.', '/pricing/'],
        ['More than a website', 'Help with your payment gateway, your Meta RMG licence to advertise on Facebook and Instagram, and funding to grow.', '/licensing/'],
    ],

    'faqs' => [
        ['How long does a migration take?', 'Most moves go live within one to two weeks of our first call. Bespoke designs take longer, and we give you a date once we’ve seen your current site.'],
        ['Will my live competitions be affected?', 'No. Competitions already on sale finish on your current platform, and new ones launch on RaffleLabs. We switch your domain between draws.'],
        ['Do my players need to sign up again?', 'No. We import your customer list, so players sign in with their email address. If your current provider can’t export passwords (most can’t), players set a new one the first time they sign in.'],
        ['What happens to my players’ site credit?', 'Where your provider’s export includes balances, we carry them across as site credit and agree every total with you before go-live.'],
        ['Do I keep my domain?', 'Yes. It stays registered to you. We point it at your new site when you’re ready.'],
        ['Will I lose my Google rankings?', 'Your domain stays the same, so your name and home page keep their history. Competition pages change address on any new platform, so we submit your new sitemap to Google on go-live day to get them found quickly.'],
        ['When do I start paying RaffleLabs?', 'Setting up the site yourself is free, and there’s no monthly charge until your site goes live. If you’d like us to build it, the setup fee is agreed before we start.'],
        ['Can I keep my payment provider?', 'If you already use Cashflows, you can usually connect your existing account. We also support DNA Payments.'],
    ],

    'providers' => [
        'rafflex' => [
            'name' => 'RaffleX',
            'site' => 'https://rafflex.io/',
            'checked' => '2026-12-01',
            'title' => 'Move from RaffleX to RaffleLabs | RaffleX Alternative',
            'description' => 'Thinking of leaving RaffleX? Compare published fees, see what moves across (customers, site credit, domain) and how we switch your site between draws.',
            'h1' => 'Moving from RaffleX',
            'lead' => 'A RaffleX alternative with lower published fees, draws your players can verify and a choice of payment providers. We move your customers, balances and domain between draws.',
            'about' => 'RaffleX is a hosted, no-code platform for UK competition websites. It offers a do-it-yourself plan, a done-for-you build (RaffleXpert) and a Pro plan quoted on a call. Its platform is closed source, and card payments go through Cashflows.',
            'published' => [
                ['RaffleX DIY', '£89 a month (including VAT) plus 17p per order (excluding VAT)'],
                ['RaffleXpert', '£1,999 setup, then £74.17 a month plus 17p per order (excluding VAT)'],
                ['RaffleX Pro', 'Quoted after a discovery call'],
                ['Extra start-up costs it lists', 'A £500 one-off security check for payments, and around £700 + VAT for solicitor-drafted terms'],
            ],
            'reasons' => [
                ['Lower fees per order', 'RaffleX lists 17p per order plus VAT. RaffleLabs is {per_order} per paid order, and free postal entries and site-credit orders don’t count.'],
                ['Two payment providers, not one', 'RaffleX names Cashflows for card payments. On RaffleLabs you can use Cashflows or DNA Payments, so you can compare rates.'],
                ['Verifiable draws', 'Every RaffleLabs draw comes from a public random beacon that players can check, not just an automatic pick.'],
                ['A team behind you', 'Need a hand? We can build the site for you, help with your Meta RMG licence and payment gateway, and stay on hand after launch.'],
            ],
            'export' => 'RaffleX says you can export your customer data as a CSV at any time. That export is what we import.',
            'faqs' => [
                ['Can I move from RaffleX without cancelling my live competitions?', 'Yes. Let your current RaffleX competitions finish there while new ones launch on RaffleLabs, then point your domain across between draws.'],
                ['Is RaffleLabs cheaper than RaffleX?', 'On published prices, yes at every order volume: RaffleX DIY lists £89 a month including VAT plus 17p per order plus VAT, and RaffleLabs is {monthly} a month plus {per_order} per paid order. Check both sites for current prices.'],
                ['Can I use Cashflows on RaffleLabs?', 'Yes. Cashflows is supported, with its card form embedded in your checkout, and so is DNA Payments.'],
            ],
        ],
        'compengine' => [
            'name' => 'CompEngine',
            'site' => 'https://compengine.io/',
            'checked' => '2026-12-01',
            'title' => 'Move from CompEngine to RaffleLabs | CompEngine Alternative',
            'description' => 'Comparing CompEngine? See its published fees next to RaffleLabs’, what we move across and how the switch works, with no £200 monthly charge.',
            'h1' => 'Moving from CompEngine',
            'lead' => 'A CompEngine alternative with a lower monthly price, free self-setup and a done-for-you option. We move your customers, balances and domain between draws.',
            'about' => 'CompEngine is a hosted competition platform for UK operators, with three packages: a template build, a zero-upfront plan and a custom design. Every package carries a £200 monthly charge for servers and support, plus a fee per paid order.',
            'published' => [
                ['Template Build', '£999 one-off, then £200 a month plus 5–10p per paid order (excluding VAT)'],
                ['Zero Upfront', 'No build fee, then £200 a month plus 20p per paid order (excluding VAT)'],
                ['Custom Design', '£6,000 one-off, then £200 a month plus 5–10p per paid order (excluding VAT)'],
            ],
            'reasons' => [
                ['A much lower monthly charge', 'CompEngine lists £200 a month plus VAT on every package. RaffleLabs is {monthly} a month, with every feature included.'],
                ['Free to set up yourself', 'Build your site in our builder at no cost, or have us build it from our template for {we_build}.'],
                ['Your choice of payment provider', 'Cashflows or DNA Payments, embedded in your own checkout, so you can compare rates.'],
                ['Meta RMG licensing and funding', 'We help you get approved to advertise on Facebook and Instagram, and can introduce funding to grow.'],
            ],
            'export' => 'CompEngine says operators own their data and can export it. We import that export.',
            'faqs' => [
                ['Is RaffleLabs cheaper than CompEngine?', 'For most operators, yes: CompEngine lists £200 a month plus VAT on every package before order fees, and RaffleLabs is {monthly} a month plus {per_order} per order. At very high volumes CompEngine’s lowest per-order rate can cost less; our comparison table shows where.'],
                ['Can I bring my CompEngine wallets across?', 'Where your export includes cash and site-credit balances, we carry them over as site credit and agree every total with you first.'],
                ['Does RaffleLabs have verifiable draws?', 'Yes. Every draw runs on Verity, using a public random beacon that anyone can check.'],
            ],
        ],
        'wordpress' => [
            'name' => 'WordPress',
            'site' => 'https://woocommerce.com/products/competitions-for-woocommerce/',
            'checked' => '2026-12-01',
            'title' => 'Move Your WordPress Competition Site to RaffleLabs',
            'description' => 'Running competitions on WordPress and WooCommerce? Move to a platform built for draw nights: no plugins, no cron jobs, verifiable draws, from {monthly} a month.',
            'h1' => 'Moving from WordPress',
            'lead' => 'Outgrown your WordPress and WooCommerce competition plugin? Move to a platform built for competitions, with no plugins, updates or servers to look after.',
            'about' => 'Many competition sites start on WordPress with WooCommerce and a lottery or competitions plugin. It’s cheap to begin, but you look after the hosting, updates, security and plugin conflicts yourself, and some plugins need cron jobs set up to end competitions on time.',
            'published' => [
                ['Competition plugins', 'A paid WooCommerce extension or marketplace plugin, renewed yearly'],
                ['Hosting', 'Your own hosting, sized for draw-night traffic'],
                ['Upkeep', 'WordPress, WooCommerce and plugin updates, security and backups, done by you or a developer'],
            ],
            'reasons' => [
                ['Nothing to update or patch', 'We run the servers, updates, backups and security. No plugin conflicts after an update.'],
                ['Built for draw nights', 'A platform made for competition traffic, not a shop with a plugin on top.'],
                ['Compliance built in', 'Free postal entry, spending limits, 18+ checks and the credit card rules from the government’s code, on every site.'],
                ['Draws players can check', 'Verity draws from a public random beacon, so every result can be verified.'],
            ],
            'export' => 'WooCommerce lets you export customers and orders. We import your customers and, where your plugin stores them, wallet balances.',
            'faqs' => [
                ['Can you move my WooCommerce customers?', 'Yes. We import your WooCommerce customer list, so players sign in with the same email address and set a new password the first time.'],
                ['Will my old WordPress links still work?', 'Your domain and home page stay the same. Old competition links will have ended anyway, and we submit your new sitemap to Google on go-live day so the new pages are found quickly.'],
                ['Do I need to keep my WordPress hosting?', 'No. Once your new site is live and your redirects are in place, you can cancel it. Keep a backup for your records.'],
            ],
        ],
        'nera-marketing' => [
            'name' => 'Nera Marketing',
            'site' => 'https://neramarketing.co.uk/',
            'checked' => '2026-12-01',
            'title' => 'Move from Nera Marketing to RaffleLabs | Competition Sites',
            'description' => 'Have a Nera Marketing competition site? Moving to RaffleLabs: published monthly pricing, platform updates included, customers and domain moved for you.',
            'h1' => 'Moving from Nera Marketing',
            'lead' => 'Get a platform that keeps improving, with one published monthly price that includes hosting, updates and every new feature. We move your customers and domain between draws.',
            'about' => 'Nera Marketing is a UK agency that designs and builds bespoke competition websites on its own Nera Engine, with hosting as a separate monthly service. It says clients own their platform outright.',
            'published' => [
                ['Bespoke build', 'From £2,995'],
                ['Performance hosting', 'From £99 a month'],
                ['Apps', 'From £3,995'],
                ['RMG legal opinion', 'From £1,195'],
            ],
            'reasons' => [
                ['New features without new builds', 'Every RaffleLabs site gets every platform update. New games and tools arrive without a new project.'],
                ['Lower setup costs', 'Free to set up yourself, {we_build} for us to build it from our template, or {bespoke_design} for a bespoke design.'],
                ['One monthly price', 'Hosting, support and the full platform for {monthly} a month plus {per_order} per order.'],
                ['Meta RMG licensing included in our builds', 'If we build your site, we also apply for your Meta RMG licence.'],
            ],
            'export' => 'If you own your platform, you or Nera Marketing can export your customers. We import that export.',
            'faqs' => [
                ['I own my Nera Marketing site. Can I still move?', 'Yes. Owning your site means you can export your customers and content. Keep a copy, and we import what you need.'],
                ['Will my design change?', 'You can keep your logo, colours and fonts on our template, or have us create a bespoke design.'],
                ['What about my Meta RMG licence?', 'Talk to us before you switch. If we build your new site, we handle the Meta RMG application for you.'],
            ],
        ],
        'zap' => [
            'name' => 'Zap',
            'site' => 'https://www.zap.co.uk/',
            'checked' => '2026-12-01',
            'title' => 'Move from Zap Competitions to RaffleLabs | Zap Alternative',
            'description' => 'Looking for a Zap alternative? RaffleLabs publishes its prices: {monthly} a month plus {per_order} per order, every feature included. See how we move your site.',
            'h1' => 'Moving from Zap',
            'lead' => 'A Zap alternative with published prices, no licence fee and every feature on every site. We move your customers, balances and domain between draws.',
            'about' => 'Zap is a Glasgow agency whose competition platform comes bundled with a Zap theme and web design package, on a licence fee plus usage. Its packages are Lite, Custom and Enterprise+, and it doesn’t publish prices.',
            'published' => [
                ['Pricing', 'A licence fee, then pay for what you use. Prices aren’t published.'],
                ['Packages', 'Zap Lite, Zap Custom and Zap Enterprise+'],
                ['Platform', 'Its competition plugins come only with a Zap theme and design package'],
            ],
            'reasons' => [
                ['Know your costs up front', 'RaffleLabs publishes every price: {monthly} a month plus {per_order} per order, every feature included.'],
                ['Every feature on every site', 'Instant wins, games, site credit, VIP levels, discount codes and reports, with no package tiers.'],
                ['Draws players can check', 'Verity draws from a public random beacon, so every result can be verified.'],
                ['Rolling monthly', 'No long contract: 30 days’ notice.'],
            ],
            'export' => 'Ask Zap for an export of your customers (and balances, if you use them). We import it.',
            'faqs' => [
                ['How much does Zap cost compared with RaffleLabs?', 'Zap doesn’t publish its prices, so we can’t compare them directly. RaffleLabs is {monthly} a month plus {per_order} per paid order, and free to set up yourself.'],
                ['Can I keep my games?', 'RaffleLabs sites come with their own instant-win games, which you brand with your colours. Tell us which games your players love and we’ll match the experience.'],
                ['Is there a contract?', 'No long contract. RaffleLabs is rolling monthly with 30 days’ notice.'],
            ],
        ],
    ],

    // The /compare/ table: rows of published facts. {placeholders} are filled from the catalogue.
    'compare' => [
        'columns' => ['RaffleLabs', 'RaffleX', 'CompEngine', 'Nera Marketing', 'Zap', 'WordPress + plugin'],
        'rows' => [
            ['Monthly price', ['{monthly}', '£89 (inc. VAT) on DIY', '£200 + VAT', 'Hosting from £99', 'Not published', 'Your hosting']],
            ['Fee per order', ['{per_order}', '17p + VAT', '5–20p + VAT', 'Not published', 'Usage-based, not published', 'None, but card fees and plugin licence']],
            ['Setup', ['Free yourself, {we_build} done for you', 'Free DIY, £1,999 RaffleXpert', 'None, £999 or £6,000 + VAT', 'Builds from £2,995', 'Not published', 'Your time or a developer']],
            ['Payment providers', ['Cashflows or DNA Payments', 'Cashflows', 'Not named', 'Cashflows', 'Zap Pay', 'Your choice; many refuse competitions']],
            ['Verifiable draws', ['Yes, public random beacon (Verity)', 'Auto draw', 'Yes, certified RNG and hash chain', 'Draw randomisation', 'Zap RNG', 'Depends on the plugin']],
            ['Instant-win games', ['Yes', 'Yes', 'Yes, ten games', 'Yes (Nera Games)', 'Yes, about 14', 'Depends on the plugin']],
            ['Hosting and updates', ['Included', 'Included', 'Included in the £200', 'From £99 a month', 'Zap Host', 'You look after it']],
            ['Done-for-you build', ['Yes', 'Yes', 'Yes', 'Yes', 'Yes', 'Hire a developer']],
            ['Meta RMG licence help', ['Yes, with our builds', 'Not listed', 'Not listed', 'Legal opinion from £1,195', 'Not listed', 'No']],
        ],
        'sources' => [
            ['RaffleX', 'https://rafflex.io/', '2026-12-01'],
            ['CompEngine', 'https://compengine.io/', '2026-12-01'],
            ['Nera Marketing', 'https://neramarketing.co.uk/', '2026-12-01'],
            ['Zap', 'https://www.zap.co.uk/', '2026-12-01'],
            ['Competitions for WooCommerce', 'https://woocommerce.com/products/competitions-for-woocommerce/', '2026-12-01'],
        ],
        // Monthly cost at a given number of paid orders, for providers that publish both figures (pence, VAT as published).
        'models' => [
            ['label' => 'RaffleX DIY', 'monthly' => 8900, 'monthly_vat' => 'inc', 'per_order' => 17, 'per_order_vat' => 'ex'],
            ['label' => 'CompEngine (5p rate)', 'monthly' => 20000, 'monthly_vat' => 'ex', 'per_order' => 5, 'per_order_vat' => 'ex'],
            ['label' => 'CompEngine (10p rate)', 'monthly' => 20000, 'monthly_vat' => 'ex', 'per_order' => 10, 'per_order_vat' => 'ex'],
            ['label' => 'CompEngine Zero Upfront', 'monthly' => 20000, 'monthly_vat' => 'ex', 'per_order' => 20, 'per_order_vat' => 'ex'],
        ],
        'volumes' => [500, 1000, 2500, 5000, 10000],
    ],
];
