<?php

/*
| Guides at /guides/{slug}/: answer first (for search and AI answers), then the detail. UK English.
| Inline markup: [text](/url) for links and **bold**. {placeholders} are filled from the live catalogue.
| Facts about other providers are as published on the date in 'updated'; re-check before editing them.
| Not legal advice: every guide that touches the law says so.
*/

return [
    'competition-website-cost' => [
        'keywords' => ['primary' => 'competition website cost uk', 'secondary' => ['how much does a competition website cost', 'raffle website cost']],
        'title' => 'How Much Does a Competition Website Cost in the UK? (2026)',
        'h1' => 'How much does a competition website cost in the UK?',
        'description' => 'What a UK prize competition website costs in 2026: setup, monthly platform fees, per-order fees, payments, terms and prizes, with published prices compared.',
        'published' => '2026-12-01',
        'updated' => '2026-12-01',
        'answer' => 'A UK prize competition website costs anything from nothing up front to £6,000 or more to set up, plus a monthly platform fee of roughly £80 to £240 and a fee of about 6p to 24p per order (including VAT), depending on the provider. On RaffleLabs it’s free to set up yourself, {we_build} for us to build it, and {monthly} a month plus {per_order} per paid order. Budget separately for payments, terms and conditions, and your first prizes.',
        'sections' => [
            ['h' => 'The three costs to plan for', 'p' => [
                'Every competition business pays for three things: **setting up the website**, **running it each month**, and **starting the business itself** (payments, legal terms and prizes). Providers package the first two differently, so compare the total over a year rather than the headline price.',
            ]],
            ['h' => 'Setting up the website', 'p' => [
                'There are three ways to get a competition site, and the setup cost follows from which you choose:',
            ], 'list' => [
                '**Build it yourself on a platform.** Free on RaffleLabs and RaffleX DIY; CompEngine’s Zero Upfront plan also has no build fee but a higher per-order rate.',
                '**Done for you from a template.** {we_build} on RaffleLabs, £1,999 for RaffleXpert and £999 + VAT for CompEngine’s Template Build, as each publishes.',
                '**A bespoke design.** {bespoke_design} on RaffleLabs, from £2,995 with Nera Marketing and £6,000 + VAT for CompEngine’s Custom Design.',
            ]],
            ['h' => 'Monthly running costs', 'p' => [
                'Platforms charge a monthly fee and a fee per order. The monthly fee covers hosting, updates and support; the order fee grows with your sales. At low volumes the monthly fee matters most; at high volumes the per-order fee does.',
                'The table below works out the published fees at different order volumes, including VAT at 20% where a provider quotes prices without it. It leaves out card processing, which your payment provider charges separately whichever platform you use.',
            ], 'table' => 'fees'],
            ['h' => 'Starting the business', 'p' => [
                'These costs sit outside the website, and some providers list them as extras:',
            ], 'list' => [
                '**Payments.** Mainstream providers such as Stripe and PayPal generally won’t take prize competitions, so you need a specialist like Cashflows or DNA Payments. RaffleX lists a £500 one-off security check for payment processing. See our [payment gateway](/payment-gateway/) service.',
                '**Terms and conditions.** RaffleX estimates around £700 + VAT for solicitor-drafted terms. Your terms need to cover your free entry route, eligibility and how draws work.',
                '**Advertising approval.** To advertise on Facebook and Instagram you need Meta’s approval for real-money gaming. Nera Marketing lists a legal opinion from £1,195; we include the application in our builds. See [Meta RMG licensing](/licensing/).',
                '**Prizes.** The biggest cost. The government’s [Voluntary Code](/guides/prize-draw-voluntary-code/) says operators shouldn’t cut prizes or cancel draws because of low sales, so only advertise prizes you can afford to give away.',
            ]],
            ['h' => 'How to keep costs down', 'list' => [
                'Start on a platform rather than a bespoke build, and invest in design once you’re selling.',
                'Pick a provider with published prices, so you know what a year will cost.',
                'Check what counts as an order: on RaffleLabs, free postal entries and orders paid with site credit don’t carry the fee.',
                'Start with modest prizes and grow them with your audience.',
            ]],
        ],
        'faqs' => [
            ['Can I build a competition website for free?', 'You can set one up for free on some platforms, including RaffleLabs, but every hosted platform charges once you’re selling. On RaffleLabs there’s no monthly charge until your site goes live.'],
            ['Is WordPress cheaper for a competition site?', 'It can look cheaper at first, but you pay for plugins, hosting sized for draw nights, updates and security yourself. See [WordPress vs a competition platform](/guides/wordpress-vs-competition-platform/).'],
            ['Do I pay VAT on platform fees?', 'If your provider is VAT-registered, yes. Some providers quote prices with VAT and some without, so compare like for like.'],
        ],
        'related' => ['start-a-competition-website', 'prize-draw-voluntary-code'],
    ],

    'start-a-competition-website' => [
        'keywords' => ['primary' => 'how to start a competition website uk', 'secondary' => ['start a raffle business', 'start a prize competition business']],
        'legal' => true,
        'title' => 'How to Start a Prize Competition Website in the UK (2026 Guide)',
        'h1' => 'How to start a prize competition website in the UK',
        'description' => 'Starting a UK prize competition business: the legal basics, payments, platforms, the Voluntary Code, Meta advertising approval and launch, step by step.',
        'published' => '2026-12-01',
        'updated' => '2026-12-01',
        'answer' => 'To start a UK prize competition website: set up a company, decide how your competitions stay outside lottery rules (most offer a free postal entry route), get a specialist payment provider, choose a competition platform, write clear terms, follow the government’s Voluntary Code, get Meta’s approval to advertise, then launch with prizes you can afford to give away.',
        'sections' => [
            ['h' => '1. Understand the legal basics', 'p' => [
                'In Great Britain, a paid draw decided by chance is a lottery, and lotteries need a licence. Competition sites stay outside that by running either a genuine **prize competition** (where skill, knowledge or judgement decides the result) or a **free draw**, where people can enter for free by a route that’s as easy and visible as the paid one. Most UK sites now offer free postal entry on every competition.',
                'This is a summary, not legal advice. Take advice on your own competitions from a solicitor who knows the [Gambling Act 2005](https://www.legislation.gov.uk/ukpga/2005/19/section/14).',
            ]],
            ['h' => '2. Set up the business', 'list' => [
                'Register a limited company and open a business bank account.',
                'Register with the ICO, as you’ll hold customer data.',
                'Plan your prize budget: you need to give away every advertised prize, whatever your sales.',
            ]],
            ['h' => '3. Get a payment provider that accepts competitions', 'id' => 'payments', 'p' => [
                'Stripe, PayPal and Shopify Payments generally refuse prize competitions. Specialist providers such as Cashflows and DNA Payments approve them after checks. Allow a few weeks, and have your terms and website ready to show them. RaffleLabs supports both, and our [payment gateway service](/payment-gateway/) helps you apply.',
            ]],
            ['h' => '4. Choose your platform', 'p' => [
                'You can build on a hosted competition platform, pay an agency for a bespoke build, or use WordPress with a competition plugin. A hosted platform is the quickest and usually the cheapest way to start. Compare published prices in our [cost guide](/guides/competition-website-cost/) and [platform comparison](/compare/).',
                'Whatever you choose, check it has instant wins, site credit, free postal entry, spending limits, and draws your players can verify.',
            ]],
            ['h' => '5. Follow the Voluntary Code', 'p' => [
                'The government published the [Voluntary Code of Good Practice for Prize Draw Operators](/guides/prize-draw-voluntary-code/) in November 2025. It covers free entry, 18+ checks, spending limits, credit card limits, fair draws and prize fulfilment. Signing up is voluntary, but players, payment providers and Meta increasingly expect it.',
            ]],
            ['h' => '6. Get approved to advertise on Facebook and Instagram', 'id' => 'meta-approval', 'p' => [
                'Meta treats paid competitions as real-money gaming, so you need its written approval before running ads. Approval takes paperwork and usually a legal opinion. We handle it for sites we build: see [Meta RMG licensing](/licensing/).',
            ]],
            ['h' => '7. Launch and grow', 'list' => [
                'Launch with a few competitions at different price points, plus instant wins to give players something to win straight away.',
                'Run live draws on Facebook or TikTok: they build trust and a regular audience.',
                'Show your winners. A winners page with real names and photos (with permission) sells your next competition.',
                'Use site credit and referral rewards to bring players back.',
            ]],
        ],
        'faqs' => [
            ['Do I need a gambling licence to run a competition website?', 'Not if your competitions are genuine prize competitions or free draws with a proper free entry route. Take legal advice on your own set-up.'],
            ['How long does it take to launch?', 'You can build a site on RaffleLabs in a day; payment approval usually takes longer. Sites we build from our template usually go live within a few weeks.'],
            ['Can influencers start a competition business?', 'Yes, and an existing following is a big head start. See [competition websites for influencers](/influencers/).'],
        ],
        'related' => ['competition-website-cost', 'prize-draw-voluntary-code'],
    ],

    'prize-draw-voluntary-code' => [
        'keywords' => ['primary' => 'prize draw voluntary code', 'secondary' => ['dcms voluntary code prize draws', 'prize competition code of practice']],
        'legal' => true,
        'title' => 'Prize Draw Voluntary Code: What UK Competition Sites Must Do',
        'h1' => 'The prize draw Voluntary Code, explained',
        'description' => 'The government’s Voluntary Code for Prize Draw Operators in plain English: free entry, 18+, credit card limits, spending controls and fair draws.',
        'published' => '2026-12-01',
        'updated' => '2026-12-01',
        'answer' => 'The Voluntary Code of Good Practice for Prize Draw Operators, published by the government on 20 November 2025, asks competition sites to offer a free entry route as easy as the paid one, sell only to over-18s, cap credit card spending at £250 per player per month, take no credit cards on instant wins, offer spending limits, run verifiably random draws and always award advertised prizes. Signatories had until 20 May 2026 to comply.',
        'sections' => [
            ['h' => 'What the code is', 'p' => [
                'The [Voluntary Code](https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators/voluntary-code-of-good-practice-for-prize-draw-operators) covers prize draws and competitions in Great Britain that have both a paid and a free entry route, so don’t need a lottery licence. It was first published on 20 November 2025. Operators that signed up agreed to comply in full within six months, by 20 May 2026; those signing later must comply from the start.',
                'It’s voluntary, but payment providers, Meta and players increasingly look for it. This guide is a plain-English summary, not legal advice.',
            ]],
            ['h' => 'The main requirements', 'list' => [
                '**Free entry route.** Shown clearly before purchase, and no more expensive or less convenient than paying. Instant-win draws keep the free and paid routes equivalent, and shouldn’t make up most of an operator’s competitions.',
                '**18+ only.** Reasonable age checks, and no advertising aimed at under-18s.',
                '**Credit cards.** No more than £250 per player per month on credit cards, and no credit cards at all for instant-win draws.',
                '**Spending limits.** Monthly limits set by the operator or the player (including a zero limit), and account suspension for at least six months on request.',
                '**Clear odds.** Where possible, show the maximum number of tickets or past results, plus a clear summary of how each draw works.',
                '**Fair draws.** Overseen by an independent person, or run by a verifiably random, auditable computer process or a certified drawing machine.',
                '**Prizes.** Award the advertised prize promptly or a fair cash alternative, and don’t cut prizes, move end dates or cancel draws because of low sales.',
                '**Complaints and care.** A clear complaints process, signposting to support services, and watching for signs of harm.',
            ]],
            ['h' => 'How RaffleLabs handles it', 'p' => [
                'Every RaffleLabs site is built around the code:',
            ], 'list' => [
                'A free postal entry route on every competition, with its own page.',
                'Card checks at checkout: no credit cards on instant-win competitions, and a £250 monthly credit card limit per player.',
                'Spending limits, cool-off periods and self-exclusion that players control in their account.',
                'Draws by [Verity](/verity/), from a public random beacon that anyone can check.',
                'Maximum ticket numbers shown on every competition.',
            ]],
        ],
        'faqs' => [
            ['Is the Voluntary Code the law?', 'No. It’s a voluntary code agreed between the government and the industry. The law that applies is the Gambling Act 2005; the code sets out good practice on top.'],
            ['Do I have to sign the Voluntary Code?', 'No, but many payment providers and partners now expect operators to follow it, and it’s a clear signal to players.'],
            ['Can I take credit cards on a competition site?', 'Under the code, yes for main draws up to £250 per player per month, but not for instant-win draws. RaffleLabs checks the card type at checkout and applies both rules for you.'],
        ],
        'related' => ['start-a-competition-website', 'competition-website-cost'],
    ],

    'wordpress-vs-competition-platform' => [
        'keywords' => ['primary' => 'wordpress competition website', 'secondary' => ['woocommerce competition plugin', 'woocommerce lottery plugin alternative']],
        'title' => 'WordPress vs a Competition Platform: Which Is Right for You?',
        'h1' => 'WordPress vs a competition platform',
        'description' => 'WooCommerce competition plugins vs a hosted competition platform: costs, draw-night performance, security, compliance and when it’s time to move.',
        'published' => '2026-12-01',
        'updated' => '2026-12-01',
        'answer' => 'WordPress with a WooCommerce competition plugin is cheap to start and endlessly customisable, but you look after hosting, updates, security and plugin conflicts yourself. A hosted competition platform costs a monthly fee but handles all of that, is built for draw-night traffic and comes with compliance features built in. Most operators move to a platform once they’re selling regularly.',
        'sections' => [
            ['h' => 'Why people start on WordPress', 'p' => [
                'It’s familiar, there are plenty of themes, and plugins such as Competitions for WooCommerce add ticket sales, instant wins and draws to a WooCommerce shop. If you already know WordPress, you can be up and running quickly.',
            ]],
            ['h' => 'Where it gets hard', 'list' => [
                '**Upkeep.** WordPress, WooCommerce, your theme and every plugin need updating, and updates can clash. Someone has to test them.',
                '**Draw nights.** Shared hosting struggles when hundreds of players buy in the last minutes before a draw. Scaling it is your job.',
                '**Timing.** Some competition plugins rely on scheduled tasks (cron jobs) to end competitions on time, which you need to set up and monitor.',
                '**Security.** A shop full of customer accounts is a target, so you need security updates, backups and monitoring.',
                '**Compliance.** Free entry routes, spending limits and credit card rules depend on what your plugin supports, or what you build.',
            ]],
            ['h' => 'What a competition platform does differently', 'list' => [
                'Hosting, updates, backups and security are handled for you.',
                'It’s built for competitions, so draw nights, instant wins and site credit are what it does best.',
                'Compliance features come as standard and keep up with changes like the [Voluntary Code](/guides/prize-draw-voluntary-code/).',
                'One monthly price and a fee per order, instead of hosting, licences and developer time.',
            ]],
            ['h' => 'When to move', 'p' => [
                'Move when your site’s upkeep takes more of your time than your competitions do, when a draw night has slowed your site down, or when you want features your plugin doesn’t have. See [moving from WordPress](/migrate/wordpress/) for how we switch your site, customers and domain.',
            ]],
        ],
        'faqs' => [
            ['Can WordPress handle a big competition site?', 'Yes, with well-sized hosting, caching and careful upkeep, but that’s work you or a developer have to do and pay for.'],
            ['Can I move from WooCommerce without losing customers?', 'Yes. We import your WooCommerce customer list, so players sign in with the same email address.'],
        ],
        'related' => ['competition-website-cost', 'start-a-competition-website'],
    ],
];
