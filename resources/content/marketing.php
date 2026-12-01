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
        'definition' => 'RaffleLabs is a pay-monthly platform for UK prize competition and raffle websites: build it yourself, or have us build it for you.',
        'socials' => [],
    ],

    // The nine questions repeated on the home, features and pricing pages (the site's strongest long-tail content).
    'faqs' => [
        ['What does RaffleLabs build?', 'Prize competition and raffle websites on our own platform. Build your site yourself in our builder, have us build it from our template, commission a bespoke design, or have new features built to your brief. Every site gets every platform feature.'],
        ['How much does a competition website cost?', 'Every site is {monthly} a month plus {per_order} per paid order. Setting it up yourself is free. If you’d like us to build it from our template it’s {we_build}, a bespoke design is {bespoke_design}, and new features built to your brief are quoted.'],
        ['I’m starting a brand-new competition business – can you help me launch from scratch?', 'Yes. Every site includes instant wins, site credit and live draws from day one. Build it yourself with our setup guide, or have us build it for you so you can launch quickly.'],
        ['Can you migrate my existing competition site to a new platform?', 'Yes. We plan the move around your existing draws, customers and data, onto our platform with our template or a bespoke design.'],
        ['What features come as standard?', 'Every site gets the full platform: the website builder, unlimited competitions, instant wins and games, live and auto draws with Verity, site credit and VIP levels, discount codes, responsible-play controls, card payments, your own domain, team accounts and reports. Credit card rules from the government’s prize draw code are built in.'],
        ['How are draws and winners chosen?', 'Draws run from your admin dashboard: scheduled auto draws, live winner reveals on stream, or instant wins. Every draw is made by Verity, our verifiable draw engine, so players can check any result for themselves.'],
        ['How long does it take to build and launch?', 'You can build your own site in a day. Sites we build from our template usually go live within a few weeks. Bespoke designs and features take longer, and we give you a timeline once we’ve reviewed your brief.'],
        ['Do you host the website, or do I?', 'We host and manage every site on our platform, so you never have to worry about servers, updates or security.'],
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
        ['Launch', 'We host and manage your site, and you run it from your dashboard.'],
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

    // The header's mega menus: label => columns of [title, href, one-line description, icon], plus a featured card.
    'nav' => [
        'Platform' => [
            'columns' => [
                ['Build your site', [
                    ['Competition website builder', '/platform/', 'Build and run your own site, pay monthly', 'layout'],
                    ['All features', '/features/', 'Everything a competition business needs', 'sparkles'],
                    ['Instant-win games', '/mini-games/', 'Branded games that reveal every win', 'gamepad'],
                    ['Verifiable draws', '/verity/', 'Results any player can check', 'shield'],
                    ['Pricing', '/pricing/', '{monthly} a month plus {per_order} per order', 'tag'],
                ]],
                ['Run your competitions', [
                    ['Instant wins', '/features/#instant-wins', 'Prizes won the moment tickets are bought', 'gift'],
                    ['Wallets & site credit', '/features/#site-credit', 'Credit that brings winners back', 'wallet'],
                    ['Admin & analytics', '/features/#admin', 'Sales, draws and customers in one place', 'chart'],
                    ['Play-safe limits', '/features/#play-safe', 'Spending limits and breaks for players', 'heart'],
                    ['Hosting & support', '/features/#hosting-support', 'Servers, updates and backups handled', 'server'],
                ]],
            ],
            'feature' => ['Start free', 'Build your site today', 'Free to set up, with no monthly charge until your site goes live.', 'app:/get-started', 'Start your site'],
        ],
        'Services' => [
            'columns' => [
                ['We build it for you', [
                    ['Done-for-you build', '/pricing/#we_build', '{we_build}, built from our template', 'briefcase'],
                    ['Bespoke design', '/pricing/#bespoke_design', '{bespoke_design}, designed around your brand', 'brush'],
                    ['Bespoke features', '/pricing/#bespoke_build', 'New features built to your brief', 'code'],
                    ['Portfolio', '/portfolio/', 'Competition sites we’ve launched', 'layout'],
                ]],
                ['Grow your business', [
                    ['Payment gateway', '/payment-gateway/', 'Card payments approved for competitions', 'card'],
                    ['Meta RMG licensing', '/licensing/', 'Advertise on Facebook and Instagram', 'megaphone'],
                    ['Funding', '/funding/', 'Revenue-based funding to scale', 'growth'],
                    ['For influencers', '/influencers/', 'Turn your following into a business', 'users'],
                ]],
            ],
            'feature' => ['Live demo', 'See it in action', 'A free 30-minute walkthrough, tailored to your competitions.', '/book-a-demo/', 'Book a live demo'],
        ],
        'Migrate' => [
            'columns' => [
                ['Moving from', [
                    ['RaffleX', '/migrate/rafflex/', 'Lower fees and two payment providers', 'switch'],
                    ['CompEngine', '/migrate/compengine/', 'No £200 monthly charge', 'switch'],
                    ['WordPress', '/migrate/wordpress/', 'No plugins, updates or servers', 'wordpress'],
                    ['Nera Marketing', '/migrate/nera-marketing/', 'Updates included, one monthly price', 'switch'],
                    ['Zap', '/migrate/zap/', 'Published prices, every feature', 'zap'],
                ]],
                ['Plan your move', [
                    ['How migration works', '/migrate/', 'Customers, credit and domain moved for you', 'box'],
                    ['Compare platforms', '/compare/', 'Published prices side by side', 'scale'],
                    ['Competition website costs', '/guides/competition-website-cost/', 'What to budget for in 2026', 'pound'],
                ]],
            ],
            'feature' => ['Switch between draws', 'Your live competitions stay untouched', 'Book a free migration call and get a plan and a go-live date.', '/book-a-demo/', 'Book a migration call'],
        ],
        'Resources' => [
            'columns' => [
                ['Guides', [
                    ['How to start a competition website', '/guides/start-a-competition-website/', 'Step by step, from company to launch', 'book'],
                    ['What a competition website costs', '/guides/competition-website-cost/', 'Setup, monthly fees and extras', 'pound'],
                    ['The prize draw Voluntary Code', '/guides/prize-draw-voluntary-code/', 'What UK sites must do, in plain English', 'shield'],
                    ['WordPress vs a platform', '/guides/wordpress-vs-competition-platform/', 'When it’s time to move', 'wordpress'],
                ]],
                ['Company', [
                    ['All guides', '/guides/', 'Answers for competition businesses', 'book'],
                    ['Compare platforms', '/compare/', 'RaffleLabs and the alternatives', 'scale'],
                    ['Contact us', '/contact/', 'Tell us what you’re planning', 'mail'],
                    ['Book a live demo', '/book-a-demo/', 'Free, 30 minutes, with Liam', 'calendar'],
                ]],
            ],
            'feature' => ['Compare', 'How RaffleLabs stacks up', 'Monthly fees, per-order fees, payments and draws, from published prices.', '/compare/', 'See the comparison'],
        ],
    ],

    'volumes' => ['Startup business', '£0 – £5,000', '£5,000 – £20,000', '£20,000 – £50,000', '£50,000+'],
];
