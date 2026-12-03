<?php

/*
| The long-form case studies at /portfolio/{slug}/ (resources/views/marketing/case-study.blade.php), one per
| entry in marketing.php's 'portfolio'. Everything here was taken from the client's live site or from what the
| client told us: no invented numbers. Figures quoted from a client's own site say so and give the month.
|
| Text fields use MarketingContent::inline(): [words](/internal/) or [words](https://external/) links, **bold**.
| External links open in a new tab with rel="noopener" (added by the view).
|
| Fields: headline (H1 after the name), title (the <title>), meta (description), sector, location, draws (where
| draws are streamed), build (the build type shown in the facts bar), updated (Y-m-d, for the Article schema), intro[], brief[], sections[[heading,
| paras[], bullets[]]], features[] (the "At a glance" list), result[], read[[label, /internal/]],
| sources[[label, https://...]] (useful links on the client's site and official guidance).
*/

$gc = 'https://www.gamblingcommission.gov.uk/public-and-players/guide/page/free-draws-and-prize-competitions';
$code = 'https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators/voluntary-code-of-good-practice-for-prize-draw-operators';
$s14 = 'https://www.legislation.gov.uk/ukpga/2005/19/section/14';
$owned = 'Custom build, owned by the client';

return [
    'topnotch-superior-prizes' => [
        'headline' => 'a home-improvement prize competition site with instant wins and category browsing',
        'title' => 'Topnotch & Superior Prizes: Home Improvement Competition Site',
        'meta' => 'How we built Topnotch & Superior Prizes: home makeover, tool and cash competitions with instant wins, site credit and live draws.',
        'sector' => 'Home improvements, tools, tech and cash',
        'location' => 'Wirral, Merseyside',
        'draws' => 'Facebook Live',
        'build' => $owned,
        'updated' => '2026-12-03',
        'intro' => [
            'Topnotch & Superior Prizes is the competition arm of an established paving and landscaping business on the Wirral. The prizes are things the team knows inside out: garden makeovers, media walls, doors fitted to order, power tools, plus tech and cash for everyone else.',
            'We designed and built the whole site from scratch, set up the instant-win competitions and have supported it since launch.',
        ],
        'brief' => [
            'The owners wanted a competition site that looked as premium as the work they do, and that could sell two very different kinds of prize side by side: big installed prizes such as a five-door giveaway or a garden makeover, and quick low-price cash and tech draws from a few pence a ticket.',
            'Instant wins were part of the plan from day one, including a trade-themed scratch card, so the site needed [instant-win games](/mini-games/) and [site credit](/docs/site-credit/) as standard rather than as add-ons.',
        ],
        'sections' => [
            ['A home page that sells the trade', [
                'The hero is a rotating showcase of live competitions on a dark, gold-accented design that matches the brand. A scrolling banner calls out the categories (home improvements, media walls, landscaping makeovers, tech and cash) and a second ticker shows the latest winners by name, so new visitors see real people winning straight away.',
                'Underneath, an "ending soon" row, category browsing (Landscaping, Home Improvements, Power Tools, Tech, Cash) and a recent-winners strip with photos keep people moving towards a competition page.',
            ], []],
            ['Instant wins at checkout', [
                'Some ticket numbers carry an instant prize of cash, site credit or tools. Players find out the moment they check out and still go into the main draw. Winnings paid as site credit go into the player’s wallet, ready to spend on the next competition, which keeps money on the site instead of leaving it.',
            ], ['Instant-win ticket numbers fixed before a competition opens', 'Site credit wallet spendable at checkout', 'Scratch-card style competitions, such as the trade-themed scratch card']],
            ['Built for UK prize competition rules', [
                'Every competition has one multiple-choice skill question, and only correct answers go into the draw. The [free postal entry route](/guides/free-entry-route-and-skill-questions/) is explained on the How it works page with the postal address, and postal entries have the same chance as paid ones. Players can set their own spend limits from their account.',
                'The site explains why there’s a question at all, in plain English, which helps with trust and with [Meta’s ad approval](/licensing/).',
            ], []],
            ['Live draws and automatic draws', [
                'Main draws are streamed on Facebook Live and the winner is contacted the same night. Smaller competitions can run as automatic draws, picked by a certified random number generator at the closing time, so the team isn’t on camera every evening.',
            ], []],
        ],
        'features' => ['Bespoke dark-and-gold design', 'Instant wins and scratch cards', 'Site credit wallet', 'Category browsing', 'Winners ticker and winners wall', 'Live and automatic draws', 'Skill question on every entry', 'Free postal entry', 'Player spend limits', 'Email sign-up for new competitions'],
        'result' => [
            'The site is live at topnotchandsuperiorprizes.co.uk with twelve competitions running at the time of writing (December 2026), from 5p cash draws to installed home-improvement prizes, and a growing list of named winners on the home page.',
        ],
        'read' => [['Instant-win games', '/mini-games/'], ['How site credit works', '/docs/site-credit/'], ['Live draws on our platform', '/docs/live-draws/'], ['Free entry routes and skill questions', '/guides/free-entry-route-and-skill-questions/']],
        'sources' => [['Topnotch & Superior Prizes: How it works', 'https://topnotchandsuperiorprizes.co.uk/how-it-works'], ['Gambling Commission: free draws and prize competitions', $gc]],
    ],

    '74-competitions' => [
        'headline' => 'a Northern Ireland competition site built on low odds and live draws',
        'title' => '74 Competitions Case Study: Competition Website in Northern Ireland',
        'meta' => 'How we built 74 Competitions in Northern Ireland: capped tickets, a skill question on every entry, instant wins and live Facebook draws.',
        'sector' => 'Vehicles, cash, vouchers and experiences',
        'location' => 'Strabane, Northern Ireland',
        'draws' => 'Facebook Live',
        'build' => $owned,
        'updated' => '2026-12-03',
        'intro' => [
            '74 Competitions is run by Bear and his team in Strabane. The brand is loud and confident, with a roaring bear logo and the line "Low odds. Big prizes.", and the site had to match it.',
            'We designed and built the site, set up payments and the instant wins. It’s now running what the team calls its first big one: a brand-new Yamaha quad or £2,500 cash.',
        ],
        'brief' => [
            'Northern Ireland is treated differently from Great Britain for prize competitions, so the team wanted to be careful: a genuine skill question on every entry and a free postal route on every competition, both easy to find.',
            'They also wanted the odds front and centre. Ticket numbers are capped, and every competition shows the price, the odds and the tickets left before anyone clicks Enter.',
        ],
        'sections' => [
            ['Odds and urgency on every card', [
                'The featured competition fills the top of the home page with a live countdown, the ticket price, the odds (for example 1 in 999) and the number of tickets left. Every competition card below repeats the same facts, with a sold-percentage bar and a cash alternative where there is one.',
                'A scrolling banner repeats the promise: low odds, big prizes, free postal entry, every draw live.',
            ], []],
            ['Four steps from entry to winner', [
                'The How it works page walks through pick a comp, answer the question, buy tickets and watch the live draw. Ticket numbers are emailed once payment is confirmed. Wrong answers aren’t entered into the draw.',
            ], ['Skill question on every entry', 'Ticket numbers emailed after payment', 'Every winner picked live on Facebook with a random number generator', 'Recent winners shown with name, ticket number and date']],
            ['Instant wins and a wallet', [
                'Some competitions have winning ticket numbers set before entries open. Match one and you win on the spot, and you stay in the main draw. Instant-win site credit lands in the player’s wallet and can be spent at checkout. The terms (it expires 30 days after issue and can’t be withdrawn) are spelled out on the page, as the [prize draw code](/guides/prize-draw-voluntary-code/) expects.',
            ], []],
            ['Free postal entry, explained properly', [
                'The postal route has its own section with the full address, what to include, that there’s one entry per envelope and that entries must arrive 48 hours before the draw. There is no per-person postal limit beyond overall ticket availability, and postal entries are treated exactly like paid ones.',
            ], []],
        ],
        'features' => ['Bespoke bear-branded design', 'Capped tickets with odds on every card', 'Live countdowns', 'Instant wins', 'Site credit wallet', 'Skill question on every entry', 'Free postal entry', 'Live Facebook draws', 'Recent winners with ticket numbers', 'VIP email sign-up'],
        'result' => [
            'The site is live at 74competitions.co.uk. At the time of writing (December 2026) the winners section lists more than a dozen named winners, from electric dirt bikes and football tickets to a £3,000 cash giveaway and a penthouse getaway.',
        ],
        'read' => [['Do you need a licence for prize competitions?', '/guides/licence-for-prize-competitions/'], ['Odds calculator', '/tools/odds-calculator/'], ['Instant wins', '/docs/instant-wins/'], ['Free postal entry on our platform', '/docs/free-postal-entry/']],
        'sources' => [['74 Competitions: How it works', 'https://74competitions.co.uk/how-it-works'], ['Gambling Act 2005, section 14', $s14]],
    ],

    'ftp-competitions' => [
        'headline' => 'weekly sport, lifestyle and cash prizes with a live community feel',
        'title' => 'FTP Competitions Case Study: Weekly Prize Competition Website',
        'meta' => 'How we built FTP Competitions: weekly sport, lifestyle and cash prizes with capped tickets, Lucky Dip, live stats and Facebook draws.',
        'sector' => 'Sport, lifestyle, vouchers and cash',
        'location' => 'Port Talbot, Wales',
        'draws' => 'Facebook Live',
        'build' => $owned,
        'updated' => '2026-12-03',
        'intro' => [
            'FTP Competitions, "For The People", runs a handful of prizes every week plus a regular Big Weekend Fun Money cash draw. The site is built around that rhythm: a new headline prize each week, low ticket prices and a community that comes back for the draws.',
            'We designed and built the site, connected card payments and launched it for the team’s first competitions in autumn 2026.',
        ],
        'brief' => [
            'The founders wanted a bold, sporty look (black, white and a strong yellow) and a site that made the business feel established from the start. That meant showing proof: winners, tickets sold and prizes awarded, updated automatically.',
        ],
        'sections' => [
            ['Live platform stats', [
                'A "Live platform stats" panel shows verified winners, prizes awarded, tickets sold and community members, all counted from real orders and draws. It turns a young business’s early wins into visible trust.',
            ], []],
            ['Choosing numbers', [
                'Players answer a simple skill question, then choose their numbers with Lucky Dip or pick them from the ticket selector. Bundle discounts are available on paid entries, and the free postal route is treated the same in the draw.',
            ], ['Lucky Dip or pick your own numbers', 'Bundle discounts on paid entries', 'Categories such as Cash & Vouchers and Sports', 'Countdowns and tickets left on every card']],
            ['Draws on Facebook Live', [
                'Every draw is streamed on Facebook with a verified random number generator, recordings stay available to watch back, and winners join the winners’ wall with permission. Prizes ship free and insured across the UK.',
            ], []],
            ['Community built in', [
                'Facebook, Instagram and an email club each get their own call to action, with early access and member-only draws for email subscribers, so every visitor has a way to stay in touch before they buy.',
            ], []],
        ],
        'features' => ['Bespoke black-and-yellow design', 'Live platform stats', 'Lucky Dip and ticket selector', 'Bundle discounts', 'Weekly headline prize', 'Live Facebook draws', 'Winners’ wall', 'Skill question and free postal entry', 'Email club with early access'],
        'result' => [
            'The site is live at ftpcompetitions.co.uk. Its own stats panel showed 16+ verified winners, over £4,100 of prizes awarded and over 4,100 tickets sold in its first months (December 2026).',
        ],
        'read' => [['Marketing a new competition site', '/guides/marketing-a-competition-site/'], ['Sale prices and bundles', '/docs/sale-prices-and-bundles/'], ['Tickets and numbers', '/docs/tickets-and-numbers/'], ['Ticket price calculator', '/tools/ticket-price-calculator/']],
        'sources' => [['FTP Competitions: How it works', 'https://ftpcompetitions.co.uk/how-it-works'], ['Gambling Commission: free draws and prize competitions', $gc]],
    ],

    'wild-win' => [
        'headline' => 'an outdoor-gear prize competition with a charity pledge and a members’ club',
        'title' => 'WildWinUK Case Study: Outdoor Gear Prize Competition Website',
        'meta' => 'How we built WildWinUK: an outdoor-gear competition site with Camp Wild bundles, a free members’ club, a charity pledge and verified draws.',
        'sector' => 'Outdoor and camping gear',
        'location' => 'Essex',
        'draws' => 'Live stream',
        'build' => $owned,
        'updated' => '2026-12-03',
        'intro' => [
            'WildWinUK gives away premium outdoor kit: ultralight tents, stoves and camping bundles. Its owner had already mocked up the site himself and knew exactly the feel he wanted: calm, natural and nothing like a typical neon competition site.',
            'We turned that mock-up into a polished, launch-ready site in a couple of weeks, and helped with the legal pages and launch.',
        ],
        'brief' => [
            'Stand out in a crowded market by looking like an outdoor brand first and a competition site second, while keeping every compliance detail in place: skill question, free postal route, age checks and clear prize draw rules.',
        ],
        'sections' => [
            ['An outdoor brand, not a casino', [
                'The design uses full-width photography, a light, editorial header and a serif display font. The hero shows the live competition (for example Camp Wild 3, a refreshed camping bundle) with the ticket price, total tickets, per-person cap and a countdown to the draw.',
            ], []],
            ['The Wild Club', [
                'A free membership: sign up to marketing emails and you’re in. Members get 24 hours’ early access to new competitions, 10% off every order applied automatically at checkout, and entry into a monthly members-only giveaway. Leaving is as simple as turning marketing off in your account.',
            ], ['Early access for members', 'Automatic member discount at checkout', 'Monthly members-only giveaway, no purchase needed']],
            ['Giving back', [
                'Five percent of quarterly profits goes to nature and wildlife causes, and the site has a charity page that publishes where each donation goes. It gives people a reason to choose WildWinUK over a generic competition site.',
            ], []],
            ['Fair, verified draws', [
                'Ticket numbers are issued in sequence. At the close the entry list is locked, the winning number comes from a third-party random number generator on the live stream, and the entry list and result go into a public draw archive. Postal entries share the same pool, and winners pass age and identity checks before a prize is released.',
            ], []],
        ],
        'features' => ['Bespoke outdoor-brand design', 'Rotating themed bundles', 'Per-person ticket caps', 'Free Wild Club membership', 'Automatic member discount', 'Charity pledge page', 'Draw archive with entry lists', 'Skill question and free postal entry', 'Age and identity checks'],
        'result' => [
            'WildWinUK is live at wildwin.co.uk, running its Camp Wild series of bundle competitions with winners published on the site.',
        ],
        'read' => [['How to start a competition business', '/guides/start-a-competition-website/'], ['Engagement tools', '/docs/engagement-tools/'], ['Discount codes', '/docs/discount-codes/'], ['How draws work', '/docs/how-draws-work/']],
        'sources' => [['WildWinUK: How it works', 'https://wildwin.co.uk/how-it-works'], ['Voluntary Code of Good Practice for Prize Draw Operators', $code]],
    ],

    'ca-competitions' => [
        'headline' => 'an influencer’s competition site, live within a week',
        'title' => 'CA Competitions Case Study: Influencer Competition Website',
        'meta' => 'How we built CA Competitions for creator Callum Abroad: live within a week of the first call, and the first competition sold out.',
        'sector' => 'Travel, cash and experiences',
        'location' => 'UK',
        'draws' => 'X (Twitter)',
        'build' => $owned,
        'updated' => '2026-12-03',
        'intro' => [
            'CA Competitions belongs to travel creator Callum Abroad. His audience already follows him around the world, so the competitions are built around that: cash prizes and an all-expenses-paid mystery trip to join him somewhere in the world.',
            'The site went live within a week of our first call, and the first competition sold out.',
        ],
        'brief' => [
            'Launch fast while the audience was engaged, with the creator’s face and voice all over the site, card payments ready on day one and draws streamed where his followers already are.',
        ],
        'sections' => [
            ['The creator up front', [
                'The logo, hero and prize images feature Callum himself, and the copy is written in his voice. The featured competition shows a live countdown, tickets sold and remaining, the price per entry and the total tickets, with a single Enter Now button.',
            ], []],
            ['Simple entry', [
                'Players answer a skill question, then choose their numbers with Lucky Dip or the ticket selector. Payment is by card or PayPal, bundle discounts are available, and the free postal route is explained on the How it works page.',
            ], ['Lucky Dip or pick your own numbers', 'Card and PayPal payments', 'Bundle discounts', 'Free postal entry with equal chances']],
            ['Draws on X', [
                'Winners are drawn live on X with a verified random number generator, so the draw happens in front of the audience that entered. Winners join the winners’ wall.',
            ], []],
        ],
        'features' => ['Creator-led design', 'Live within a week', 'Live countdowns', 'Lucky Dip and ticket selector', 'Card and PayPal payments', 'Bundle discounts', 'Draws streamed on X', 'Skill question and free postal entry'],
        'result' => [
            'Live within a week of the first call, and the first competition sold out. CA Competitions is live at cacompetitions.co.uk with cash and travel prizes running.',
        ],
        'read' => [['Competition sites for influencers', '/influencers/'], ['Payment gateways for competition websites', '/guides/payment-gateways-for-competition-websites/'], ['Live draws', '/docs/live-draws/']],
        'sources' => [['CA Competitions: How it works', 'https://cacompetitions.co.uk/how-it-works'], ['ASA: influencers’ guide to making clear that ads are ads', 'https://www.asa.org.uk/resource/influencers-guide.html']],
    ],

    'pitlane-comps' => [
        'headline' => 'a motorsport competition site rebuilt after a bad experience',
        'title' => 'Pitlane Comps Case Study: Motorsport Prize Competition Website',
        'meta' => 'How we rebuilt Pitlane Comps: motorsport skill questions, track-day instant-win scratchcards, live Facebook draws and a winners’ wall.',
        'sector' => 'Motorsport, track days and cash',
        'location' => 'Lincolnshire',
        'draws' => 'Facebook Live',
        'build' => $owned,
        'updated' => '2026-12-03',
        'intro' => [
            'Pitlane Comps is built by racing fans, for racing fans: track-day kit, tyre warmers, motorsport tech and cash. The owners came to us after a poor experience with a previous developer and wanted a clean, professional site they could rely on.',
        ],
        'brief' => [
            'Rebuild the site properly, keep the motorsport identity, and support the draw formats the team runs: standard live draws, automatic draws and instant wins for car, bike and general prizes.',
        ],
        'sections' => [
            ['Motorsport through and through', [
                'Pink-and-black branding, a checkered-flag logo and copy like "Three steps to the grid" and "Every entry. Every lap." The skill questions are motorsport questions too, on history, rules and drivers.',
            ], []],
            ['Instant-win scratchcards', [
                'Long-running instant-win competitions, such as a track-day tyre bundle scratchcard from under £1 a ticket, sit alongside the main draws. Players see straight away whether they’ve won and stay in the main draw.',
            ], ['Instant wins for car, bike and general prizes', 'Long-running scratchcard competitions', 'Lucky Dip or ticket selector']],
            ['Draws, delivery and winners', [
                'Every draw is livestreamed on Facebook with recordings available to watch back. Winners are contacted within 48 hours, prizes are dispatched within 5 to 7 working days with free insured UK delivery, and the winners’ wall shows real names and prizes.',
            ], []],
            ['Ready for advertising', [
                'Clear free entry, 18+ messaging, card-only payments and a responsible-play page are all part of what Meta looks for before approving competition ads. We supported the team with their [Meta RMG application](/licensing/).',
            ], []],
        ],
        'features' => ['Motorsport branding', 'Motorsport skill questions', 'Instant-win scratchcards', 'Lucky Dip and ticket selector', 'Bundle discounts', 'Live Facebook draws with recordings', 'Winners’ wall', 'Free postal entry', 'Email list sign-up'],
        'result' => [
            'Pitlane Comps is live at pit-lanecomps.co.uk, running main draws and instant-win scratchcards, with its winners’ wall growing. Its newsletter sign-up says it has 2,500+ motorsport fans on the list (December 2026).',
        ],
        'read' => [['Meta RMG approval, step by step', '/guides/meta-rmg-approval/'], ['Moving from another platform', '/migrate/'], ['Instant wins', '/docs/instant-wins/']],
        'sources' => [['Pitlane Comps: How it works', 'https://pit-lanecomps.co.uk/how-it-works'], ['Gambling Commission: free draws and prize competitions', $gc]],
    ],

    'reg-raffle' => [
        'headline' => 'a monthly prize draw where your number plate is your ticket',
        'title' => 'The Reg Raffle Case Study: Custom Prize Draw Platform',
        'meta' => 'How we built The Reg Raffle, a bespoke prize draw platform where your number plate is your ticket, with rollovers and V5C winner checks.',
        'sector' => 'Cash and private number plates',
        'location' => 'County Durham',
        'draws' => 'Live stream',
        'build' => 'Bespoke platform, owned by the client',
        'updated' => '2026-12-03',
        'intro' => [
            'The Reg Raffle has an idea nobody else has: you don’t buy a ticket number, your car’s registration plate is your ticket. Each month there are three tax-free cash draws, £1 to win £1,000, £2 to win £2,000 and £3 to win £3,000, plus weekly and monthly live draws from 50p.',
            'An idea like that doesn’t fit an off-the-shelf competition platform. We did the branding, design and build as a fully bespoke platform, including the draw logic, and the client owns it outright.',
        ],
        'brief' => [
            'Build ticketing around number plates rather than ticket numbers, with rules no standard platform supports: enter the same plate as many times as you like, a minimum number of entries for each monthly draw, and a rollover to next month if the minimum isn’t met.',
            'Winners have to prove the plate is theirs before they’re paid, and there’s a free postal route for both the plate draws and the live draws.',
        ],
        'sections' => [
            ['Type your reg onto the plate', [
                'The home page is the entry form: a full-width UK number plate you type straight onto. Below it, three ticket stubs for the £1, £2 and £3 draws with quick picks for 1, 5, 10 or a custom number of entries, and an "all three draws" option. Each draw shows how close it is to its minimum.',
            ], []],
            ['Rules built into the platform', [
                'The monthly plate draws need a minimum number of entries. If a draw doesn’t reach it, there’s no draw that month and every entry carries into the next month’s draw at the same price. Live draws always pick a winner. All of this runs in the platform, not in a spreadsheet.',
            ], ['Unlimited entries per plate', 'Minimum entries with automatic rollover', 'Live draws from 50p, weekly and monthly', 'Customer accounts with entries, wins, transactions and spend limits']],
            ['Winners prove it', [
                'Before a prize is paid, the winner shows the V5C logbook in their name, and uploads ID through their account for the team to approve. If the plate isn’t theirs, the prize rolls over. It keeps the draw fair and the promise simple.',
            ], []],
            ['Free entry by post', [
                'Plate draws and live draws can both be entered free by post, with the address on the home page and a dedicated free entry page. Posts must arrive at least two working days before the closing date.',
            ], []],
        ],
        'features' => ['Brand identity and logo', 'Fully bespoke platform', 'Number-plate ticketing', 'Three monthly cash draws', 'Minimum entries and rollover', 'Weekly and monthly live draws', 'V5C and ID winner checks', 'Player accounts and spend limits', 'Free postal entry'],
        'result' => [
            'The Reg Raffle launched in December 2026 at theregraffle.co.uk, with £6,000 of tax-free cash up for grabs in its first month and its first plate draws drawn live on Christmas Day.',
        ],
        'read' => [['Custom platforms you own', '/custom-platforms/'], ['How draws work', '/docs/how-draws-work/'], ['Raffle vs lottery vs prize competition', '/guides/licence-for-prize-competitions/']],
        'sources' => [['The Reg Raffle: free entry', 'https://theregraffle.co.uk/free-entry'], ['Gambling Commission: raffling a house or car', 'https://www.gamblingcommission.gov.uk/public-and-players/guide/page/raffling-a-house-or-car']],
    ],

    'wds-competitions' => [
        'headline' => 'win genuine WDS Originals BMW builds, with sequential tickets and event sales',
        'title' => 'WDS Competitions Case Study: BMW Car Competition Website',
        'meta' => 'How we built WDS Competitions for a BMW workshop: low ticket numbers, bundles, sequential numbers across every sale and Instagram draws.',
        'sector' => 'Cars, parts and workshop builds',
        'location' => 'England',
        'draws' => 'Instagram Live',
        'build' => $owned,
        'updated' => '2026-12-03',
        'intro' => [
            'WDS Originals builds high-performance and modern classic BMWs, from refreshed OEM+ cars to race-inspired track builds. WDS Competitions lets people win them, starting with an Estoril Blue E46 330Ci Clubsport, one of an estimated 600 ever built.',
            'We designed and built the site, plus a staff-only tool for selling tickets in person at events.',
        ],
        'brief' => [
            'The cars are the star, so the site needed to feel like a premium automotive brand. The workshop also sells tickets face to face at events, and every ticket, whether online, by post or at an event, had to come from one numbered run so the draw is simple to verify.',
        ],
        'sections' => [
            ['A car page worthy of the car', [
                'The hero is the car itself, with a sticky entry panel showing the odds per ticket, total tickets, a countdown, tickets sold and the bundle prices (one ticket, 3 for, 10 for, with the saving shown). Your odds update as you change the quantity.',
                'Below, the full spec, photos and a "watch the build" link tell the story of the car, from gearbox and paint to the refreshed engine.',
            ], []],
            ['One run of numbers for every sale', [
                'Online, postal and event entries all take the next ticket numbers in sequence from one run. Numbers are emailed instantly at checkout. When the competition closes the entry list is locked and the winning number is drawn live on Instagram from numbered chips, and the result is recorded so anyone can check it.',
            ], ['Sequential ticket numbers across every channel', 'Staff-only event sales page', 'Bundle pricing with savings shown', 'Per-person maximum', 'Free-to-enter competitions, one per person']],
            ['Clear and careful', [
                'Payments are by debit card only through Cashflows, with a free postal entry route on every paid competition, a complaints page, a refunds page and links to GamCare and GambleAware. Players can set limits or take a break from their account at any time.',
            ], []],
        ],
        'features' => ['Premium automotive design', 'Car spec and build story pages', 'Bundle pricing', 'Live odds as you choose tickets', 'Sequential ticket numbers', 'Staff-only event sales', 'Instagram live draws', 'Draw verification page', 'Debit cards only', 'Responsible play tools'],
        'result' => [
            'WDS Competitions is live at wdscompetitions.co.uk with the E46 Clubsport as its first main event, drawn live on Christmas Eve, alongside coilovers and a bespoke BMW engine table.',
        ],
        'read' => [['Tickets and numbers', '/docs/tickets-and-numbers/'], ['Verifiable draws with Verity', '/verity/'], ['Responsible play tools', '/docs/responsible-play-tools/']],
        'sources' => [['WDS Competitions: How it works', 'https://wdscompetitions.co.uk/how-it-works'], ['Voluntary Code of Good Practice for Prize Draw Operators', $code]],
    ],

    'real-people-competitions' => [
        'headline' => 'cash and tech prizes with instant wins and verifiable draws',
        'title' => 'Real People Competitions: Instant Win Competition Website',
        'meta' => 'How we built Real People Competitions: cash and tech prizes, instant wins, Apple Pay and Google Pay, and draws anyone can verify.',
        'sector' => 'Cash, tech and watches',
        'location' => 'Deeside, Flintshire',
        'draws' => 'Facebook Live',
        'build' => $owned,
        'updated' => '2026-12-03',
        'intro' => [
            'Real People Competitions is fronted by its two founders, who appear in the logo. The brand promise is in the name: real people, real prizes, real excitement.',
            'We built the site on our latest platform, with instant wins, a player wallet and draws that anyone can check.',
        ],
        'brief' => [
            'Give players confidence from the first screen: draw dates set up front, every main draw streamed, results anyone can verify, and fast payouts. And make instant wins a big part of the experience without losing the main draw.',
        ],
        'sections' => [
            ['Instant wins, revealed on the spot', [
                'Prizes are locked to random ticket numbers before a competition opens. Buy your tickets and you find out straight away if you’ve landed one, and you’re still in the main draw either way. A competition like the £1,000 Money Drop combines a £250 main prize with £750 of instant wins across 60 winning numbers.',
            ], ['60+ instant wins in a single competition', 'Winning numbers shown as they’re claimed', 'Postal entries can win instant prizes too']],
            ['Verifiable draws', [
                'Each draw publishes a record (the entries, the time and a seed fingerprint) so anyone can check the result in their own browser. Paid and postal entries share the same ticket range and the same draw, with a hard per-person entry cap. This is [Verity](/verity/), our verifiable draw engine.',
            ], []],
            ['Paying and playing', [
                'Players pay by card, Apple Pay, Google Pay or site credit, and their numbers are allocated at random. Accounts include a wallet and credit, my tickets and spend limits, linked from the top banner ("Play responsibly, set your spend limits"). Cash prizes are paid by bank transfer once ID is verified.',
            ], []],
            ['Free entry for everyone', [
                'Every competition can be entered free by post, with the full postcard rules on the How it works page. Some competitions are free to enter online too, such as a £250 cash giveaway.',
            ], []],
        ],
        'features' => ['Founder-led branding', 'Instant wins on random numbers', 'Verifiable draws (Verity)', 'Card, Apple Pay and Google Pay', 'Site credit wallet', 'Per-person entry caps', 'Spend limits in every account', 'Free postal entry', 'Live Facebook draws', 'Category filters'],
        'result' => [
            'Real People Competitions is live at realpeoplecompetitions.co.uk, running cash, tech and instant-win competitions with winners and ticket numbers listed on the home page.',
        ],
        'read' => [['Verity: draws anyone can check', '/verity/'], ['Instant wins', '/docs/instant-wins/'], ['Site credit', '/docs/site-credit/'], ['The prize draw code', '/guides/prize-draw-voluntary-code/']],
        'sources' => [['Real People Competitions: How it works', 'https://realpeoplecompetitions.co.uk/how-it-works'], ['Voluntary Code of Good Practice for Prize Draw Operators', $code]],
    ],

    'cash-grab-competitions' => [
        'headline' => 'cash prizes from 17p, with every draw streamed live',
        'title' => 'Cash Grab Competitions Case Study: Cash Prize Competition Website',
        'meta' => 'How we built Cash Grab Competitions: tax-free cash prizes from 17p a ticket, basket checkout, site credit, published entry lists and live-streamed draws.',
        'sector' => 'Cash, vouchers and tech',
        'location' => 'UK',
        'draws' => 'Facebook Live',
        'build' => $owned,
        'updated' => '2026-12-03',
        'intro' => [
            'Cash Grab Competitions is about cash: tax-free prizes paid by bank transfer within 24 hours of the draw, with tickets from 17p. We designed and built the site around the brand’s black and lime-green logo.',
        ],
        'brief' => [
            'The team came to us with a clear list: customer accounts, live draws with a random number generator and a winner reveal, basket checkout for several competitions, email and SMS lists, optional discount tiers, a public entry list, a winners archive, discount codes, an admin stats dashboard, live countdowns and an FAQ.',
        ],
        'sections' => [
            ['Entry lists in public', [
                'Every competition publishes its entry list, and the draw is streamed on Facebook with the entry list on screen throughout. Unsold numbers are excluded, so the winner is always a real entry. It’s the simplest way to show the draw is fair.',
            ], []],
            ['A basket, not a single checkout', [
                'Players can add several competitions to one basket and check out once, by card, Apple Pay, Google Pay or site credit. Ticket numbers are allocated at random and shown on the confirmation screen and by email. Per-person limits show before you pay.',
            ], ['Basket checkout across competitions', 'Quick-pick ticket buttons', 'Odds shown at sell-out and right now', 'Filters for ending soon and nearly sold out']],
            ['Offers when they’re needed', [
                'Discount tiers and early-bird discounts are built in but optional per competition, so the team can switch them on only when a competition needs a push. Free auto-draw competitions, such as £30 of site credit, bring new people in.',
            ], []],
            ['Trust signals everywhere', [
                'The home page shows the company number, "streamed live", "free by post" and "from 17p" right under the hero, and links to the team’s Trustpilot reviews. Physical prizes are delivered free, or winners take the cash alternative.',
            ], []],
        ],
        'features' => ['Bespoke black-and-lime design', 'Basket checkout', 'Public entry lists', 'Live-streamed draws', 'Live countdowns', 'Optional discount tiers', 'Site credit', 'Email and SMS lists', 'Admin stats dashboard', 'Free postal entry'],
        'result' => [
            'Cash Grab Competitions is live at cashgrabcompetitions.co.uk with seven competitions running at the time of writing (December 2026), from a £1,000 tax-free cash draw to a £15K Cash Drop.',
        ],
        'read' => [['What it costs to start a competition business', '/guides/cost-to-start-a-competition-business/'], ['Orders', '/docs/orders/'], ['Reports', '/docs/reports/'], ['Discount codes', '/docs/discount-codes/']],
        'sources' => [['Cash Grab Competitions: How it works', 'https://cashgrabcompetitions.co.uk/how-it-works'], ['Gambling Commission: free draws and prize competitions', $gc]],
    ],

    'vaultnine' => [
        'headline' => 'a darts prize competition platform built for busy draw nights',
        'title' => 'VaultNine Competitions Case Study: Darts Prize Competition Website',
        'meta' => 'How we built VaultNine Competitions: a darts prize competition site with weekly live draws, instant wins and site credit.',
        'sector' => 'Darts',
        'location' => 'UK',
        'draws' => 'Facebook Live',
        'build' => $owned,
        'updated' => '2026-12-03',
        'intro' => [
            'VaultNine Competitions gives away premium darts gear every week: signed shirts, dart sets, boards and more. It’s one of our longest-running builds, and a lot of what our other clients use was proven here first.',
        ],
        'brief' => [
            'Handle busy weekly draw nights with several competitions closing at once, keep regular players coming back with a VIP group and offers, and add instant wins and site credit as the business grew.',
        ],
        'sections' => [
            ['Built for draw night', [
                'The featured competition shows the ticket price, tickets left and a sold bar, with the rest of the week’s competitions underneath. Draw results and winners have their own pages, and a VIP group banner runs across the top of every page.',
            ], []],
            ['Instant wins and site credit', [
                'Instant-win competitions and a site credit wallet were added as the business grew, so prizes and refunds can be paid as credit and spent on the next draw.',
            ], ['Weekly live draws', 'Instant wins', 'Site credit wallet', 'VIP group sign-up']],
        ],
        'features' => ['Darts-focused design', 'Weekly live draws', 'Instant wins', 'Site credit', 'Draw results and winners pages', 'VIP group banner', 'Free postal entry'],
        'result' => [
            'VaultNine Competitions is live at vaultninecompetitions.co.uk, running darts competitions every week.',
        ],
        'read' => [['Engagement tools', '/docs/engagement-tools/'], ['Site credit', '/docs/site-credit/'], ['Instant-win games', '/mini-games/']],
        'sources' => [['VaultNine Competitions', 'https://vaultninecompetitions.co.uk/'], ['Gambling Commission: free draws and prize competitions', $gc]],
    ],
];
