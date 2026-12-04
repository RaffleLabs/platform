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
    // The live site's nine questions, with the live wording kept except where our packages or prices changed
    // (prices come from the catalogue: {monthly}, {per_order}, {we_build}, {bespoke_design}).
    'faqs' => [
        ['What does RaffleLabs build?', 'We design and develop prize-competition and raffle websites. You can start fast on our platform - a fully supported platform built on a proven template - with instant wins and player wallets included, or go fully bespoke with custom design and specialised features, as a [custom platform](/custom-platforms/) you own outright. Whichever you pick, you get the tools modern competition businesses need, from live draws and discount codes to responsible-play controls.'],
        ['How much does a competition website cost?', 'On our platform every site is {monthly} a month plus {per_order} per paid order, and everything you need to launch is included as standard. Setting it up yourself is free; if you’d like us to build it from our proven template it’s {we_build}, and a bespoke design is {bespoke_design}. If you want full freedom over design and layout, specialised features, and tighter ongoing support, a fully bespoke [custom platform](/custom-platforms/) is priced to your requirements - just get in touch.'],
        ['I’m starting a brand-new competition business - can you help me launch from scratch?', 'Absolutely - it’s exactly who our platform is built for. You get a fully supported platform with everything you need to launch, including instant wins and site credit from day one, and we’ll guide you through the features and go-live so you start with confidence. Build it yourself with our setup guide, or have us build it for you.'],
        ['Can you migrate my existing competition site to a new platform?', 'Yes. If you’ve outgrown your current setup or want a fresh, faster platform, we’ll plan the migration around your existing draws, customers, and data so the move is smooth and low-risk - onto our platform or a fully bespoke build. See [how moving to RaffleLabs works](/migrate/).'],
        ['What features come as standard?', 'Every site includes template design and build, live draw winner reveal and auto draws, instant wins and site credit with player wallets, discount codes, responsible-play controls, an admin dashboard, reporting, payment gateway setup and integration, and your own domain. Credit card rules from the government’s prize draw code are built in. You can also add bolt-ons like priority build, advanced reporting, extra game types, or a fully managed service as you grow.'],
        ['How are draws and winners chosen?', 'Your admin dashboard runs fair, transparent draws - schedule auto draws, host a live draw winner reveal, or trigger instant wins - so you can select and announce winners cleanly, with a clear record for your players. Every draw is made by [Verity](/verity/), our verifiable draw engine, so players can check any result for themselves.'],
        ['How long does it take to build and launch?', 'Sites built on our proven template move from first conversation to live quickly, often in a matter of weeks, and you can build your own in a day. Fully bespoke builds take a little longer depending on the design and features involved - we’ll give you a realistic timeline once we understand your requirements. If you need to be live sooner than our standard timeline, our Priority Build bolt-on moves you to the front of the queue - tell us your launch date and we’ll quote it.'],
        ['Do you host the website, or do I?', 'Sites on our platform are fully hosted and managed by us, so you can focus on running competitions without worrying about servers or uptime. If you need to host and manage the platform with your own team in-house, that’s available with a fully bespoke [custom platform](/custom-platforms/) that you own.'],
        ['Will my platform be compliant with UK prize-competition rules?', 'Our platforms are built to support compliant prize-competition models, including free-entry and skill-question routes and responsible-play limits, and they follow the government’s Voluntary Code of Good Practice for Prize Draw Operators: free postal entry on every competition, 18+ checks, no credit cards on instant wins and a monthly credit card limit per player. If we build your site, we also handle your Facebook (Meta) RMG licence application. We build to your requirements, though we always recommend taking your own legal advice on your specific competitions.'],
    ],

    // Wording kept word for word from the live rafflelabs.co.uk (Dec 2026), which ranks for it.
    'features' => [
        ['scale', 'Built Specifically to Scale', 'Architected to handle traffic spikes and big-draw launches without breaking a sweat, from your first competition to your hundred-thousandth ticket.'],
        ['instant-wins', 'Instant Wins', 'Reveal-and-win mechanics built in, so players get the thrill of an immediate prize alongside your headline draws.'],
        ['site-credit', 'Site Credit', 'Reward winners and returning players with wallet credit they can spend on more entries, driving repeat play.'],
        ['payments', 'Secure Payment Gateway', 'PCI-compliant checkout with trusted gateways and fraud protection, so every entry is taken safely.'],
        ['admin', 'Easy to Use Admin', 'A clean dashboard to launch competitions, manage draws, and pick winners without touching a line of code.'],
        ['analytics', 'Built-in Analytics', 'Track entries, revenue, and player behaviour in real time to see exactly what’s driving your competitions.'],
        ['compliance', 'Fully Compliant', 'Built to meet UK prize-competition and skill-question rules, keeping your platform on the right side of the law.'],
        ['play-safe', 'Play Safe Limits', 'Responsible-play controls including spend limits, cool-off periods, and self-exclusion to keep players protected.'],
    ],

    // Bolt-ons as described on the live site (prices are on /pricing/, from the catalogue).
    'bolt_ons' => [
        ['Priority Build', 'Need to be live sooner than our standard timeline? We can move your build to the front of the queue. It’s priced on the turnaround you need, so just tell us your launch date and we’ll quote it.'],
        ['Chargeback Assistance Tool', 'Fight disputes and recover revenue with guided chargeback handling.'],
        ['Additional Game Types', 'Slots, scratchcards, custom mechanics and more to keep players engaged.'],
        ['Advanced Reporting', 'Deeper analytics on entries, revenue and player behaviour.'],
        ['Marketing Support', 'Campaign help to grow entries and lift repeat play.'],
        ['Legal & Compliance Guidance', 'Expert steer on prize-competition rules and RMG requirements.'],
        ['Dedicated Support', 'A named point of contact and priority response when you need a hand.'],
    ],

    'hosting' => [
        ['Deployment', 'We handle getting your platform live and shipping updates, so new features and fixes roll out smoothly without downtime or technical headaches.'],
        ['Backups', 'Regular automated backups of your site and data, so your competitions, customers, and content are protected and recoverable if anything goes wrong.'],
        ['Uptime', 'Reliable hosting and monitoring built to handle big-draw traffic spikes, keeping your site online and fast when it matters most.'],
        ['Email', 'Dependable delivery of the transactional emails your players rely on - order confirmations, account messages, and draw notifications.'],
        ['General Support', 'A team on hand for the day-to-day - questions, tweaks, and issues - so there’s always someone to turn to as you run and grow your competitions.'],
        ['Dedicated Support', 'A named point of contact who knows your platform inside out, with priority response when you need a hand - not a general queue.'],
    ],

    // The instant-win games in the game studio (/games/), in the package's order. Each has a looping clip at
    // public/images/games/{id}.mp4 and a still at {id}.webp (480px square), recorded in the game studio.
    'games' => [
        ['scratch', 'Scratch Card', 'Players scratch branded foil off the panel with a finger or mouse, with a one-tap reveal for anyone who’d rather not. Three matching symbols win.'],
        ['wheel', 'Spin the Wheel', 'Flick the wheel or tap Spin. One spin per ticket, and no prize amounts on show that nobody’s won.'],
        ['gems', 'Gems', 'Smash six tiles and three matching gems win. Satisfying on a phone, and just as playable with a keyboard.'],
        ['slots', 'Slots', 'One spin per ticket. Losing spins never land two of a kind, so nobody is teased with a near miss.'],
        ['plinko', 'Plinko', 'Carry the ball along the top and drop it for each ticket. The bounce is theirs; the result was settled at checkout.'],
        ['bingo', 'Bingo', 'Every ticket gets its own card, with numbers called one at a time until a line lands - or doesn’t.'],
        ['pinata', 'Piñata', 'Tap until it bursts and see what falls out.'],
        ['whack', 'Whack-a-Mole', 'Bonk the moles as they pop up. The last one holds the result.'],
        ['claw', 'Claw Machine', 'Line up the claw, press Grab and open the capsule.'],
        ['duck', 'Hook a Duck', 'Hook a duck from the pond to see what’s underneath.'],
        ['balloon', 'Balloon Pop', 'Pop up to three balloons to find a prize.'],
    ],

    'steps' => [
        ['Contact our team', 'Get in touch and tell us a little about your competition business and what you’re hoping to build.'],
        ['Discuss your requirements', 'We sit down with you to understand your goals, must-have features, branding, and how you want your platform to work.'],
        ['We bring your ideas to life', 'Our team designs and builds your raffle website, keeping you in the loop at every stage until it’s exactly right.'],
        ['Launch', 'Go live with confidence. We host and manage everything for you on our platform, or with a fully bespoke build you can take it in-house and host it yourself.'],
    ],

    // Case studies: /portfolio/{slug}/. Add a screenshot at public/images/portfolio/{slug}.jpg to show it.
    'portfolio' => [
        'topnotch-superior-prizes' => ['name' => 'Topnotch & Superior Prizes', 'url' => 'https://topnotchandsuperiorprizes.co.uk', 'summary' => 'Home makeovers, landscaping, tools, tech and cash prizes, launched from scratch with support around the clock.', 'services' => ['Website build', 'Instant wins', 'Launch support', 'Ongoing support'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        '74-competitions' => ['name' => '74 Competitions', 'url' => 'https://74competitions.co.uk', 'summary' => 'A bold, high-energy competition site with instant wins, built exactly how the owner wanted it.', 'services' => ['Website build', 'Instant wins'],
            // TODO(Liam): the facts below are yours to supply; sections stay hidden while they're empty. Never invent them.
            'challenge' => null, // What they needed or what was wrong before (one or two sentences).
            'built' => [],       // What we built, as short bullet points.
            'result' => null,    // A result you can stand behind (e.g. launch date, first sell-out), ideally with the client's OK.
        ],
        'ftp-competitions' => ['name' => 'FTP Competitions', 'url' => 'https://ftpcompetitions.co.uk', 'summary' => 'Sport, lifestyle and cash prizes every week, with capped ticket numbers and live draws.', 'services' => ['Website build'],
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
