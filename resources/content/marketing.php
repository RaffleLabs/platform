<?php

/*
| The RaffleLabs website's words, in one place, so every page states the same facts (SEO plan: "use the same
| facts everywhere"). Prices are NOT here: they come from the live catalogue (Plans & add-ons in the admin).
| Placeholders like {monthly} and {we_build} are filled in from the catalogue by App\Marketing\MarketingContent.
*/

return [
    'company' => [
        'brand' => 'RaffleLabs',
        'legal_name' => 'StartPoint Web Design Ltd',
        'company_number' => '15611247',
        'address' => '75 Pinders Road, Hastings, England, TN35 5HE',
        'email' => 'info@rafflelabs.co.uk',
        'definition' => 'RaffleLabs designs and builds UK prize competition and raffle websites: custom platforms you own outright, or a pay-monthly platform you can build yourself.',
        'socials' => [],
    ],

    // The nine questions repeated on the home, features and pricing pages (the site's strongest long-tail content).
    'faqs' => [
        ['What does RaffleLabs build?', 'Prize competition and raffle websites, two ways. We design and build [custom platforms](/custom-platforms/) that you own outright once they’re paid for, with no per-order fees. Or you can launch on our pay-monthly platform: build your site yourself in our builder, have us build it from our template, or commission a bespoke design. Every site gets every platform feature.'],
        ['How much does a competition website cost?', 'Every site is {monthly} a month plus {per_order} per paid order. Setting it up yourself is free. If you’d like us to build it from our template it’s {we_build}, a bespoke design is {bespoke_design}, and new features built to your brief are quoted.'],
        ['I’m starting a brand-new competition business – can you help me launch from scratch?', 'Yes. Every site includes instant wins, site credit and live draws from day one. Build it yourself with our setup guide, or have us build it for you so you can launch quickly.'],
        ['Can you migrate my existing competition site to a new platform?', 'Yes. We plan the move around your existing draws, customers and data, onto our platform with our template or a bespoke design.'],
        ['What features come as standard?', 'Every site gets the full platform: the website builder, unlimited competitions, instant wins and games, live and auto draws with Verity, site credit and VIP levels, discount codes, responsible-play controls, card payments, your own domain, team accounts and reports. Credit card rules from the government’s prize draw code are built in.'],
        ['How are draws and winners chosen?', 'Draws run from your admin dashboard: scheduled auto draws, live winner reveals on stream, or instant wins. Every draw is made by Verity, our verifiable draw engine, so players can check any result for themselves.'],
        ['How long does it take to build and launch?', 'You can build your own site in a day. Sites we build from our template usually go live within a few weeks. Bespoke designs and features take longer, and we give you a timeline once we’ve reviewed your brief.'],
        ['Do you host the website, or do I?', 'We host and manage every site on our pay-monthly platform, so you never have to worry about servers, updates or security. A custom platform is yours: we can host and support it for you, or hand it over to your own hosting.'],
        ['Will my platform be compliant with UK prize-competition rules?', 'The platform is built around the government’s Voluntary Code of Good Practice for Prize Draw Operators: free postal entry on every competition, spending limits and breaks, 18+ checks, no credit cards on instant wins and a £250 monthly credit card limit per player. If we build your site, we also apply for your Meta RMG licence. Take your own legal advice on your specific competitions.'],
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

    // The instant-win games in the game studio (/games/), in the package's order. Each has a looping clip at
    // public/images/games/{id}.mp4 and a still at {id}.webp (480px square), recorded in the game studio.
    'games' => [
        ['scratch', 'Scratch Card', 'Scratch the foil with a finger or mouse. Three matching symbols win.'],
        ['wheel', 'Spin the Wheel', 'Flick the wheel or tap Spin. One spin per ticket, with no unwon prizes dangled.'],
        ['gems', 'Gems', 'Smash six tiles. Three matching gems win. Works by touch or keyboard.'],
        ['slots', 'Slots', 'One spin per ticket. A full line wins, with no near-miss teasing on losing spins.'],
        ['plinko', 'Plinko', 'Carry the ball along the top and let it drop. The result was settled at checkout.'],
        ['bingo', 'Bingo', 'Numbers are called until a full line lands, or doesn’t.'],
        ['pinata', 'Piñata', 'Tap until it bursts and see what falls out.'],
        ['whack', 'Whack-a-Mole', 'Bonk the moles as they pop up. The last one holds the result.'],
        ['claw', 'Claw Machine', 'Line up the claw, press Grab and open the capsule.'],
        ['duck', 'Hook a Duck', 'Hook a duck from the pond to see what’s underneath.'],
        ['balloon', 'Balloon Pop', 'Pop up to three balloons to find a prize.'],
    ],

    'steps' => [
        ['Contact our team', 'Tell us about your competition business, or book a live demo.'],
        ['Discuss your requirements', 'We agree the package, features, payments and licensing you need.'],
        ['We bring your ideas to life', 'We design and build your site, set up payments and apply for your RMG licence.'],
        ['Launch', 'We host and manage your site, and you run it from your dashboard.'],
    ],

    // Case studies: /portfolio/{slug}/. Add a screenshot at public/images/portfolio/{slug}.jpg to show it.
    'portfolio' => [
        'topnotch-superior-prizes' => ['name' => 'Topnotch & Superior Prizes', 'url' => 'https://topnotchandsuperiorprizes.co.uk', 'summary' => 'Home makeovers, landscaping, tools, tech and cash prizes, launched from scratch with round-the-clock support.', 'services' => ['Website build', 'Instant wins', 'Launch support', 'Ongoing support'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        '74-competitions' => ['name' => '74 Competitions', 'url' => 'https://74competitions.co.uk', 'summary' => 'A bold, high-energy competition site with instant wins, built to the owner’s specification.', 'services' => ['Website build', 'Instant wins'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        'ftp-competitions' => ['name' => 'FTP Competitions', 'url' => 'https://ftpcompetitions.co.uk', 'summary' => 'Weekly sport, lifestyle and cash prizes, with capped ticket numbers and live draws.', 'services' => ['Website build'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        'wild-win' => ['name' => 'Wild Win', 'url' => 'https://wildwin.co.uk', 'summary' => 'A self-built mock-up turned into a polished, launch-ready competition site in a couple of weeks.', 'services' => ['Website build', 'Launch support', 'Legal & licensing'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        'ca-competitions' => ['name' => 'CA Competitions', 'url' => 'https://cacompetitions.co.uk', 'summary' => 'Built for Callum Abroad and live within a week of the first call. The first competition sold out.', 'services' => ['Website build', 'Payments', 'Launch support'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        'pitlane-comps' => ['name' => 'Pitlane Comps', 'url' => 'https://pit-lanecomps.co.uk', 'summary' => 'A clean, professional rebuild after a poor experience with a previous developer.', 'services' => ['Website build', 'Migration'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        'reg-raffle' => ['name' => 'The Reg Raffle', 'url' => 'https://theregraffle.co.uk', 'summary' => 'A monthly prize draw where your registration plate is your ticket, drawn live.', 'services' => ['Branding', 'Bespoke platform', 'Website build'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        'wds-competitions' => ['name' => 'WDS Competitions', 'url' => 'https://wdscompetitions.co.uk', 'summary' => 'Genuine WDS Originals car builds to win, with low ticket numbers, bundle pricing and live draws.', 'services' => ['Website build'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        'real-people-competitions' => ['name' => 'Real People Competitions', 'url' => 'https://realpeoplecompetitions.co.uk', 'summary' => 'Cash and tech prizes with instant wins, live draws and free postal entry on every competition.', 'services' => ['Website build', 'Instant wins'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        'cash-grab-competitions' => ['name' => 'Cash Grab Competitions', 'url' => 'https://cashgrabcompetitions.co.uk', 'summary' => 'Cash prizes from 17p a ticket, with every draw streamed live and free entry by post.', 'services' => ['Website build'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        'vaultnine' => ['name' => 'VaultNine Competitions', 'url' => 'https://vaultninecompetitions.co.uk', 'summary' => 'A competition platform built from the ground up, with instant wins and site credit, that handles busy draw days.', 'services' => ['Website build', 'Instant wins', 'Site credit'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
    ],

    // Guide authors (byline, author box and Article schema). TODO(Liam): check the bio, and add profile links
    // (LinkedIn etc.) to 'profiles' so Google can connect the author to the person.
    'authors' => [
        'liam' => [
            'name' => 'Liam O’Leary',
            'role' => 'Founder, RaffleLabs',
            'bio' => 'Liam founded RaffleLabs and builds prize competition websites for UK operators, including VaultNine Competitions, Pitlane Comps and CA Competitions.',
            'profiles' => [],
        ],
    ],

    /*
    | Client testimonials, copied word for word from the testimonials on the previous rafflelabs.co.uk homepage
    | (2 December 2026), keyed by portfolio slug. Shown on the home page, each case study and relevant service pages.
    | No review or rating schema: Google's rules don't allow it for reviews a business publishes about itself
    | unless Liam confirms otherwise.
    */
    'testimonials' => [
        'vaultnine' => 'RaffleLabs built our competition platform from the ground up and the result has been everything we hoped for. They took the time to understand exactly how we wanted to run our draws, brought our ideas to life with features like instant wins and site credit, and made the whole launch feel effortless. The admin is genuinely easy to use, the site handles our busy draw days without a hitch, and the team has been on hand at every step. We couldn\'t recommend them more highly.',
        'pitlane-comps' => 'After a bad experience with another company building my competition site, Pitlane Space Comps, I learned the hard way that buying cheap often means buying twice. Thankfully, I found Liam at RaffleLabs and he was a breath of fresh air. He listened to what I wanted, turned it into a clean, professional website that works perfectly, kept me in the loop, and explained everything in plain English. He’s always on the other end of the phone if I need anything. Great value for money too. If you want it done right the first time, go with Liam at RaffleLabs',
        'ca-competitions' => 'I contacted the guys at RaffleLabs for guidance on launching my own prize competition site after years of promoting others on social media. Within a week, the website was live and my first competition had sold out. Liam and Steve took me through the entire process, from a clear consultation that explained how everything works to payment setup. They made it very straightforward. Far easier than I thought it would be. They have remained easy to reach after launch and I would recommend RaffleLabs without hesitation.',
        'wild-win' => 'It has been a pleasure having Liam’s help getting my competition business up and running. In just a couple of weeks, he has helped me with everything from the website to the relevant legal certificates, making the whole process simple and straightforward. I sent Liam a mock website I had built myself, and he took it to another level, adding the features I wanted and giving it a professional level of polish. His experience and ongoing support are also invaluable to anyone new to the industry. I’d highly recommend Liam to anyone looking to get a competition business up and running quickly and professionally.',
        'ftp-competitions' => 'Liam! What a bloke! From start to finish the whole website build was easy! Turned Group chat ideas into a formality within a few days! Wouldn\'t hesitate to recommend!',
        '74-competitions' => 'Absolutely delighted with the website.. From start to finish, everything was handled professionally and exactly how I wanted it.. Communication was brilliant, nothing was too much trouble, and the final result was even better than I expected… Would highly recommend to anyone looking to get a website built.. Top-class work mate, really appreciate it',
        'topnotch-superior-prizes' => 'From the minute I first approached Liam at RaffleLabs, he’s been absolutely brilliant to work with. Right from the start, he took the time to explain everything we needed to know, guided us through the whole process and made getting our new competition business up and running so much easier. The website he’s built for Topnotch & Superior Prizes is fantastic, really professional and exactly what we were looking for. What stands out the most is the support he provides. He’s literally there 24/7 whenever we’re unsure about something, need advice or want anything changing. Nothing is ever too much trouble, and he always goes above and beyond to help. Starting a new business can be stressful, especially when you’re learning everything from scratch, but Liam has made the whole experience so much easier for us. You can tell he genuinely cares about his customers and takes pride in what he does. Honestly couldn’t recommend Liam and RaffleLabs enough. If anyone is looking to get a competition website built, he’s definitely your man! Thanks again, mate, for all your hard work and continued support. Really appreciate everything you’ve done for us!',
    ],

    // "Further reading" on service pages: in-body links to the guide (and comparison or migration page) that goes deeper.
    // [anchor text, url, one line on why]. Keep the anchor text descriptive.
    'reading' => [
        '/pricing/' => [
            ['How much a competition website costs in the UK', '/guides/competition-website-cost/', 'Setup, monthly fees, payments, terms and prizes: everything to budget for.'],
            ['Competition website platforms compared on price', '/compare/', 'RaffleLabs, RaffleX, CompEngine, Nera Marketing, Zap and WordPress, side by side.'],
        ],
        '/payment-gateway/' => [
            ['Payment gateways for competition websites', '/guides/payment-gateways-for-competition-websites/', 'Why mainstream providers need approval, the specialists that say yes, and what they check.'],
            ['What a competition website costs, payments included', '/guides/competition-website-cost/', 'Where payment approval fits into your start-up budget.'],
        ],
        '/licensing/' => [
            ['How to get Meta’s approval to advertise your competitions', '/guides/meta-rmg-approval/', 'What the policy covers, what to prepare and why applications get rejected.'],
            ['The prize draw Voluntary Code, explained', '/guides/prize-draw-voluntary-code/', 'The good-practice rules Meta and payment providers look for.'],
        ],
        '/features/' => [
            ['What the prize draw Voluntary Code asks of your site', '/guides/prize-draw-voluntary-code/', 'Free entry, spending limits and credit card rules, and how RaffleLabs handles them.'],
            ['WordPress plugins vs a competition platform', '/guides/wordpress-vs-competition-platform/', 'Why features built in beat features bolted on.'],
        ],
        '/platform/' => [
            ['WordPress vs a competition platform: which is right for you?', '/guides/wordpress-vs-competition-platform/', 'Costs, draw nights, security and upkeep compared.'],
            ['Moving your competition site to RaffleLabs', '/migrate/', 'Customers, site credit and domain moved for you, between draws.'],
        ],
        '/verity/' => [
            ['Fair draws under the prize draw Voluntary Code', '/guides/prize-draw-voluntary-code/', 'What “verifiably random” means for your draws.'],
            ['How to start a competition business in the UK', '/guides/start-a-competition-website/', 'Where verifiable draws fit in a new competition business.'],
        ],
        '/funding/' => [
            ['How much it costs to start a competition website', '/guides/competition-website-cost/', 'Know your start-up costs before you look at funding.'],
            ['How to start a competition business in the UK', '/guides/start-a-competition-website/', 'Every step from company to launch.'],
        ],
        '/influencers/' => [
            ['How to start a competition business in the UK', '/guides/start-a-competition-website/', 'The steps from following to first sold-out competition.'],
            ['Marketing a new competition site: the first 90 days', '/guides/marketing-a-competition-site/', 'Live draws, winners, referrals and paid ads, in the right order.'],
            ['What a competition website costs to launch', '/guides/competition-website-cost/', 'Setup, monthly fees and prize budgets explained.'],
        ],
        '/mini-games/' => [
            ['Instant wins and the prize draw Voluntary Code', '/guides/prize-draw-voluntary-code/', 'Free entry and credit card rules for instant-win competitions.'],
            ['All RaffleLabs features', '/features/', 'Instant wins, site credit, admin and play-safe limits.'],
        ],
    ],

    // The header's mega menus: label => columns of [title, href, one-line description, icon], plus a featured card.
    // The header menus. A menu is [items, feature card]; each item is [title, link, one short line, icon]. A plain
    // string is a link with no menu. Keep each menu short: the pages themselves carry the detail.
    'nav' => [
        'Platform' => [
            'items' => [
                ['Website builder', '/platform/', 'Build your site, pay monthly', 'layout'],
                ['Features', '/features/', 'Everything included on every site', 'sparkles'],
                ['Instant-win games', '/mini-games/', '11 games in your brand colours', 'gamepad'],
                ['Game studio', '/games/', 'Play every game now', 'zap'],
                ['Verifiable draws', '/verity/', 'Results anyone can check', 'shield'],
            ],
            'feature' => ['Start free', 'Build your site today', 'Free to set up, with no monthly charge until your site goes live.', 'app:/get-started', 'Start your site'],
        ],
        'Services' => [
            'items' => [
                ['Custom platforms', '/custom-platforms/', 'Bespoke builds you own outright', 'briefcase'],
                ['Portfolio', '/portfolio/', 'Sites we’ve launched', 'layout'],
                ['Payment gateway', '/payment-gateway/', 'Card payments for competitions', 'card'],
                ['Meta RMG licensing', '/licensing/', 'Advertise on Facebook and Instagram', 'megaphone'],
                ['Funding', '/funding/', 'Funding to grow faster', 'growth'],
                ['For influencers', '/influencers/', 'Your own competition site', 'users'],
            ],
            'feature' => ['Live demo', 'See it in action', 'A free 30-minute walkthrough, set up around your competitions.', '/book-a-demo/', 'Book a live demo'],
        ],
        'Switch to us' => '/migrate/',
        'Resources' => [
            'items' => [
                ['Guides', '/guides/', 'Plain-English answers', 'book'],
                ['Help docs', '/docs/', 'How to run your site', 'box'],
                ['Free calculators', '/tools/', 'Odds and break-even', 'chart'],
                ['Compare platforms', '/compare/', 'Published prices side by side', 'scale'],
                ['Glossary', '/glossary/', 'Competition terms explained', 'tag'],
            ],
            'feature' => ['Start here', 'How to start a competition business', 'Step by step, from setting up a company to your first 90 days.', '/guides/start-a-competition-website/', 'Read the guide'],
        ],
        'Pricing' => '/pricing/',
    ],

    'volumes' => ['Startup business', '£0 – £5,000', '£5,000 – £20,000', '£20,000 – £50,000', '£50,000+'],
];
