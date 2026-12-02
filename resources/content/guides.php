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
        'keywords' => ['primary' => 'how to start a competition business uk', 'secondary' => ['start a raffle business uk', 'how to start a prize competition website', 'competition business start up costs']],
        'legal' => true,
        'title' => 'How to Start a Competition Business in the UK (2026 Guide)',
        'h1' => 'How to start a competition business in the UK',
        'description' => 'Start a UK prize competition or raffle business step by step: the licence question, free entry, payments, website, Voluntary Code, Meta approval, costs and launch.',
        'published' => '2026-12-01',
        'updated' => '2026-12-02',
        'answer' => 'To start a competition business in the UK, set up a limited company, design every competition so it stays outside lottery rules (a genuine skill test or a free entry route that’s as easy as paying), write clear terms, get a specialist payment provider, choose a competition platform, follow the government’s Voluntary Code and get Meta’s written permission before advertising. Then launch with prizes you can afford to give away whatever your sales.',
        'sections' => [
            ['h' => 'What is a competition business?', 'p' => [
                'A competition business sells entries into draws for prizes such as cars, cash, holidays and tech, usually through its own website and promoted on social media. People call them **raffle businesses**, **prize competition sites** or **prize draw sites**, and use the words interchangeably. In law they aren’t the same thing, and the difference decides whether you need a licence.',
                'In Great Britain, a **lottery** is an arrangement where people pay to take part and prizes are given out by chance. A **raffle** is a kind of lottery. A **prize competition** is one where the result depends on skill, knowledge or judgement that genuinely stops a significant share of people from entering or winning. A **free draw** is a draw that people can enter without paying, by a free route that’s as easy and as visible as the paid one. Prize competitions and free draws aren’t gambling under the Gambling Act 2005; lotteries are, and only licensed or exempt lotteries can run, never for private or commercial profit.',
                'It’s a big market. Research commissioned by the Department for Culture, Media and Sport in 2023 put it at £1.3 billion a year, with 7.4 million adults taking part and more than 400 operators, which is why the government introduced a Voluntary Code for the sector in 2025.',
                'So a profitable “raffle business” is, legally, a business running prize competitions or free draws. This guide walks through each step in order, with a link to the detailed guide for each.',
            ], 'more' => 'licence-for-prize-competitions'],
            ['h' => '1. Choose your model', 'p' => [
                'Almost every UK competition site uses one of two legal models, sometimes both:',
            ], 'table' => [
                'caption' => 'The two models UK competition sites use',
                'head' => ['', 'Prize competition (skill)', 'Free draw (free entry route)'],
                'rows' => [
                    ['What keeps it legal', 'A question or task hard enough to stop a significant proportion of people entering or winning', 'A free way to enter that’s no more expensive and no less convenient than paying, publicised as clearly'],
                    ['Main risk', 'Questions too easy, such as obvious multiple choice, turn it back into a lottery', 'A free route that’s hidden, harder or treated differently turns it back into a lottery'],
                    ['What most sites do', 'Rarely relied on alone today', 'Free postal entry on every competition, often with a question as well'],
                ],
            ], 'after' => [
                'Then decide what you’ll sell. Main draws for a big prize sell a fixed number of tickets with a draw date. **Instant wins** give some ticket numbers a prize straight away, which players love but which the Voluntary Code treats more strictly. Many sites pick a niche, such as cars, motorbikes, fishing, darts or tech, because a focused audience is cheaper to reach than everyone.',
            ]],
            ['h' => '2. Set up the business', 'steps' => [
                ['Form a limited company.', 'Registering a private limited company online with Companies House costs £100 (from 1 February 2026), plus £50 a year for the confirmation statement. A company keeps the business separate from your personal finances, and payment providers expect one.'],
                ['Open a business bank account.', 'Your payment provider pays out to it, and it keeps your prize money and costs easy to follow.'],
                ['Pay the ICO data protection fee.', 'You’ll hold customers’ names, addresses and payment records, so you’ll almost certainly need to pay it. For most new businesses it’s the tier 1 fee of £52 a year (£47 by Direct Debit). Check with the [ICO’s fee checker](https://ico.org.uk/for-organisations/data-protection-fee/).'],
                ['Talk to an accountant.', 'Ask about VAT and how to account for prize costs and ticket income before you sell your first ticket, not after.'],
            ]],
            ['h' => '3. Do you need a gambling licence?', 'p' => [
                'Not if every competition you run is a genuine prize competition or a free draw that meets the conditions in the Gambling Act 2005. You do need one (and in practice can’t get one for a profit-making business) if your competitions are really lotteries.',
                'For a free draw, the Act and the Gambling Commission’s guidance say the free route must be:',
            ], 'list' => [
                'available by post at an ordinary first- or second-class stamp, or another route that’s no more expensive and no less convenient than paying;',
                'publicised as clearly as the paid route, so people can make a real choice;',
                'treated exactly the same as paid entries when prizes are given out.',
            ], 'after' => [
                'For a prize competition, the skill must stop a significant proportion of people from entering or from winning. The Gambling Commission says multiple-choice questions and second chances rarely meet that test. It also says it doesn’t approve individual competitions, so the responsibility is yours. Get your set-up checked by a solicitor who knows gambling law.',
            ], 'more' => 'licence-for-prize-competitions'],
            ['h' => '4. Set up your free entry route', 'p' => [
                'Most sites offer free postal entry on every competition: an entrant posts their details and answer to your address, and gets one entry per envelope, exactly like a paid ticket. To keep it genuine:',
            ], 'list' => [
                'Show how to enter free on every competition page and in your terms, before checkout.',
                'Give enough time for posted entries to arrive before the draw closes.',
                'Add postal entries to the same draw with the same chance of winning.',
                'Don’t ask for anything a paid entrant doesn’t have to give, such as special delivery.',
            ], 'after' => [
                'On RaffleLabs, every competition gets a free entry page and postal entries go into the same draw as paid tickets.',
            ], 'more' => 'free-entry-route-and-skill-questions'],
            ['h' => '5. Write your terms and conditions', 'p' => [
                'Your terms are what payment providers, Meta and unhappy customers will read first. They should cover who can enter (18+, UK residents), the free entry route, how and when draws happen, what happens if a competition doesn’t sell out, how winners are contacted and paid, cash alternatives, refunds, complaints and your company details.',
                'Pay a solicitor to draft them rather than copying another site’s. RaffleX estimates solicitor-drafted terms at around £700 + VAT; prices vary, so get a quote.',
            ]],
            ['h' => '6. Get a payment provider that accepts competitions', 'id' => 'payments', 'p' => [
                'This is where most new operators get stuck. Mainstream providers list gambling, lotteries, raffles and sweepstakes among the businesses they restrict: Stripe, for example, only supports them with explicit prior approval. In practice, competition sites use specialist providers such as Cashflows and DNA Payments, which approve them after checks.',
                'Apply once your company, terms and website are ready to show, because the provider will review all three. Expect questions about your free entry route, age checks and how draws work.',
            ], 'more' => 'payment-gateways-for-competition-websites', 'after' => [
                'RaffleLabs supports both Cashflows and DNA Payments, and our [payment gateway service](/payment-gateway/) helps you apply.',
            ]],
            ['h' => '7. Choose your website', 'p' => [
                'Your site has to sell tickets under heavy last-minute traffic, run instant wins, take free entries, hold site credit, apply spending limits and run draws people can trust. There are three ways to get one:',
            ], 'table' => [
                'caption' => 'Ways to get a competition website',
                'head' => ['', 'Up-front cost', 'Ongoing cost', 'Best for'],
                'rows' => [
                    ['Hosted competition platform', 'Nothing to set up yourself, or a one-off fee to have it built', 'A monthly fee plus a fee per order', 'Most new businesses'],
                    ['Bespoke build by an agency', 'Usually thousands of pounds', 'Hosting, support and developer time', 'Established operators with specific needs'],
                    ['WordPress with a competition plugin', 'Theme and plugin licences', 'Hosting, updates, security and fixes, which you manage', 'People who already run WordPress sites'],
                ],
            ], 'after' => [
                'Compare real, published prices in our [cost guide](/guides/competition-website-cost/) and [platform comparison](/compare/), and read [WordPress vs a competition platform](/guides/wordpress-vs-competition-platform/) if you’re weighing up a plugin.',
            ]],
            ['h' => 'What should a competition website do?', 'p' => [
                'Whichever route you take, check the site handles these before you commit, because adding them later is slow and expensive:',
            ], 'list' => [
                '**Free postal entry** on every competition, added to the same draw as paid tickets.',
                '**Instant wins** that reveal prizes the moment a ticket is bought, with the odds shown.',
                '**Card checks** that block credit cards on instant wins and cap credit card spending, as the Voluntary Code asks.',
                '**Spending limits, cool-off and self-exclusion** that players control themselves.',
                '**Site credit and referrals**, so you can reward players without paying out cash.',
                '**Draws people can check**, run by an auditable random process rather than a spreadsheet.',
                '**Speed on draw nights**, when sales bunch up in the final hours before a competition closes.',
                '**A winners page** that updates itself after every draw.',
            ], 'after' => [
                'You can see how RaffleLabs handles each of these on our [features page](/features/).',
            ]],
            ['h' => '8. Follow the Voluntary Code', 'p' => [
                'The government published the Voluntary Code of Good Practice for Prize Draw Operators on 20 November 2025. Operators that signed up had until 20 May 2026 to comply. It isn’t law, but payment providers, Meta and players increasingly look for it. Its main asks:',
            ], 'list' => [
                'a free entry route shown clearly before purchase, and as easy as paying;',
                '18+ only, with reasonable age checks;',
                'no more than £250 a month per player on credit cards, and no credit cards for instant-win draws;',
                'spending limits players can set, and account suspension on request;',
                'draws overseen by an independent person or run by a verifiably random, auditable process;',
                'advertised prizes always awarded, with no cutting prizes or moving end dates because sales are slow.',
            ], 'more' => 'prize-draw-voluntary-code'],
            ['h' => '9. Get Meta’s permission to advertise', 'id' => 'meta-approval', 'p' => [
                'Meta’s advertising rules treat paid competitions as online gambling and gaming, because there’s money in both the entry and the prize. You need Meta’s prior written permission before running ads on Facebook or Instagram, and ads can’t target under-18s. Applications usually ask for your company details, your terms and evidence that your competitions are lawful, often a legal opinion. Nera Marketing lists a legal opinion from £1,195.',
                'Organic posts and live draws on your own page don’t need ad approval, which is why most sites build an audience there first.',
            ], 'more' => 'meta-rmg-approval', 'after' => [
                'We prepare the application for sites we build: see [Meta RMG licensing](/licensing/).',
            ]],
            ['h' => '10. Choose prizes and price your tickets', 'p' => [
                'Your prize budget is your biggest cost and your biggest risk. The Voluntary Code says you shouldn’t cut a prize, extend a draw or cancel it because tickets haven’t sold, so plan every competition as if it might not sell out.',
                'Work out the numbers before you list a competition. A worked example (not a recommendation):',
            ], 'list' => [
                'A prize that costs you £1,000, with 2,000 tickets at 99p, takes £1,980 if it sells out.',
                'Take off card fees, the platform’s fees and any marketing, and that’s your margin.',
                'If only 800 tickets sell, it takes £792 and you still give away a £1,000 prize.',
            ], 'after' => [
                'Start with prizes you can afford to give away at low sales, show the maximum number of tickets so players can judge their chances, and grow prize values as your audience grows.',
            ], 'more' => 'cost-to-start-a-competition-business'],
            ['h' => '11. Launch', 'steps' => [
                ['Test everything.', 'Buy tickets, enter by post, win an instant prize and run a test draw before you open.'],
                ['Launch with a few competitions.', 'Mix price points and add instant wins so players have something to win straight away.'],
                ['Run your first draws live.', 'A live draw on Facebook, TikTok or YouTube is the simplest way to show people the winner is real.'],
                ['Publish your winners.', 'A winners page with real names and photos (with permission) sells your next competition.'],
            ]],
            ['h' => 'Mistakes that turn a competition into a lottery', 'p' => [
                'Most problems come from small details rather than the big decisions. Watch for these:',
            ], 'list' => [
                '**A hidden free route.** Mentioning postal entry only deep in your terms, or in small print on an advert, isn’t publicising it as clearly as the paid route. The ASA has upheld complaints about exactly this.',
                '**A harder free route.** Asking postal entrants for special delivery, a printed form, extra details or a shorter deadline makes the free route less convenient than paying.',
                '**Treating free entries differently.** Capping postal entries more tightly than paid ones, or leaving them out of instant wins, means the prize system distinguishes between the routes.',
                '**Questions anyone can answer.** “What colour is a red car?” with three options doesn’t stop a significant proportion of people entering or winning, so it isn’t a skill test.',
                '**Changing the rules mid-competition.** Extending the end date, swapping the prize or cancelling because sales are slow breaks the Voluntary Code and your own terms, and damages trust fast.',
            ]],
            ['h' => 'Your first 90 days', 'p' => [
                'The first three months are about building trust and a regular audience, not big prizes. Post every day, go live for every draw, answer every message quickly and pay winners fast. Collect email addresses and phone numbers (with consent) so you can tell people about new competitions without paying for ads each time.',
                'Track what sells: which prizes, which price points and which days. Use site credit and referral rewards to bring players back, and only raise prize values once you can sell out the ones you have.',
            ], 'steps' => [
                ['Days 1–30: prove you’re real.', 'Run small, quick-selling competitions, draw every one live, and publish each winner with their permission. Your aim is a winners page and a handful of genuine reviews.'],
                ['Days 31–60: build a list.', 'Grow your page with giveaways that are free to enter, encourage players to join your email list and WhatsApp or Facebook group, and start a referral reward.'],
                ['Days 61–90: grow carefully.', 'Increase prize values one step at a time, add instant wins to your best sellers, and once Meta has approved you, test small ad budgets on the competitions that already sell.'],
            ], 'more' => 'marketing-a-competition-site'],
            ['h' => 'How much does it cost to start, and how long does it take?', 'p' => [
                'The fixed costs to get going are mostly paperwork and your website. Published prices and statutory fees at the time of writing:',
            ], 'table' => [
                'caption' => 'Start-up costs for a UK competition business',
                'head' => ['Cost', 'Typical amount', 'Notes'],
                'rows' => [
                    ['Company registration', '£100', 'Online, from 1 February 2026; then £50 a year'],
                    ['ICO data protection fee', '£52 a year', 'Tier 1; £47 by Direct Debit'],
                    ['Terms and conditions', 'Around £700 + VAT', 'RaffleX’s estimate for solicitor-drafted terms'],
                    ['Legal opinion for Meta', 'From £1,195', 'As listed by Nera Marketing'],
                    ['Website', '{we_build} to build with us, or free to set up yourself', 'Then {monthly} a month plus {per_order} per paid order on RaffleLabs'],
                    ['Prizes', 'Your choice', 'Your biggest cost; budget for low sales'],
                ],
            ], 'after' => [
                'Remember the running costs too: card processing on every payment, your platform’s monthly and per-order fees, postage for prizes, accountancy, and the marketing that gets people to your site. Prizes come out of ticket income, so your cash flow is tightest in the first few months before you have a regular audience.',
                'The slowest steps are usually payment approval and Meta approval, because both depend on reviewers outside your control. Build your site, write your terms and form your company first, then apply for both in parallel. For the full breakdown, see [how much a competition website costs](/guides/competition-website-cost/).',
            ], 'more' => 'cost-to-start-a-competition-business'],
        ],
        'faqs' => [
            ['Is it legal to run a competition website in the UK?', 'Yes, if each competition is a genuine prize competition or a free draw with a proper free entry route. If it’s really a lottery (pay to enter, prize by chance, no genuine free route or skill test) it’s illegal without a licence. Take legal advice on your own set-up.'],
            ['Can I run competitions in Northern Ireland?', 'The Gambling Act 2005 covers Great Britain. Northern Ireland has its own law, so take advice before you accept entries from there.'],
            ['Can influencers start a competition business?', 'Yes, and an existing following is a big head start. See [competition websites for influencers](/influencers/).'],
        ],
        'sources' => [
            ['Gambling Act 2005, section 14: Lottery', 'https://www.legislation.gov.uk/ukpga/2005/19/section/14', 'legislation.gov.uk'],
            ['Gambling Act 2005, Schedule 2: Lotteries: payment to enter', 'https://www.legislation.gov.uk/ukpga/2005/19/schedule/2', 'legislation.gov.uk'],
            ['Free draws and prize competitions', 'https://www.gamblingcommission.gov.uk/public-and-players/guide/page/free-draws-and-prize-competitions', 'Gambling Commission'],
            ['Lotteries and the Gambling Act 2005: when is a lottery not a lottery', 'https://www.gamblingcommission.gov.uk/guidance/lotteries-and-the-gambling-act-2005/lotteries-and-the-ga05-when-is-a-lottery-not-a-lottery', 'Gambling Commission'],
            ['Voluntary Code of Good Practice for Prize Draw Operators', 'https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators/voluntary-code-of-good-practice-for-prize-draw-operators', 'Department for Culture, Media and Sport'],
            ['Online gambling and gaming advertising policy', 'https://transparency.meta.com/policies/ad-standards/restricted-goods-services/gambling-games', 'Meta'],
            ['Prohibited and restricted businesses', 'https://stripe.com/legal/restricted-businesses', 'Stripe'],
            ['Free entry routes (sales promotions advice)', 'https://www.asa.org.uk/Advice-Training-on-the-rules/Advice-Online-Database/Sales-Promotions-Free-entry-routes.aspx', 'Advertising Standards Authority'],
            ['Companies House fees', 'https://www.gov.uk/government/publications/companies-house-fees/companies-house-fees', 'Companies House'],
            ['Data protection fee', 'https://ico.org.uk/for-organisations/data-protection-fee/', 'Information Commissioner’s Office'],
        ],
        'cta' => ['Starting a competition business?', 'Book a free 30-minute demo. We’ll show you the platform and talk through payments, Meta approval and launch.'],
        'related' => ['competition-website-cost', 'prize-draw-voluntary-code', 'wordpress-vs-competition-platform'],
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
