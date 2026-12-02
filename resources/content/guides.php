<?php

/*
| Guides at /guides/{slug}/: answer first (for search and AI answers), then the detail. UK English.
| Inline markup: [text](/url) for links and **bold**. {placeholders} are filled from the live catalogue.
| A section image: 'image' => ['name' => 'guides/x', 'alt' => '…', 'caption' => '…'] after `php artisan marketing:images`.
| Facts about other providers are as published on the date in 'updated'; re-check before editing them.
| Not legal advice: every guide that touches the law says so.
*/

return [
    'competition-website-cost' => [
        'keywords' => ['primary' => 'competition website cost uk', 'secondary' => ['how much does a competition website cost', 'raffle website cost', 'competition website monthly fees']],
        'title' => 'How Much Does a Competition Website Cost in the UK? (2026)',
        'h1' => 'How much does a competition website cost in the UK?',
        'description' => 'What a UK prize competition website costs in 2026: setup, monthly platform fees, per-order fees, payments, terms and prizes, with published prices compared.',
        'published' => '2026-12-01',
        'updated' => '2026-12-02',
        'answer' => 'A UK prize competition website costs anything from nothing up front to £6,000 or more to set up, plus a monthly platform fee of roughly £80 to £240 and a fee of about 6p to 24p per order (including VAT), depending on the provider. On RaffleLabs it’s free to set up yourself, {we_build} for us to build it, and {monthly} a month plus {per_order} per paid order. Budget separately for payments, terms and conditions, and your first prizes.',
        'sections' => [
            ['h' => 'The three costs to plan for', 'p' => [
                'Every competition business pays for three things: **setting up the website**, **running it each month**, and **starting the business itself** (payments, legal terms and prizes). Providers package the first two differently, so compare the total over a year rather than the headline price.',
                'This guide covers the website in detail, using the prices each provider publishes. For the whole business, from company registration to your first 90 days, see [how to start a competition business](/guides/start-a-competition-website/).',
            ]],
            ['h' => 'How much does it cost to set up a competition website?', 'p' => [
                'There are three ways to get a competition site, and the setup cost follows from which you choose:',
            ], 'list' => [
                '**Build it yourself on a platform.** Free on RaffleLabs and RaffleX DIY; CompEngine’s Zero Upfront plan also has no build fee but a higher per-order rate.',
                '**Done for you from a template.** {we_build} on RaffleLabs, £1,999 for RaffleXpert and £999 + VAT for CompEngine’s Template Build, as each publishes.',
                '**A bespoke design.** {bespoke_design} on RaffleLabs, from £2,995 with Nera Marketing and £6,000 + VAT for CompEngine’s Custom Design.',
            ], 'after' => [
                'Building it yourself costs your time rather than money: adding your branding, writing your pages, setting up competitions and connecting payments. A done-for-you build makes sense if you’d rather spend that time finding prizes and building an audience. A bespoke design is worth it once you’re selling regularly and want a site nobody else has.',
            ]],
            ['h' => 'What does a competition website cost each month?', 'p' => [
                'Platforms charge a monthly fee and a fee per order. The monthly fee covers hosting, updates and support; the order fee grows with your sales. At low volumes the monthly fee matters most; at high volumes the per-order fee does.',
                'The table below works out the published fees at different order volumes, including VAT at 20% where a provider quotes prices without it. It leaves out card processing, which your payment provider charges separately whichever platform you use.',
            ], 'table' => 'fees', 'after' => [
                'Nera Marketing publishes hosting from £99 a month but not a per-order fee, and Zap doesn’t publish its prices, so neither is in the table. See the [platform comparison](/compare/) for the features each includes.',
            ]],
            ['h' => 'Is a lower per-order fee worth a higher monthly fee?', 'p' => [
                'Only above a certain number of orders. To find it, divide the difference in monthly fees by the difference in per-order fees. That’s the number of orders a month at which the two cost the same; above it, the lower per-order fee wins.',
                'For example, using published prices with VAT added: CompEngine’s 5p rate is £240 a month plus 6p per order, and RaffleX DIY is £89 a month plus 20.4p per order. The monthly fees differ by £151 and the order fees by 14.4p, so they cost the same at about 1,050 orders a month. Below that, RaffleX DIY is cheaper; above it, CompEngine’s 5p rate is.',
                'Be honest about your volumes when you do this. Most new sites take months to reach a steady number of orders, and in those months the monthly fee is most of what you pay. A plan that only pays off at volumes you haven’t reached yet is a bet on growth.',
            ]],
            ['h' => 'What counts as an order?', 'p' => [
                'Per-order fees look small, but the definition of an order changes what you pay. Ask each provider:',
            ], 'list' => [
                '**Is the fee per order or per ticket?** A player buying 20 tickets in one basket is one order on RaffleLabs.',
                '**Do free postal entries count?** They don’t on RaffleLabs, because you take no money for them.',
                '**Do orders paid with site credit count?** Not on RaffleLabs when the order is paid entirely with credit. Credit is money you’ve already been paid, or a reward you’ve chosen to give.',
                '**Are refunded orders charged?** Check before you run a competition you might have to refund.',
            ]],
            ['h' => 'Card processing fees', 'p' => [
                'Whichever platform you use, your payment provider charges a fee on every card payment, and sometimes a monthly or setup fee too. Specialist providers that accept prize competitions, such as Cashflows and DNA Payments, quote for each business after reviewing it, so get a quote before you plan your prices. RaffleX lists a £500 one-off security check for payment processing on its platform.',
                'Because card fees are partly a percentage, they matter more on large baskets. On small orders, the fixed part of the fee (if there is one) matters more, which is one reason many sites encourage players to buy several tickets at once.',
            ], 'more' => 'payment-gateways-for-competition-websites'],
            ['h' => 'Starting the business', 'p' => [
                'These costs sit outside the website, and some providers list them as extras:',
            ], 'list' => [
                '**Payments.** Mainstream providers such as Stripe restrict gambling, lotteries, raffles and sweepstakes, so you need a specialist like Cashflows or DNA Payments. See our [payment gateway](/payment-gateway/) service.',
                '**Terms and conditions.** RaffleX estimates around £700 + VAT for solicitor-drafted terms. Your terms need to cover your free entry route, eligibility and how draws work.',
                '**Advertising approval.** To advertise on Facebook and Instagram you need Meta’s written permission. Nera Marketing lists a legal opinion from £1,195; we include the application in our builds. See [Meta RMG licensing](/licensing/).',
                '**Company and data protection.** £100 to register a company online with Companies House, and usually £52 a year for the ICO data protection fee.',
                '**Prizes.** The biggest cost. The government’s [Voluntary Code](/guides/prize-draw-voluntary-code/) says operators shouldn’t cut prizes or cancel draws because of low sales, so only advertise prizes you can afford to give away.',
            ], 'more' => 'cost-to-start-a-competition-business'],
            ['h' => 'Extras to ask about before you sign', 'p' => [
                'Headline prices rarely include everything. Before you commit to a provider, ask whether these cost extra:',
            ], 'list' => [
                '**Instant-win games** such as spin-the-wheel or scratch cards, and whether new games are included as they’re released.',
                '**Design changes** after launch, and what an hour of developer time costs.',
                '**Moving your existing site**, customers and order history from another platform.',
                '**Emails and texts** to customers, and whether there’s a monthly cap.',
                '**Your domain and business email**, which some providers include and some don’t.',
                '**Contract length and leaving.** Can you leave monthly, and can you take your customer list with you?',
            ], 'after' => [
                'On RaffleLabs, instant-win games, order and winner emails, and hosting are included in the monthly price. Our [pricing page](/pricing/) lists everything included.',
            ]],
            ['h' => 'An example first year', 'p' => [
                'Here’s how the costs add up for a new site that builds itself on a platform and grows steadily. It’s an illustration of the sums to do, not a forecast: your prizes, prices and sales will be different.',
            ], 'steps' => [
                ['Before launch:', 'company registration (£100), ICO fee (£52), solicitor-drafted terms, any payment provider setup fee, and your first prizes.'],
                ['Every month:', 'the platform’s monthly fee, its per-order fee on paid orders, card processing on every payment, and the prizes for that month’s competitions.'],
                ['As you grow:', 'a legal opinion and Meta approval to advertise, an advertising budget, and perhaps a bespoke design.'],
            ], 'after' => [
                'Use the fee table above to find the monthly platform cost at the number of orders you expect, then add your card fees and prizes. The [ticket price calculator](/tools/ticket-price-calculator/) works out the break-even point for each competition.',
            ]],
            ['h' => 'How to keep costs down', 'list' => [
                'Start on a platform rather than a bespoke build, and invest in design once you’re selling.',
                'Pick a provider with published prices, so you know what a year will cost.',
                'Check what counts as an order before comparing per-order fees.',
                'Start with modest prizes and grow them with your audience.',
                'Build an audience on your own social pages before paying for ads.',
                'Avoid long contracts until you know the platform suits you.',
            ]],
        ],
        'faqs' => [
            ['Can I build a competition website for free?', 'You can set one up for free on some platforms, including RaffleLabs, but every hosted platform charges once you’re selling. On RaffleLabs there’s no monthly charge until your site goes live.'],
            ['Is WordPress cheaper for a competition site?', 'It can look cheaper at first, but you pay for plugins, hosting sized for draw nights, updates and security yourself. See [WordPress vs a competition platform](/guides/wordpress-vs-competition-platform/).'],
            ['Do I pay VAT on platform fees?', 'If your provider is VAT-registered, yes. Some providers quote prices with VAT and some without, so compare like for like.'],
            ['Why do competition platforms charge per order?', 'A per-order fee ties what you pay to what you sell, so a quiet month costs less and the platform earns more only when you do. It also covers costs that grow with sales, such as server capacity on draw nights, emails and support. The catch is that at high volumes it can add up, so compare the total at the volumes you expect.'],
            ['How much does a custom competition website cost?', 'Published prices for bespoke designs run from {bespoke_design} on RaffleLabs to £6,000 + VAT with CompEngine, before monthly fees. A fully custom build by an agency with its own software usually costs more, and you pay for its upkeep too.'],
        ],
        'sources' => [
            ['RaffleX pricing', 'https://rafflex.io/', 'RaffleX'],
            ['CompEngine pricing', 'https://compengine.io/', 'CompEngine'],
            ['Nera Marketing', 'https://neramarketing.co.uk/', 'Nera Marketing'],
            ['Prohibited and restricted businesses', 'https://stripe.com/legal/restricted-businesses', 'Stripe'],
            ['Companies House fees', 'https://www.gov.uk/government/publications/companies-house-fees/companies-house-fees', 'Companies House'],
            ['Data protection fee', 'https://ico.org.uk/for-organisations/data-protection-fee/', 'Information Commissioner’s Office'],
            ['Voluntary Code of Good Practice for Prize Draw Operators', 'https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators/voluntary-code-of-good-practice-for-prize-draw-operators', 'Department for Culture, Media and Sport'],
        ],
        'cta' => ['See what your site would cost', 'Book a free 30-minute demo and we’ll work out your monthly costs at the volumes you expect.'],
        'related' => ['start-a-competition-website', 'wordpress-vs-competition-platform', 'prize-draw-voluntary-code'],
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
        'keywords' => ['primary' => 'prize draw voluntary code', 'secondary' => ['dcms voluntary code prize draws', 'prize competition code of practice', 'prize draw credit card limit']],
        'legal' => true,
        'title' => 'Prize Draw Voluntary Code: What UK Competition Sites Must Do',
        'h1' => 'The prize draw Voluntary Code, explained',
        'description' => 'The government’s Voluntary Code for Prize Draw Operators in plain English: free entry, 18+, credit card limits, spending controls, fair draws and how to sign up.',
        'published' => '2026-12-01',
        'updated' => '2026-12-02',
        'answer' => 'The Voluntary Code of Good Practice for Prize Draw Operators, published by the government on 20 November 2025, asks competition sites to offer a free entry route as easy as the paid one, sell only to over-18s, cap credit card spending at £250 per player per month, take no credit cards on instant wins, offer spending limits, run verifiably random draws and always award advertised prizes. Signatories had until 20 May 2026 to comply.',
        'sections' => [
            ['h' => 'What is the prize draw Voluntary Code?', 'p' => [
                'The [Voluntary Code](https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators/voluntary-code-of-good-practice-for-prize-draw-operators) is a set of good-practice commitments agreed between the Department for Culture, Media and Sport (DCMS) and prize draw operators. It was first published on 20 November 2025. Operators that signed up agreed to comply in full within six months, by 20 May 2026; those signing later must comply from the start.',
                'It came after research commissioned by DCMS in 2023 found the sector was worth about £1.3 billion a year, with 7.4 million adults taking part and more than 400 operators. Rather than bring prize draws into gambling regulation, the government chose a voluntary code it can review and change.',
                'It’s voluntary, but payment providers, Meta and players increasingly look for it. This guide is a plain-English summary, not legal advice. For where the code fits in launching a site, see [how to start a competition business](/guides/start-a-competition-website/).',
            ]],
            ['h' => 'Who does the code apply to?', 'p' => [
                'The code covers prize draws and competitions in Great Britain where the winner is decided by chance and there’s **both a paid and a free entry route**, so they don’t need a lottery licence. These are often called free draws.',
                'Competitions decided only by skill, with no free route, are outside its scope. In practice most UK competition sites offer free postal entry on every competition, so the code is aimed squarely at them.',
            ], 'more' => 'licence-for-prize-competitions'],
            ['h' => 'Player protections', 'p' => [
                'Part 1 of the code is about protecting players. Operators commit to:',
            ], 'list' => [
                '**18+ only.** Offer draws only to people aged 18 or over, with reasonable age verification, and don’t target advertising at under-18s.',
                '**Complaints.** A clear, robust complaints process and, where needed, a way to resolve disputes.',
                '**Credit cards.** No more than £250 per player per month by credit card, and no credit card payments at all for instant-win draws. This includes credit card payments made through money service businesses.',
                '**Spending limits.** A sensible monthly spending cap across all draws, or a limit the player sets. Players must be able to set a limit when they register or after their first entry, including a limit of zero.',
                '**Suspension and closure.** Suspension for at least six months on request, with no entries or marketing in that time, and permanent account closure. A shorter pause, such as a week, is encouraged.',
                '**Watching for harm.** Monitoring accounts from the start for signs of financial harm, distress or excessive play, and stepping in proportionately, which can mean stopping someone entering.',
                '**Signposting.** Pointing players to support such as Citizens Advice, Samaritans and the National Debtline.',
                '**Instant wins.** Free and paid routes equivalent, the free route explained clearly, and instant-win draws kept to a minority of an operator’s competitions at any time.',
                '**Marketing.** Following the advertising codes, and never suggesting a draw is a way out of problems, a fix for money worries or an alternative to work.',
            ]],
            ['h' => 'Transparency', 'p' => [
                'Part 2 is about telling players how things work:',
            ], 'list' => [
                '**Draw rules.** A clear summary of how each type of draw runs, stating that prizes are awarded by chance.',
                '**Fair selection.** Winners chosen by an independent person, or under their supervision, unless the draw uses a verifiably random, auditable computer process or a certified drawing machine. Every entry, free or paid, has an equal chance, and the method is published.',
                '**Odds.** Where possible, the likelihood of winning and how prizes are allocated, shown before entry. Maximum ticket numbers are one example.',
                '**Free entry.** Shown clearly before purchase, by ordinary post or another route no more expensive or less convenient than paying, with enough time for entries to arrive.',
                '**Prizes.** The advertised prize, or a reasonable cash alternative, awarded promptly. No reducing prizes, changing end dates or cancelling draws because of low sales.',
                '**Charity.** If a draw supports a charity, a clear explanation of how much goes to it and how often, following the Code of Fundraising Practice.',
            ], 'more' => 'free-entry-route-and-skill-questions'],
            ['h' => 'Accountability', 'p' => [
                'Part 3 asks operators to check their own compliance regularly and fix gaps quickly, make sure affiliates and draw-management partners follow the code (through contracts), share good practice with other operators, and publish their protection and transparency measures on their website.',
                'That last point is easy to miss: the code expects you to show players what you do, not just do it. A page setting out your free entry route, limits, draw method and complaints process covers it, and gives payment providers and Meta something to check when they review you.',
            ]],
            ['h' => 'The code at a glance', 'table' => [
                'caption' => 'Main commitments in the Voluntary Code',
                'head' => ['Area', 'What the code asks', 'Clause'],
                'rows' => [
                    ['Age', '18+ only, reasonable age checks', '1.1'],
                    ['Credit cards', '£250 per player per month; none on instant wins', '1.3'],
                    ['Spending limits', 'Operator or player monthly limit, including zero', '1.4'],
                    ['Suspension', 'At least six months on request, plus permanent closure', '1.5'],
                    ['Instant wins', 'A minority of competitions; free route equivalent', '1.10'],
                    ['Draws', 'Independent person, or verifiably random and auditable process', '2.2'],
                    ['Odds', 'Shown before entry where possible', '2.3'],
                    ['Free entry', 'Clear before purchase; no harder or dearer than paying', '2.4'],
                    ['Prizes', 'Awarded promptly; never cut for low sales', '2.5'],
                    ['Publishing', 'Your measures published on your website', '3.4'],
                ],
            ]],
            ['h' => 'What the code doesn’t say', 'p' => [
                'Some things people expect to find in the code aren’t there, and it’s worth knowing where the gaps are:',
            ], 'list' => [
                '**No fixed payout deadline.** Prizes must be awarded “promptly”, without a set number of days. Your terms should say how quickly you pay out, and you should stick to it.',
                '**No minimum draw length.** It asks for an appropriate period between opening and closing, and time for postal entries to arrive, without a fixed minimum.',
                '**No reporting schedule.** Operators monitor their own compliance and publish their measures, but the code doesn’t require regular reports to DCMS.',
                '**No new regulator.** The Gambling Commission doesn’t enforce the code. The law on lotteries still applies to everyone, and the Advertising Standards Authority still enforces the advertising codes.',
            ]],
            ['h' => 'How do you sign up?', 'p' => [
                'The code lists its signatories, and operators ask to join by emailing DCMS at prizedrawcode@dcms.gov.uk. Before you do, check you meet every commitment, because signing up says you do.',
                'If you have a concern about how a signatory is following the code, the code says to raise it with that operator first, then with DCMS if there’s no trade body to take it to.',
            ]],
            ['h' => 'A checklist for your site', 'steps' => [
                ['Free entry:', 'a postal route on every competition, shown on the competition page and in your terms before checkout.'],
                ['Age:', 'a date of birth at sign-up and a reasonable check, with 18+ on every advert.'],
                ['Payments:', 'credit cards blocked on instant wins and capped at £250 a month per player elsewhere.'],
                ['Limits:', 'monthly spending limits, a short pause, six-month suspension and closure that players can choose.'],
                ['Draws:', 'an auditable random process or an independent person, with the method published.'],
                ['Odds:', 'the maximum number of tickets shown on every competition.'],
                ['Prizes:', 'a policy for prompt payout and cash alternatives, and no changes for low sales.'],
                ['Support:', 'a responsible-play page linking to support services, and a complaints process.'],
            ]],
            ['h' => 'How RaffleLabs handles it', 'p' => [
                'Every RaffleLabs site is built around the code:',
            ], 'list' => [
                'A free postal entry route on every competition, with its own page.',
                'Card checks at checkout: no credit cards on instant-win competitions, and a £250 monthly credit card limit per player.',
                'Spending limits, cool-off periods and self-exclusion that players control in their account.',
                'Draws by [Verity](/verity/), from a public random beacon that anyone can check.',
                'Maximum ticket numbers shown on every competition.',
            ], 'after' => [
                'You still run the business: choosing prizes you can afford, answering complaints and watching for players who may be struggling. See all the [compliance features](/features/).',
            ]],
        ],
        'faqs' => [
            ['Is the Voluntary Code the law?', 'No. It’s a voluntary code agreed between the government and the industry. The law that applies is the Gambling Act 2005; the code sets out good practice on top.'],
            ['Do I have to sign the Voluntary Code?', 'No, but many payment providers and partners now expect operators to follow it, and it’s a clear signal to players.'],
            ['Can I take credit cards on a competition site?', 'Under the code, yes for main draws up to £250 per player per month, but not for instant-win draws. RaffleLabs checks the card type at checkout and applies both rules for you.'],
            ['What happens if a signatory breaks the code?', 'The code relies on good faith. Concerns go to the operator first, then to a trade body or DCMS. Breaking it isn’t a crime in itself, but a competition that stops meeting the free draw conditions in the Gambling Act 2005 can become an illegal lottery, whatever code you’ve signed.'],
            ['Does the code apply to skill-only competitions?', 'No. It covers draws decided by chance that have both a paid and a free entry route. Competitions decided only by skill, with no free route, are outside its scope, although many of its protections are still good practice.'],
            ['Does the code set a minimum draw length?', 'No. It asks for an appropriate period between a draw opening and closing, and enough time for free entries to arrive, but sets no fixed minimum.'],
        ],
        'sources' => [
            ['Voluntary Code of Good Practice for Prize Draw Operators', 'https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators/voluntary-code-of-good-practice-for-prize-draw-operators', 'Department for Culture, Media and Sport'],
            ['Free draws and prize competitions', 'https://www.gamblingcommission.gov.uk/public-and-players/guide/page/free-draws-and-prize-competitions', 'Gambling Commission'],
            ['Gambling Act 2005, Schedule 2: Lotteries: payment to enter', 'https://www.legislation.gov.uk/ukpga/2005/19/schedule/2', 'legislation.gov.uk'],
            ['Free entry routes (sales promotions advice)', 'https://www.asa.org.uk/Advice-Training-on-the-rules/Advice-Online-Database/Sales-Promotions-Free-entry-routes.aspx', 'Advertising Standards Authority'],
        ],
        'cta' => ['Want a site built around the code?', 'Book a free 30-minute demo and we’ll show you the free entry, limits and card checks in action.'],
        'related' => ['start-a-competition-website', 'competition-website-cost', 'wordpress-vs-competition-platform'],
    ],

    'wordpress-vs-competition-platform' => [
        'keywords' => ['primary' => 'wordpress competition website', 'secondary' => ['woocommerce competition plugin', 'woocommerce lottery plugin alternative', 'competition plugin vs platform']],
        'title' => 'WordPress vs a Competition Platform: Which Is Right for You?',
        'h1' => 'WordPress vs a competition platform',
        'description' => 'WooCommerce competition plugins vs a hosted competition platform: costs, draw-night performance, security, compliance and when it’s time to move.',
        'published' => '2026-12-01',
        'updated' => '2026-12-02',
        'answer' => 'WordPress with a WooCommerce competition plugin is cheap to start and endlessly customisable, but you look after hosting, updates, security and plugin conflicts yourself. A hosted competition platform costs a monthly fee but handles all of that, is built for draw-night traffic and comes with compliance features built in. Most operators move to a platform once they’re selling regularly.',
        'sections' => [
            ['h' => 'Why people start on WordPress', 'p' => [
                'It’s familiar, there are plenty of themes, and plugins add ticket sales, instant wins and draws to a WooCommerce shop. If you already know WordPress, you can be up and running quickly, and you can change almost anything if you have the skills or a developer.',
                'Competitions for WooCommerce, sold on the WooCommerce marketplace by WP Institut, is a well-known example. Its listing includes instant wins on chosen ticket numbers, optional questions before checkout, free entry instructions with postal entries added from the admin area, and automatic or external draws. A one-year licence is listed at $109.',
                'This guide compares that route with a hosted competition platform. For the wider steps of launching, see [how to start a competition business](/guides/start-a-competition-website/).',
            ]],
            ['h' => 'What does a WordPress competition site really cost?', 'p' => [
                'The plugin is the cheap part. To run a competition site on WordPress you also pay for:',
            ], 'list' => [
                '**Hosting sized for draw nights**, not the cheapest shared plan.',
                '**A theme**, and often a page builder, with their own licences.',
                '**Extra plugins** for security, backups, caching, email delivery and forms, some with yearly fees.',
                '**Developer time** for setup, updates, fixes and anything the plugins don’t do.',
                '**Payments**, which still need a specialist provider that accepts competitions, whatever your website runs on.',
            ], 'after' => [
                'None of these are unreasonable on their own, but they add up, and the time spent looking after them is time not spent on prizes and players. Our [cost guide](/guides/competition-website-cost/) compares platform fees at different order volumes.',
            ]],
            ['h' => 'Where WordPress gets hard', 'list' => [
                '**Upkeep.** WordPress, WooCommerce, your theme and every plugin need updating, and updates can clash. Someone has to test them, ideally on a copy of the site first.',
                '**Draw nights.** Many players buy in the final hours before a draw. Shared hosting can struggle under that load, and scaling it up is your job.',
                '**Timing.** WordPress’s built-in scheduler (WP-Cron) only runs when someone loads a page, so a competition due to close at 9pm may not close until the next visit. The Competitions for WooCommerce developer strongly recommends setting up real cron jobs, which you configure and monitor on your server.',
                '**Security.** A shop full of customer accounts is a target, so you need security updates, backups and monitoring.',
                '**Compliance.** Free entry routes, spending limits and credit card rules depend on what your plugin supports, or what you build.',
            ]],
            ['h' => 'What a competition platform does differently', 'list' => [
                'Hosting, updates, backups and security are handled for you.',
                'It’s built for competitions, so draw nights, instant wins and site credit are what it does best.',
                'Competitions close on time, because the platform runs its own scheduler rather than waiting for a visitor.',
                'Compliance features come as standard and keep up with changes like the [Voluntary Code](/guides/prize-draw-voluntary-code/).',
                'One monthly price and a fee per order, instead of hosting, licences and developer time.',
            ], 'after' => [
                'The trade-off is control. A platform decides how features work, and you can’t edit its code. Good platforms let you change your design, pages, emails and settings, and build new features on request.',
            ]],
            ['h' => 'Side by side', 'table' => [
                'caption' => 'WordPress with a competition plugin compared with a hosted competition platform',
                'head' => ['', 'WordPress + plugin', 'Competition platform'],
                'rows' => [
                    ['Start-up cost', 'Plugin and theme licences, plus setup time', 'Free to set up yourself, or a one-off build fee'],
                    ['Monthly cost', 'Hosting and plugin renewals', 'Monthly fee plus a fee per order'],
                    ['Updates and security', 'You or your developer', 'Handled for you'],
                    ['Draw-night traffic', 'Depends on your hosting', 'Built for it'],
                    ['Competitions closing on time', 'Needs a real cron job', 'Built in'],
                    ['Voluntary Code features', 'Depends on the plugin and add-ons', 'Usually built in'],
                    ['Customisation', 'Almost unlimited', 'Within what the platform offers'],
                ],
            ]],
            ['h' => 'Can a WordPress plugin meet the Voluntary Code?', 'p' => [
                'Some of it comes from the plugin, some from add-ons and some from how you run the site. Check each commitment against what you have:',
            ], 'list' => [
                '**Free entry.** Most competition plugins let you show free entry instructions and add postal entries by hand. Make sure postal entries go into the same draw, with the same chance, including instant wins.',
                '**Credit cards.** The code caps credit card spending at £250 a month per player and bans credit cards on instant wins. That needs your checkout to know the card type and the player’s monthly total, which usually means custom work with your payment provider.',
                '**Spending limits and suspension.** Player-set monthly limits, a six-month suspension and account closure need account features WooCommerce doesn’t have out of the box.',
                '**Fair draws.** The code wants an independent person or a verifiably random, auditable process. A plugin’s random draw may be random, but players can’t check it unless it publishes how each draw was made.',
                '**Publishing your measures.** That part is easy on any site: a page explaining what you do.',
            ], 'after' => [
                'Read the [Voluntary Code guide](/guides/prize-draw-voluntary-code/) for the full list, then ask your developer what each item would take.',
            ]],
            ['h' => 'Performance on draw night', 'p' => [
                'A competition site’s busiest moments are predictable: just before a popular draw closes, and straight after a live draw when people come to check results and buy into the next one. Those spikes are exactly when a slow checkout costs the most.',
                'On WordPress, every page view runs PHP and database queries unless it’s cached, and baskets and checkouts can’t be cached in the same way as other pages. To cope, you need hosting with headroom, page and object caching set up so they don’t break baskets, and someone to watch the site during big draws. A competition platform is built and sized for those spikes across all of its sites, so you don’t have to plan for them yourself.',
            ]],
            ['h' => 'Who should stay on WordPress?', 'p' => [
                'WordPress can be the right choice if you, or someone on your team, is comfortable running it. That means updating it carefully, sizing hosting for your busiest night, setting up cron and backups, and building the compliance features your plugin lacks. Some large operators run excellent WordPress sites with a developer on hand.',
                'It’s a poorer fit if you want to spend your time on prizes and marketing, if nobody owns the technical side, or if a slow draw night would cost you sales and trust.',
                'A useful test: list everything that went wrong with your site in the last three months, and how long each took to fix. If the answer is “nothing” or “an hour”, WordPress is working for you. If it’s a list, and some of it happened on draw nights, it’s costing you more than the hosting bill shows.',
            ]],
            ['h' => 'When should you move?', 'p' => [
                'Move when your site’s upkeep takes more of your time than your competitions do, when a draw night has slowed your site down, or when you want features your plugin doesn’t have.',
                'Plan the move between draws, so no competition is open while you switch. You’ll want your customers to sign in with the same email address, any site credit carried over, and your domain pointed at the new site with redirects from your old competition pages.',
            ], 'steps' => [
                ['Export your customers.', 'Names, email addresses and marketing consent from WooCommerce, so players can sign in to the new site with the same email.'],
                ['Carry over balances.', 'Any site credit or wallet balance each player holds, so nobody loses money they’ve already paid you.'],
                ['Finish or pause competitions.', 'Run your last draws on the old site, or time the switch for a quiet day with nothing open.'],
                ['Keep your winners.', 'Move your winners page and past results, because they’re what new players check first.'],
                ['Redirect old pages.', 'Point your old competition and page addresses at their new equivalents, so links in posts and search results still work.'],
                ['Switch the domain.', 'Point your domain at the new site and check payments, emails and postal entries before you announce it.'],
            ], 'after' => [
                'See [moving from WordPress](/migrate/wordpress/) for how we switch your site, customers and domain.',
            ]],
        ],
        'faqs' => [
            ['Can WordPress handle a big competition site?', 'Yes, with well-sized hosting, caching and careful upkeep, but that’s work you or a developer have to do and pay for.'],
            ['Can I move from WooCommerce without losing customers?', 'Yes. We import your WooCommerce customer list, so players sign in with the same email address.'],
            ['Will I lose my Google rankings if I move?', 'Not if you redirect your old addresses to the new ones. Search engines follow permanent (301) redirects and move your rankings across over time. Keep your domain, redirect every competition and page that had traffic, and check for broken links after the switch.'],
            ['Is a WooCommerce lottery plugin legal in the UK?', 'The plugin is just software. Whether your competitions are legal depends on how you run them: a genuine skill test or a proper free entry route. See [how to start a competition business](/guides/start-a-competition-website/).'],
        ],
        'sources' => [
            ['Competitions for WooCommerce', 'https://woocommerce.com/products/competitions-for-woocommerce/', 'WooCommerce marketplace'],
            ['Cron (Plugin Handbook)', 'https://developer.wordpress.org/plugins/cron/', 'WordPress.org'],
        ],
        'cta' => ['Thinking of leaving WordPress?', 'Book a free 30-minute demo and we’ll show you how we’d move your site, customers and domain.'],
        'related' => ['competition-website-cost', 'start-a-competition-website', 'prize-draw-voluntary-code'],
    ],

    'licence-for-prize-competitions' => [
        'keywords' => ['primary' => 'raffle vs lottery vs prize competition', 'secondary' => ['do i need a licence to run a raffle uk', 'prize competition licence uk', 'is a raffle a lottery uk']],
        'legal' => true,
        'title' => 'Raffle vs Lottery vs Prize Competition: Do You Need a Licence?',
        'h1' => 'Raffle, lottery or prize competition: do you need a licence?',
        'description' => 'The difference between a raffle, a lottery, a prize competition and a free draw under the Gambling Act 2005, and when a UK competition site needs a licence.',
        'published' => '2026-12-02',
        'updated' => '2026-12-02',
        'answer' => 'In Great Britain a raffle is a lottery: people pay to enter and the winner is picked by chance, so it needs a licence or an exemption, and it can’t be run for private profit. A prize competition, where genuine skill or knowledge decides who can win, and a free draw, with a free entry route as easy as paying, aren’t lotteries, so they don’t need a gambling licence as long as they meet those conditions.',
        'sections' => [
            ['h' => 'Why the words matter', 'p' => [
                'People say raffle, prize draw and competition as if they mean the same thing, and plenty of sites call themselves a “raffle business”. In law they’re different arrangements with different rules. Which one you’re running decides whether you need a licence, who regulates you and whether you can make a profit.',
                'This guide explains the four arrangements under the Gambling Act 2005, which covers England, Wales and Scotland. Northern Ireland has its own law. It’s one step in [how to start a competition business](/guides/start-a-competition-website/); for the rules on running a free entry route well, see the [Voluntary Code guide](/guides/prize-draw-voluntary-code/).',
            ]],
            ['h' => 'What is a lottery?', 'p' => [
                'Section 14 of the Act defines a **simple lottery** as an arrangement where people pay to take part, one or more prizes are given to some of them, and the prizes are allocated by a process that relies wholly on chance. A **complex lottery** is the same, except prizes are allocated by a series of processes and the first relies wholly on chance.',
                'It doesn’t matter what you call it. If an arrangement meets that description, it’s a lottery, whether you call it a raffle, a prize draw, a giveaway or a competition. Prizes can be money, goods or services, and they can come from the entry money itself.',
            ]],
            ['h' => 'Is a raffle a lottery?', 'p' => [
                'Yes. A raffle, where people buy numbered tickets and winners are drawn at random, is a lottery under the Act. That’s fine at a school fair or a club dinner, because those raffles fall under exemptions. It isn’t fine as a business.',
                'Lotteries can only be run lawfully as one of these:',
            ], 'list' => [
                '**Licensed lotteries:** large society lotteries and local authority lotteries, licensed by the Gambling Commission.',
                '**Small society lotteries:** run by non-commercial societies and registered with their local authority, within limits on how much they raise.',
                '**Incidental lotteries:** held at a non-commercial event, such as a raffle at a fundraising dinner.',
                '**Private lotteries:** for members of a society, people who work together, or people who live in the same premises.',
                '**Customer lotteries:** run by a business for its customers on its premises, with no profit and prizes worth under £50.',
            ], 'after' => [
                'None of these lets a business keep the profit. Society lotteries exist to raise money for good causes, and the Commission says you can’t set up a society just to run lotteries. Work, residents’ and customer lotteries can’t make a profit for any purpose. So a competition site run for profit can’t be a lottery at all.',
            ]],
            ['h' => 'What is a prize competition?', 'p' => [
                'A prize competition is one where the result depends on skill, knowledge or judgement rather than chance. The Act sets a high bar: under section 14(5), a skill requirement still counts as chance unless it can reasonably be expected to stop a **significant proportion** of people from entering, or a significant proportion of those who enter from winning.',
                'In other words, the question has to be hard enough that a meaningful share of people get it wrong or don’t enter. The Gambling Commission says multiple-choice questions and second chances to answer rarely meet that test.',
            ], 'list' => [
                '**Unlikely to work:** “What is the capital of France? Paris, Rome or Madrid?”, with unlimited attempts.',
                '**More likely to work:** a question that needs real knowledge, a calculation or a judgement, with one attempt and wrong answers excluded from the draw.',
            ], 'after' => [
                'Questions hard enough to pass the test also put people off buying, which is why most sites don’t rely on skill alone.',
            ], 'more' => 'free-entry-route-and-skill-questions'],
            ['h' => 'What is a free draw?', 'p' => [
                'A free draw is a draw where people can enter without paying. Schedule 2 of the Act says an arrangement isn’t treated as requiring payment if there’s a free route that meets three conditions:',
            ], 'list' => [
                'entry is by post at the ordinary first- or second-class rate, or by another method that’s no more expensive and no less convenient than the paid route;',
                'the free route is publicised so that people can make a real choice between paying and not paying;',
                'the system for allocating prizes doesn’t distinguish between paid and free entries.',
            ], 'after' => [
                'The Gambling Commission’s guidance adds that recorded or special delivery isn’t a free route, and that the free route must be promoted as prominently as the paid one. If your free route fails any of these, your draw may be an illegal lottery.',
                'Almost every UK competition site now runs as a free draw, with free postal entry on every competition, and many add a question as well.',
            ]],
            ['h' => 'Raffle, lottery, prize competition and free draw compared', 'table' => [
                'caption' => 'How the four arrangements compare under the Gambling Act 2005',
                'head' => ['', 'Pay to enter?', 'Winner decided by', 'Licence needed?', 'Can a business profit?'],
                'rows' => [
                    ['Lottery', 'Yes', 'Chance', 'Yes, unless exempt', 'No'],
                    ['Raffle', 'Yes', 'Chance', 'It’s a lottery: licence or exemption', 'No'],
                    ['Prize competition', 'Yes', 'Genuine skill, knowledge or judgement', 'No, if the skill test is real', 'Yes'],
                    ['Free draw', 'Optional, with an equal free route', 'Chance', 'No, if the free route meets the conditions', 'Yes'],
                ],
            ]],
            ['h' => 'Do you need a gambling licence for a competition website?', 'p' => [
                'Not if every competition on it is a genuine prize competition or a free draw that meets the conditions above. Section 339 of the Act says taking part in a prize competition isn’t gambling unless it amounts to gaming, a lottery or betting.',
                'You can’t get a licence that would let you run a lottery for profit, so the real question isn’t “which licence?” but “are my competitions designed so they aren’t lotteries?”. The Gambling Commission doesn’t approve individual competitions or advise on how to set them up, so that judgement is yours. Get a solicitor who knows gambling law to review your terms, free route and question before you launch.',
                'You also need permission from other places, even without a gambling licence: Meta’s written permission to advertise on Facebook and Instagram, and a payment provider willing to take competition payments.',
            ], 'more' => 'meta-rmg-approval'],
            ['h' => 'Who regulates competition sites?', 'p' => [
                'The Gambling Commission doesn’t regulate prize competitions or free draws, but it does watch the boundary with lotteries and can act against draws it thinks are illegal lotteries. Other bodies cover the rest:',
            ], 'list' => [
                '**The Advertising Standards Authority** handles complaints about adverts and promotions, including hidden free entry routes.',
                '**DCMS** oversees the Voluntary Code of Good Practice for Prize Draw Operators.',
                '**The Information Commissioner’s Office** covers how you use customers’ personal data.',
                '**Trading standards and consumer law** apply to your terms, prizes and refunds like any other business.',
            ]],
            ['h' => 'Common ways a competition becomes a lottery', 'list' => [
                '**The free route is buried** in the terms rather than shown next to the paid option.',
                '**Postal entries are treated differently**, such as left out of instant wins or capped more tightly.',
                '**The free route is harder**, such as needing special delivery or a printed form.',
                '**The question is too easy** to stop a significant proportion of people from winning.',
                '**Entrants can keep trying** until they get the answer right.',
            ], 'after' => [
                'The Gambling Commission’s guide to raffling a house or car notes that the most common complaints about these schemes are extended end dates, prizes that differ from the advert and closures for compliance reasons. All three are avoidable with good terms and a properly run free route.',
            ]],
            ['h' => 'How RaffleLabs helps', 'p' => [
                'Every RaffleLabs site has a free postal entry page, linked at checkout and in its terms, that explains how to enter for free with the same chance of winning. Spending limits, 18+ checks and the Voluntary Code’s credit card rules are built in, and draws are run by [Verity](/verity/), which publishes how each winner was picked. See the [compliance features](/features/).',
                'The platform gives you the tools; how you use them is still your decision, so take your own legal advice.',
            ]],
        ],
        'faqs' => [
            ['Can I run a raffle on Facebook?', 'A paid raffle on Facebook is a lottery, so it needs a licence or exemption, and businesses can’t profit from it. A free giveaway, or a competition with a proper free entry route or skill test, isn’t a lottery. Meta’s own rules also apply to paid competitions.'],
            ['Do I need a licence for a free giveaway?', 'No. If nobody pays to enter, it isn’t a lottery, because a lottery needs payment. Social platforms such as Facebook and Instagram have their own rules for promotions, so check those too before you post.'],
            ['Is a prize draw the same as a lottery?', 'It depends on how people enter. A paid draw decided by chance with no free route is a lottery. A draw with a free route that meets the Schedule 2 conditions is a free draw, which isn’t.'],
            ['Can under-18s enter a prize competition?', 'The law on lotteries makes it an offence to let children enter most lotteries, and the Voluntary Code asks prize draw operators to sell only to over-18s. Every responsible competition site is 18+.'],
        ],
        'sources' => [
            ['Gambling Act 2005, section 14: Lottery', 'https://www.legislation.gov.uk/ukpga/2005/19/section/14', 'legislation.gov.uk'],
            ['Gambling Act 2005, section 339: Prize competitions', 'https://www.legislation.gov.uk/ukpga/2005/19/section/339', 'legislation.gov.uk'],
            ['Gambling Act 2005, Schedule 2: Lotteries: payment to enter', 'https://www.legislation.gov.uk/ukpga/2005/19/schedule/2', 'legislation.gov.uk'],
            ['Gambling Act 2005 explanatory notes: exempt lotteries', 'https://www.legislation.gov.uk/ukpga/2005/19/notes/division/5/3/12', 'legislation.gov.uk'],
            ['Lotteries and the Gambling Act 2005: when is a lottery not a lottery', 'https://www.gamblingcommission.gov.uk/guidance/lotteries-and-the-gambling-act-2005/lotteries-and-the-ga05-when-is-a-lottery-not-a-lottery', 'Gambling Commission'],
            ['Types of lottery you can run without a licence', 'https://www.gamblingcommission.gov.uk/public-and-players/guide/page/types-of-lottery-you-can-run-without-a-licence', 'Gambling Commission'],
            ['Raffling a house or car', 'https://www.gamblingcommission.gov.uk/public-and-players/guide/page/raffling-a-house-or-car', 'Gambling Commission'],
            ['Free draws and prize competitions', 'https://www.gamblingcommission.gov.uk/public-and-players/guide/page/free-draws-and-prize-competitions', 'Gambling Commission'],
            ['Guidance to licensing authorities, part 34: the status of lotteries under the Act', 'https://www.gamblingcommission.gov.uk/guidance/guidance-to-licensing-authorities/part-34-the-status-of-lotteries-under-the-act', 'Gambling Commission'],
        ],
        'cta' => ['Want your competitions set up properly from day one?', 'Book a free 30-minute demo and we’ll show you free entry, questions and verifiable draws on RaffleLabs.'],
        'related' => ['start-a-competition-website', 'prize-draw-voluntary-code', 'competition-website-cost'],
    ],

    'cost-to-start-a-competition-business' => [
        'keywords' => ['primary' => 'cost to start a competition business', 'secondary' => ['do competition sites make money', 'is a raffle business profitable', 'competition business start up costs uk']],
        'title' => 'What It Costs to Start a Competition Business (and Does It Pay?)',
        'h1' => 'How much does it cost to start a competition business, and do they make money?',
        'description' => 'The real start-up and running costs of a UK prize competition business, how money flows from ticket to profit, and what decides whether a competition site makes money.',
        'published' => '2026-12-02',
        'updated' => '2026-12-02',
        'answer' => 'Starting a UK competition business can cost around £1,000 in fixed costs before prizes if you build your own site on a platform: £100 to form a company, £52 for the ICO fee and roughly £700 + VAT for solicitor-drafted terms. Your prizes are the biggest cost. Competition sites can make money, but only when tickets reliably sell out at a price above the prize cost plus card, platform and marketing costs, and there are no official figures on how many do.',
        'sections' => [
            ['h' => 'The short version', 'p' => [
                'A competition business has low fixed costs and high variable ones. The website and paperwork are cheap compared with the prizes, which you give away whether or not your tickets sell. That makes it easy to start and easy to lose money in, unless you plan every competition around what your audience will actually buy.',
                'This guide adds up both sides. For the step-by-step launch, see [how to start a competition business](/guides/start-a-competition-website/); for platform prices in detail, see [what a competition website costs](/guides/competition-website-cost/).',
            ]],
            ['h' => 'What does it cost to start?', 'p' => [
                'These are the one-off and first-year costs every UK competition business meets, at published and statutory prices:',
            ], 'table' => [
                'caption' => 'One-off and first-year costs',
                'head' => ['Cost', 'Amount', 'Source'],
                'rows' => [
                    ['Register a limited company', '£100 online', 'Companies House, from 1 February 2026'],
                    ['Confirmation statement', '£50 a year', 'Companies House'],
                    ['Data protection fee', '£52 a year (£47 by Direct Debit)', 'ICO, tier 1'],
                    ['Terms and conditions', 'Around £700 + VAT', 'RaffleX’s published estimate'],
                    ['Legal opinion for Meta advertising', 'From £1,195', 'Nera Marketing’s published price'],
                    ['Website on RaffleLabs', 'Free to set up yourself, or {we_build} for us to build it', 'RaffleLabs pricing'],
                    ['Payment provider setup', 'Varies; ask for a quote', 'Your provider'],
                ],
            ], 'after' => [
                'Add those up and the paperwork and a self-built site come to roughly £1,000 before prizes, or more if you want Meta approval straight away or a done-for-you build. Accountancy, insurance, branding and photography are extra, and worth budgeting for.',
            ]],
            ['h' => 'What does it cost to run each month?', 'list' => [
                '**Platform fees:** on RaffleLabs, {monthly} a month plus {per_order} per paid order. Other platforms charge roughly £80 to £240 a month plus 6p to 24p per order, including VAT.',
                '**Card processing:** charged by your payment provider on every payment.',
                '**Prizes:** bought, delivered or paid as cash alternatives.',
                '**Marketing:** ads once Meta approves you, plus giveaways, influencers and content.',
                '**Your time:** running live draws, answering messages, buying and posting prizes.',
            ], 'more' => 'payment-gateways-for-competition-websites'],
            ['h' => 'How much should you budget for prizes?', 'p' => [
                'Prizes are where most of your money goes and where the risk sits. The government’s [Voluntary Code](/guides/prize-draw-voluntary-code/) says operators shouldn’t reduce a prize, move the end date or cancel a draw because sales are low. So every competition you list is a promise to spend the prize cost, even if few tickets sell.',
                'A sensible rule is to have the cash for every prize you’ve advertised before you advertise it, rather than relying on ticket sales to fund it. Start with smaller prizes that sell out quickly, and grow prize values only as your audience grows.',
            ]],
            ['h' => 'Do competition sites make money?', 'p' => [
                'Some do and some don’t. There are no official figures on how profitable competition sites are, so be wary of anyone quoting typical margins. What is published is how big the market is and how people play.',
                'Research commissioned by DCMS in 2023 put the prize draw market at about £1.3 billion a year, with 7.4 million adults taking part and more than 400 operators. A Gambling Commission report published in January 2026 found that:',
            ], 'list' => [
                '8% of people surveyed had spent money on an online draw or competition in the previous four weeks, with men and women equally likely to take part;',
                'people aged 45 to 54 took part most (11%) and 18 to 24-year-olds least of anyone under 65 (5%);',
                'in open banking data, players made about 9 payments a year to a provider, spending an average of £75.38 a year with it;',
                'players visited competition sites about 3.4 times a month on average.',
            ], 'after' => [
                'So the market is large, but each player spends modest amounts with each operator, and there are hundreds of operators. Profit comes from building a loyal audience that comes back, not from one big competition.',
            ]],
            ['h' => 'How the money flows', 'p' => [
                'Every competition works the same way. Your income is tickets sold times ticket price. From that you pay the prize, card processing on each payment, your platform’s per-order fee and whatever you spent marketing that competition. What’s left contributes to your monthly costs: platform fee, accountancy, your time.',
                'An example, using round numbers and leaving out fees and marketing:',
            ], 'table' => [
                'caption' => 'One competition: a £2,000 prize with 4,000 tickets at 99p',
                'head' => ['Tickets sold', 'Ticket income', 'Prize cost', 'Left before fees and marketing'],
                'rows' => [
                    ['4,000 (sold out)', '£3,960', '£2,000', '£1,960'],
                    ['3,000 (75%)', '£2,970', '£2,000', '£970'],
                    ['2,000 (50%)', '£1,980', '£2,000', '−£20'],
                    ['1,000 (25%)', '£990', '£2,000', '−£1,010'],
                ],
            ], 'after' => [
                'The pattern matters more than the numbers: a competition that sells out is comfortably profitable, one that sells half its tickets loses money once fees and marketing are added, and the prize cost doesn’t shrink. That’s why the most important skill in this business is choosing prizes and ticket numbers that will sell out.',
                'To try your own numbers, use the [ticket price and break-even calculator](/tools/ticket-price-calculator/).',
            ]],
            ['h' => 'Costs people forget', 'list' => [
                '**Delivering prizes.** Couriers, insurance in transit, and sometimes driving a car to the winner.',
                '**Cash alternatives.** If a winner takes cash instead, you pay it promptly, even if you’ve already bought the prize.',
                '**Live draw kit.** A decent phone, lighting and a reliable connection for draws people can watch.',
                '**Refunds and chargebacks.** Some payments come back, and providers may charge a fee for each dispute.',
                '**Accountancy.** Ticket income, prize costs and VAT need tracking properly from the first sale.',
                '**Your own time.** Live draws happen in the evenings and weekends, when your audience is free.',
            ]],
            ['h' => 'Cash flow: the part that catches people out', 'p' => [
                'Ticket money comes in over the life of a competition, but you often have to buy the prize before the draw, and your payment provider may hold back part of your takings as a reserve, especially while you’re new. Card payments also take a few days to reach your bank.',
                'So you can be profitable on paper and still short of cash. Keep a buffer at least as big as your most expensive live prize, avoid running several big competitions at once until you know your sales, and ask your payment provider early how and when it pays out and whether it holds a reserve.',
            ]],
            ['h' => 'Why some competition sites lose money', 'list' => [
                '**Prizes too big for the audience.** A £20,000 car with 40,000 tickets needs a large, loyal audience to sell out.',
                '**Paying for every sale with ads.** If each ticket costs more to sell than it earns after the prize, more ads mean bigger losses.',
                '**Too many competitions at once.** Splitting a small audience across many draws leaves them all half-sold.',
                '**Slow trust.** New sites with no winners page and no live draws struggle to convince people the prizes are real.',
                '**Payments on hold.** A payment provider that pauses payouts while it reviews you can leave you short of cash to buy prizes.',
            ]],
            ['h' => 'How to improve your chances of making money', 'steps' => [
                ['Start small.', 'Run competitions that will sell out in days, not weeks, and build a winners page.'],
                ['Grow an audience you own.', 'Email lists, WhatsApp or Facebook groups, and followers who come back without you paying for ads.'],
                ['Use site credit.', 'Give credit as smaller prizes and referral rewards, so value goes back into your own competitions.'],
                ['Add instant wins carefully.', 'They lift sales, but the Voluntary Code asks you to keep instant-win draws a minority of your competitions.'],
                ['Track every competition.', 'Know your sell-through rate, cost per sale and what’s left after the prize, and repeat what works.'],
                ['Advertise once it already sells.', 'Paid ads amplify a competition people already want; they rarely rescue one they don’t.'],
            ], 'more' => 'marketing-a-competition-site'],
            ['h' => 'Three ways to start, and what each costs', 'table' => [
                'caption' => 'Start-up budgets compared',
                'head' => ['', 'Lean', 'Done for you', 'Bespoke'],
                'rows' => [
                    ['Website', 'Free to set up yourself', '{we_build}', '{bespoke_design}'],
                    ['Company, ICO and terms', 'About £1,000', 'About £1,000', 'About £1,000'],
                    ['Meta approval', 'Later, once selling', 'Included in our builds', 'Included in our builds'],
                    ['Monthly platform fee', '{monthly} + {per_order} per order', '{monthly} + {per_order} per order', '{monthly} + {per_order} per order'],
                    ['First prizes', 'Small, quick sell-outs', 'Your choice', 'Your choice'],
                ],
            ], 'after' => [
                'Lean suits a first-time operator testing the market. Done for you suits someone with an audience ready to sell to, such as an influencer. Bespoke suits an operator who’s already selling and wants a site nobody else has. See [pricing](/pricing/) for everything included.',
            ]],
        ],
        'faqs' => [
            ['Can I start a competition business with no money?', 'Not realistically. The website can be free to set up, but you need a company, terms and, above all, the cash for your first prizes before you sell a ticket.'],
            ['How long until a competition site makes a profit?', 'There’s no typical figure. It depends on how quickly you build an audience that buys regularly. Sites that start with an existing following get there faster.'],
            ['What ticket price should I charge?', 'Work back from the prize. Decide how many tickets your audience can realistically buy before the draw, then set a price where selling them all covers the prize, fees and marketing with something left over. Low prices with more tickets sell more easily but need a bigger audience.'],
            ['Is it better to give cash prizes or physical prizes?', 'Many sites offer both. Physical prizes such as cars and tech photograph well and sell tickets; cash alternatives keep winners happy. The Voluntary Code says winners should get the advertised prize or a reasonable cash alternative.'],
        ],
        'sources' => [
            ['Understanding the consumer landscape in free draws and prize competitions', 'https://www.gamblingcommission.gov.uk/report/understanding-the-consumer-landscape-in-free-draws-and-prize-competitions', 'Gambling Commission'],
            ['Voluntary Code of Good Practice for Prize Draw Operators', 'https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators/voluntary-code-of-good-practice-for-prize-draw-operators', 'Department for Culture, Media and Sport'],
            ['Companies House fees', 'https://www.gov.uk/government/publications/companies-house-fees/companies-house-fees', 'Companies House'],
            ['Data protection fee', 'https://ico.org.uk/for-organisations/data-protection-fee/', 'Information Commissioner’s Office'],
            ['RaffleX pricing', 'https://rafflex.io/', 'RaffleX'],
            ['Nera Marketing', 'https://neramarketing.co.uk/', 'Nera Marketing'],
        ],
        'cta' => ['Want to start lean?', 'Set up your site free on RaffleLabs, or book a demo and we’ll talk through your first competitions.'],
        'related' => ['start-a-competition-website', 'competition-website-cost', 'licence-for-prize-competitions'],
    ],

    'payment-gateways-for-competition-websites' => [
        'keywords' => ['primary' => 'payment gateway for competition website', 'secondary' => ['payment provider for raffle website uk', 'stripe prize competition', 'cashflows competition payments']],
        'legal' => true,
        'title' => 'Payment Gateways for Competition Websites: UK Guide (2026)',
        'h1' => 'Payment gateways for competition websites',
        'description' => 'Which payment providers accept UK prize competition sites, why Stripe and PayPal need approval, what specialists check, and how card rules in the Voluntary Code work.',
        'published' => '2026-12-02',
        'updated' => '2026-12-02',
        'answer' => 'Most UK competition websites take card payments through a specialist provider such as Cashflows or DNA Payments, because mainstream providers treat entry-fee-and-prize businesses as restricted: Stripe and PayPal both require prior approval for them. Apply once your company, terms and site are ready, expect checks on your free entry route and age controls, and make sure your checkout can apply the Voluntary Code’s credit card rules.',
        'sections' => [
            ['h' => 'Why payments are the hardest part', 'p' => [
                'Payment providers carry the risk of what their merchants sell. A business that takes money for a chance to win a prize looks, on paper, like gambling, so most providers either restrict it or want to review it first. That’s why many new operators find their payment account is the slowest thing to set up.',
                'This guide explains what the main providers say, what specialists look for and how to get approved. It’s one step in [how to start a competition business](/guides/start-a-competition-website/).',
            ]],
            ['h' => 'Can you use Stripe for a competition website?', 'p' => [
                'Not without asking first. Stripe’s list of restricted businesses includes gambling and games of chance, naming sweepstakes and contests with a money or material prize. Its help pages say businesses on that list may be supported only with explicit prior approval.',
                'In practice, opening a standard Stripe account and starting to sell tickets risks the account being closed and payouts held once Stripe notices. If you want to use Stripe, contact them before you take a payment, and have your terms and free entry route ready to show.',
            ]],
            ['h' => 'Can you use PayPal?', 'p' => [
                'Only with PayPal’s approval. PayPal’s UK Acceptable Use Policy (updated 15 July 2026) lists “gambling, gaming, prize draws and contests”, covering any activity with an entry fee and a prize, among the activities that need pre-approval. Many competition sites don’t offer PayPal at all for this reason.',
            ]],
            ['h' => 'Specialist payment providers', 'p' => [
                'A few UK providers actively work with competition sites. Two that RaffleLabs supports:',
            ], 'list' => [
                '**Cashflows.** A UK payment provider with a hosted checkout and a direct API, and a merchant portal for reporting and reconciliation. Cashflows has published how it supports the Voluntary Code for prize draw operators.',
                '**DNA Payments.** Has a dedicated offering for competition sites and says it works with over 150 of them, with onboarding built around the sector. It also says it helps operators meet the Voluntary Code.',
            ], 'after' => [
                'Some competition agencies run their own payment products, such as Zap’s Zap Pay, which is tied to their platform. Whichever provider you choose, get a written quote: rates for this sector are usually set per business after review, not published.',
            ]],
            ['h' => 'What providers check before approving you', 'p' => [
                'Expect a closer look than an ordinary shop gets. Have these ready before you apply:',
            ], 'steps' => [
                ['Your company.', 'A registered limited company, directors’ identity documents and a business bank account.'],
                ['Your website.', 'A working site, even with test competitions, so the reviewer can see what customers will see.'],
                ['Your terms.', 'Clear terms and conditions covering eligibility, how draws work, prizes, refunds and complaints.'],
                ['Your free entry route.', 'How people enter free, where it’s shown and how postal entries are treated. Reviewers want to see you’re not running a lottery.'],
                ['Your age controls.', 'How you stop under-18s entering.'],
                ['Your draw method.', 'How winners are picked and how players can check it.'],
                ['Your forecasts.', 'Expected monthly volume and typical order size, which affect your pricing and any reserve.'],
            ], 'more' => 'licence-for-prize-competitions'],
            ['h' => 'Credit cards and the Voluntary Code', 'p' => [
                'The government’s [Voluntary Code](/guides/prize-draw-voluntary-code/) sets two card rules: no more than £250 per player per month on credit cards, and no credit cards at all for instant-win draws. It applies to credit card payments made through money service businesses too.',
                'To follow it, your checkout has to know whether a card is credit or debit **before** it takes the money, and keep a running total of each player’s credit card spend. That usually needs your platform and payment provider to work together: the provider reports the card type, and the platform decides whether to complete or cancel the payment.',
                'On RaffleLabs, both Cashflows and DNA Payments payments are checked this way. A credit card on an instant-win competition, or over the monthly limit, is refused before it’s charged.',
            ]],
            ['h' => 'Fees, reserves and payouts', 'p' => [
                'When you compare quotes, look beyond the headline rate:',
            ], 'list' => [
                '**Transaction fees.** Usually a percentage plus, sometimes, a fixed amount per payment.',
                '**Monthly and setup fees.** Some providers charge for the account or the gateway separately.',
                '**Reserves.** A provider may hold back part of your takings for a period while you’re new, which affects your cash for prizes.',
                '**Payout timing.** How many days until money reaches your bank, and whether weekends count.',
                '**Chargebacks.** The fee for each dispute, and the level at which the provider starts to worry.',
                '**Refunds.** Whether refunding a cancelled order costs you the original fee.',
            ], 'after' => [
                'See [what it costs to start a competition business](/guides/cost-to-start-a-competition-business/) for how these fit your budget.',
            ]],
            ['h' => 'Wallets and other ways to pay', 'p' => [
                'Apple Pay and Google Pay run through your card provider, so if your provider supports them, they usually follow the same card rules. Bank transfer and open banking payments avoid card fees but aren’t yet common on competition sites. Site credit, money a player already has in their account from wins, refunds or rewards, isn’t a new payment at all, which is one reason operators like it.',
            ]],
            ['h' => 'Hosted checkout or embedded payments?', 'p' => [
                'Providers usually offer two ways to take a card. With a **hosted checkout**, the player is sent to a payment page run by the provider, then back to your site. With **embedded** or **API** payments, the card form sits inside your own checkout. Both are secure when done properly; the difference is how the checkout feels and how much your platform has to handle.',
                'For competition sites, the important part isn’t the look but the order of events. The platform must hear back from the provider that the payment really succeeded, on the server rather than from the player’s browser, before it adds a single entry to a draw. Otherwise a player who closes the window at the wrong moment could end up with tickets they didn’t pay for, or pay for tickets they didn’t get.',
                'On RaffleLabs, orders are only completed after the payment is confirmed directly with the provider, and the entries are added in the same step, so a draw never contains an unpaid ticket.',
            ]],
            ['h' => 'If a provider closes your account', 'p' => [
                'It happens, usually because a business started selling before the provider approved it, or because chargebacks or complaints climbed. The provider may stop new payments and hold your balance for a period to cover refunds and disputes, which can leave you unable to pay for prizes you’ve already advertised.',
                'Two habits protect you. First, get written approval for competitions specifically, not just a general online account. Second, keep a second provider in mind: on a platform that supports more than one, you can apply to both and switch if one lets you down. Keep your terms, free entry route and complaints handling tidy, because that’s what reviewers look at first when something goes wrong.',
            ]],
            ['h' => 'Questions to ask a provider', 'list' => [
                'Do you accept UK prize competitions and free draws, and how many do you work with?',
                'What do you need from me to apply, and how long does review usually take?',
                'What are your transaction, monthly and setup fees, in writing?',
                'Will you hold a reserve, how much, and for how long?',
                'How quickly do payouts reach my bank?',
                'Can your checkout tell me whether a card is credit or debit before I take the payment?',
                'Do you support Apple Pay and Google Pay?',
                'What happens if my chargeback rate rises?',
            ]],
            ['h' => 'How to get approved faster', 'list' => [
                'Apply with your site live on a test address, not as an idea.',
                'Make your free entry route obvious: on every competition, at checkout and in your terms.',
                'Show your 18+ checks, spending limits and draw method on a single responsible-play page.',
                'Be realistic about volumes. Overstating them can trigger bigger reserves.',
                'Answer follow-up questions quickly and in writing.',
            ], 'after' => [
                'Our [payment gateway service](/payment-gateway/) prepares the application with you and connects the account to your RaffleLabs site.',
            ]],
        ],
        'faqs' => [
            ['How long does payment approval take?', 'It varies by provider and how ready you are. DNA Payments says onboarding can take as little as 24 hours for competition sites; others take longer while they review your terms and site. Apply as soon as your site and terms are ready.'],
            ['Can I switch payment provider later?', 'Yes. On RaffleLabs you can switch to the other supported provider in your site’s payment settings once that provider has approved you, without rebuilding your site.'],
            ['Is it worth having two payment providers?', 'Often, yes, once you’re selling regularly. A second approved provider means a review, outage or closed account at one doesn’t stop your sales, and it gives you a real comparison on fees.'],
            ['Do I need a payment provider for free postal entries?', 'No. Postal entries are free, so no payment is taken. They’re added to the draw by you or your platform.'],
        ],
        'sources' => [
            ['Prohibited and restricted businesses', 'https://stripe.com/legal/restricted-businesses', 'Stripe'],
            ['Prohibited and restricted businesses list: FAQs', 'https://support.stripe.com/questions/prohibited-and-restricted-business-list-faqs', 'Stripe'],
            ['Acceptable Use Policy', 'https://www.paypal.com/uk/legalhub/acceptableuse-full', 'PayPal'],
            ['Voluntary Code of Good Practice for Prize Draw Operators: how Cashflows supports it', 'https://knowledge.cashflows.com/knowledge-hub/voluntary-code-of-good-practice-for-prize-draw-operators', 'Cashflows'],
            ['Payments for competition sites', 'https://www.dnapayments.com/sectors/gaming', 'DNA Payments'],
            ['Zap Pay', 'https://www.zap.co.uk/product/zap-pay/', 'Zap'],
            ['Voluntary Code of Good Practice for Prize Draw Operators', 'https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators/voluntary-code-of-good-practice-for-prize-draw-operators', 'Department for Culture, Media and Sport'],
        ],
        'cta' => ['Need a payment account for your competitions?', 'Book a free 30-minute demo and we’ll talk you through Cashflows and DNA Payments on RaffleLabs.'],
        'related' => ['start-a-competition-website', 'cost-to-start-a-competition-business', 'prize-draw-voluntary-code'],
    ],

    'meta-rmg-approval' => [
        'keywords' => ['primary' => 'meta rmg approval competition', 'secondary' => ['facebook ads for raffle website', 'meta gambling authorisation uk', 'advertise prize draw on facebook']],
        'legal' => true,
        'title' => 'Meta RMG Approval for Competition Sites, Step by Step',
        'h1' => 'How to get Meta’s approval to advertise your competitions',
        'description' => 'How UK competition sites get Meta’s authorisation to run Facebook and Instagram ads: what the policy covers, what to prepare, how to apply and why requests fail.',
        'published' => '2026-12-02',
        'updated' => '2026-12-02',
        'answer' => 'Meta treats paid prize competitions as online gambling and gaming, because money is involved in both the entry and the prize, so you need Meta’s authorisation before running Facebook or Instagram ads for them. You request it through Meta Business Suite and show that your competitions are lawful in the UK, usually with a legal opinion. Ads must never target under-18s.',
        'sections' => [
            ['h' => 'Why Meta treats competitions as gambling', 'p' => [
                'Meta’s advertising standards define online gambling and gaming as any product or service where anything of monetary value is part of both the method of entry and the prize. A paid competition ticket for a cash or car prize fits that definition, even when UK law says your competition isn’t gambling because it has a free entry route.',
                'So Meta’s view and UK law ask different questions. UK law asks whether your competition is a lottery; Meta asks whether money goes in and value comes out. You need both answers to be right: lawful competitions, and Meta’s permission to advertise them. For the legal side, see [do you need a licence?](/guides/licence-for-prize-competitions/); for the whole launch, see [how to start a competition business](/guides/start-a-competition-website/).',
            ]],
            ['h' => 'What the policy says', 'list' => [
                '**Authorisation first.** Ads promoting online gambling and gaming are only allowed once your ad account has been authorised.',
                '**Evidence of lawfulness.** You must show that your activity is licensed by a regulator or otherwise established as lawful where you want to advertise. Prize competitions and free draws aren’t licensed, so you show they’re lawful instead.',
                '**18+ targeting.** Ads must not be targeted at people under 18.',
                '**Local law.** You remain responsible for following the law and advertising rules where you advertise.',
            ], 'after' => [
                'The policy has exceptions, such as a prize promotion that comes with buying a product at its normal retail price, but only where online gambling isn’t the advertiser’s main business model. A competition site’s main business is selling entries, so that exception doesn’t help.',
            ]],
            ['h' => 'What you need before you apply', 'steps' => [
                ['A Meta Business Suite account.', 'With your Facebook Page, Instagram account and ad account in it, owned by your business rather than a personal profile.'],
                ['A live website.', 'Meta reviews the site your ads will send people to, so it should show real competitions, your free entry route, 18+ messaging and your company details.'],
                ['Your terms and policies.', 'Competition terms, privacy policy and cookie policy that match how the site actually works.'],
                ['Evidence your competitions are lawful.', 'Usually a written legal opinion from a UK solicitor confirming your competitions are prize competitions or free draws, and so don’t need a gambling licence as long as they keep meeting the conditions in the Gambling Act 2005. Meta’s form asks advertisers of skill games for a written opinion from qualified outside counsel.'],
                ['Your company details.', 'Registered company name and number, address and the people who run it.'],
            ], 'after' => [
                'Nera Marketing lists a legal opinion from £1,195, and our own service, including the letter, is £1,000. Prices vary, so compare what each includes.',
            ]],
            ['h' => 'How to apply, step by step', 'steps' => [
                ['Open Meta Business Suite.', 'Go to the authorisations and verifications area. Meta’s policy page says requests for online gambling and gaming start there.'],
                ['Choose online gambling and gaming.', 'Select the authorisation for gambling and gaming ads.'],
                ['Describe your business and ad account.', 'Give your business details and the ad account IDs you want authorised.'],
                ['Add your website and target country.', 'Enter the site your ads will link to and choose the United Kingdom.'],
                ['Explain the type of activity.', 'Say plainly that you run prize competitions and free draws with a free postal entry route, and that you don’t hold a gambling licence because your competitions meet the legal conditions that keep them outside lottery rules.'],
                ['Upload your legal opinion.', 'Attach the solicitor’s letter and, if asked, your terms.'],
                ['Submit and wait.', 'Meta reviews the request and may come back with questions. RaffleX tells its customers reviews can take a few weeks; the applications we handle take around 10 days on average.'],
            ], 'after' => [
                'Meta changes its forms from time to time, so the exact wording may differ. The steps stay the same: who you are, where you advertise, what you run, and why it’s lawful.',
            ]],
            ['h' => 'Why applications get rejected', 'list' => [
                '**No evidence of lawfulness.** Simply stating that no licence is required, without a solicitor’s letter, rarely works.',
                '**A website that doesn’t match.** Missing free entry details, no 18+ wording or a site still under construction.',
                '**The wrong business account.** Pages or ad accounts owned by a personal profile, or by a different business from the one applying.',
                '**Unclear activity.** Calling your competitions “raffles” or “lotteries” in the application or on the site invites the question of why you don’t have a lottery licence.',
                '**Past policy problems.** An ad account or Page with previous restrictions is harder to authorise.',
            ]],
            ['h' => 'Once you’re approved', 'list' => [
                'Target 18+ only, and only the UK.',
                'Make every ad match its landing page: the same prize, price and closing date.',
                'Mention the free entry route where the ad describes how to enter, and link to it.',
                'Never suggest that entering is a way out of money worries or an alternative to work. The Voluntary Code and the UK advertising codes both rule this out.',
                'Keep your Page, ad account and website details unchanged where you can; big changes can trigger a new review.',
            ], 'more' => 'marketing-a-competition-site'],
            ['h' => 'What a good legal opinion covers', 'p' => [
                'The legal opinion is the document Meta’s reviewers rely on most, so it should be specific to your business rather than a general note about competitions. A useful one:',
            ], 'list' => [
                'names your company and the website your ads will promote;',
                'describes how people enter, including the free postal route and how it’s publicised;',
                'explains why the free route meets the conditions in Schedule 2 of the Gambling Act 2005, or why any question is a genuine test of skill;',
                'confirms that free and paid entries are treated the same when prizes are given out;',
                'covers instant wins as well as main draws, if you run them;',
                'confirms entry is limited to over-18s in the UK;',
                'is signed by a solicitor or firm that Meta can identify.',
            ], 'after' => [
                'If your set-up changes later, for example adding a new type of game or a subscription, check whether the opinion still covers it before you advertise the new product.',
            ]],
            ['h' => 'Advertising rules after approval', 'p' => [
                'Meta’s authorisation doesn’t replace the UK advertising codes. Ads for competitions are promotions, and the Advertising Standards Authority enforces the rules on them. In practice that means stating significant conditions clearly, including how to enter free, not exaggerating the chance of winning, and making sure prizes are as described.',
                'Keep a simple record of each ad and the competition it promoted. If a complaint comes in, through the ASA or directly from Meta, you can show exactly what the ad said and what the competition offered.',
            ]],
            ['h' => 'Can you post about competitions without approval?', 'p' => [
                'The authorisation covers ads. Many operators build their audience with posts, live draws and giveaways on their own Page before and while they apply, then add paid ads once approved. Meta’s other rules still apply to everything you post, so keep posts honest and 18+, and don’t try to disguise a competition ad as something else to avoid review. Doing that is the quickest way to lose a Page, and with it the audience you’ve spent months building.',
            ]],
            ['h' => 'How RaffleLabs helps', 'p' => [
                'Our [Meta RMG licensing](/licensing/) service does this for any prize competition website, not just ones we build. For a fixed £1,000 it covers a review of your website and terms with suggested edits, a legal letter of opinion written for your application, and preparing, submitting and following the application through. Meta makes the final decision, so approval can’t be guaranteed.',
            ]],
        ],
        'faqs' => [
            ['What does RMG stand for?', 'Real-money gaming. People in the industry still call Meta’s authorisation an “RMG licence”, although it’s an advertising permission from Meta, not a gambling licence.'],
            ['Do I need a gambling licence to get Meta approval?', 'No. Meta accepts evidence that your activity is otherwise lawful, which for prize competitions and free draws is usually a solicitor’s opinion.'],
            ['Can an agency or influencer advertise my competitions?', 'Check with Meta first. Meta’s guidance for gambling advertisers, published with the Gambling Commission, says agencies and affiliates can only promote a gambling brand under an agreement with that brand, and that influencers must age-gate their content. Influencer posts should also be clearly marked as ads.'],
            ['Does approval expire?', 'Treat it as conditional rather than permanent. Meta’s rules and reviews change, so keep your site, terms and ads in line with what you told Meta when you applied, and answer any follow-up questions from Meta quickly.'],
            ['What happens if I advertise without approval?', 'Meta rejects the ads, and repeated attempts can get your ad account or Page restricted, which makes approval harder later.'],
            ['Does Meta approval cover TikTok or Google?', 'No. Each platform has its own rules for gambling-related ads, so check each one before you advertise there.'],
        ],
        'sources' => [
            ['Online gambling and games (advertising standards)', 'https://transparency.meta.com/en-gb/policies/ad-standards/restricted-goods-services/gambling-games/', 'Meta'],
            ['Social media advertising and gambling: how to prove draws and competitions are legal', 'https://chambers.com/articles/social-media-advertising-and-gambling-how-to-prove-draws-and-competitions-are-legal', 'Chambers and Partners'],
            ['Advertising on Facebook', 'https://docs.rafflex.io/helpful-info/advertising-on-facebook', 'RaffleX'],
            ['Facebook operator guide', 'https://www.gamblingcommission.gov.uk/licensees-and-businesses/guide/facebook-operator-guide', 'Gambling Commission'],
            ['Voluntary Code of Good Practice for Prize Draw Operators', 'https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators/voluntary-code-of-good-practice-for-prize-draw-operators', 'Department for Culture, Media and Sport'],
            ['Nera Marketing', 'https://neramarketing.co.uk/', 'Nera Marketing'],
        ],
        'cta' => ['Want help getting approved by Meta?', 'Book a free 30-minute call and we’ll talk you through our Meta RMG licensing service.'],
        'related' => ['start-a-competition-website', 'licence-for-prize-competitions', 'prize-draw-voluntary-code'],
    ],

    'free-entry-route-and-skill-questions' => [
        'keywords' => ['primary' => 'free entry route prize draw', 'secondary' => ['postal entry competition rules uk', 'skill question prize competition', 'free postal entry raffle']],
        'legal' => true,
        'title' => 'Free Entry Routes and Skill Questions: The UK Rules Explained',
        'h1' => 'Free entry routes and skill questions: the rules',
        'description' => 'How a UK competition’s free postal entry route must work, how prominent it has to be, and when a skill question is hard enough, from the Gambling Act, Commission and ASA.',
        'published' => '2026-12-02',
        'updated' => '2026-12-02',
        'answer' => 'A free entry route keeps a paid prize draw out of lottery rules only if it costs no more than ordinary first- or second-class post, is no less convenient than paying, is publicised as clearly as the paid route and is treated exactly the same when prizes are given out. A skill question only works on its own if it would stop a significant proportion of people entering or winning; widely known or easily searched answers don’t.',
        'sections' => [
            ['h' => 'Why these two rules matter', 'p' => [
                'A competition where people pay and the winner is picked by chance is a lottery, and a business can’t run one for profit. There are two ways out: give people a genuine free way to enter, which makes it a **free draw**, or make winning depend on genuine skill, which makes it a **prize competition**. Almost every UK competition site relies on the first, and many add a question as well.',
                'This guide explains both rules in detail, from the Gambling Act 2005, the Gambling Commission’s guidance and the advertising regulator’s rulings. For the bigger picture, see [do you need a licence?](/guides/licence-for-prize-competitions/) and [how to start a competition business](/guides/start-a-competition-website/).',
            ]],
            ['h' => 'What counts as a free entry route?', 'p' => [
                'Schedule 2 of the Act says an arrangement isn’t treated as requiring payment if people can enter by post or another method that costs no more than the ordinary rate, the choice of route is publicised so people can make a real choice, and prizes are allocated without distinguishing between the routes.',
                'The Gambling Commission’s guidance adds detail:',
            ], 'list' => [
                '**Post** means ordinary first- or second-class post. Recorded or special delivery isn’t free.',
                '**Phone, text and email** routes must cost no more than the normal rate. Premium-rate numbers don’t count.',
                '**Online routes** must be genuinely accessible. People without internet at home need time to get access, and the Commission suggests adding a postal route if in doubt.',
                '**“Free” isn’t enough on its own.** The free route must be neither more expensive nor less convenient than paying.',
                '**A cheaper paid route isn’t a free route.** Offering entry for 1p instead of 99p doesn’t solve anything.',
            ]],
            ['h' => 'How prominent does the free route have to be?', 'p' => [
                'As prominent as the paid route. The Commission says both routes should be publicised equally, on the same page, with neither more prominent. The advertising codes say the same thing from another angle: free entry details are a significant condition that must be explained clearly and prominently in the advertising itself (CAP Code rule 8.17.2).',
                'The Advertising Standards Authority has upheld complaints against competition operators where:',
            ], 'list' => [
                'the free postal route was separated from the paid links and easy to miss next to a large “buy tickets” button;',
                'the only mention was a small line saying to look up the terms for the free entry method, with no link;',
                'the postal option had a small “more info” link while paid options were larger and more detailed.',
            ], 'after' => [
                'In short: put “Enter for free” right next to “Buy tickets” on every competition, with the instructions one click away and the full details in your terms.',
            ]],
            ['h' => 'How postal entries must be treated', 'list' => [
                '**Same draw, same chance.** Each valid postal entry goes into the same draw as paid tickets and has the same chance of winning.',
                '**Same limits.** If paid entrants can buy up to 50 tickets, a postal entrant shouldn’t be held to a much lower limit.',
                '**Instant wins too.** The Voluntary Code says free and paid routes must be equivalent for instant-win draws as well.',
                '**Enough time.** Entries must have time to arrive. State a deadline for postal entries that allows for normal delivery times.',
                '**No extra hoops.** Don’t require a printed form, a special envelope or information a paid entrant doesn’t give.',
            ], 'more' => 'prize-draw-voluntary-code'],
            ['h' => 'What a postal entry should include', 'p' => [
                'Keep it simple and ask only for what you need to run the draw and contact a winner. A typical postal entry asks for:',
            ], 'steps' => [
                ['The competition', 'they want to enter.'],
                ['Their full name, address, phone number and email,', 'so you can contact them and add them to the right account.'],
                ['Their date of birth,', 'so you can confirm they’re 18 or over.'],
                ['The answer to the question,', 'if the competition has one.'],
                ['One entry per envelope,', 'sent by first- or second-class post to your published address.'],
            ], 'after' => [
                'Write the same instructions on every competition’s free entry page and in your terms, and say what happens to entries that arrive late or are incomplete.',
            ]],
            ['h' => 'Handling postal entries day to day', 'p' => [
                'Once you’re live, postal entries become a routine part of the week. A simple process keeps them fair and gives you a record if anyone asks:',
            ], 'steps' => [
                ['Open post daily', 'and date-stamp each envelope when it arrives, so you can show which entries arrived before the deadline.'],
                ['Check each entry', 'against your published instructions: one entry per envelope, required details present, entrant 18 or over.'],
                ['Add valid entries', 'to the competition before it closes, with the same ticket allocation a paid entrant would get.'],
                ['Record what you rejected and why,', 'such as arriving late or missing details, and keep that record with the competition.'],
                ['Keep the envelopes', 'for a sensible period after the draw, in case a winner or entrant queries the result.'],
            ], 'after' => [
                'If you get a sudden wave of postal entries, that’s the free route working exactly as the law intends, not a problem to discourage. Make sure whoever handles the post knows the deadline for each competition.',
            ]],
            ['h' => 'When is a question hard enough to count as skill?', 'p' => [
                'Section 14(5) of the Act sets the test: the skill, knowledge or judgement required must be reasonably expected to stop a significant proportion of people from entering, or a significant proportion of those who enter from winning. The Commission’s guidance gives examples either side of the line.',
            ], 'table' => [
                'caption' => 'Questions and the skill test, from the Gambling Commission’s guidance',
                'head' => ['Likely to work', 'Likely to fail'],
                'rows' => [
                    ['A crossword where every clue must be solved', 'A single question whose answer is widely known'],
                    ['Word and number puzzles like those in puzzle magazines', 'An answer that can easily be found on the internet'],
                    ['Logic or maths puzzles that many people get wrong', 'An answer shown in the advert or close to the question'],
                    ['Several questions, with plausible wrong options', 'Multiple choice with one obvious answer and joke alternatives'],
                ],
            ], 'after' => [
                'The Commission also says the bar rises with the prize: a high-value prize needs a harder test to deter entrants. Schemes where people pay only after answering correctly can’t work as prize competitions, because the paid draw that follows is a lottery. And if you rely on skill, keep evidence, such as how many entrants got the answer wrong; website traffic alone isn’t evidence.',
            ]],
            ['h' => 'Should you use a question as well as a free route?', 'p' => [
                'Many sites do, for two reasons: it shows you’re taking the rules seriously, and it’s an extra safeguard if anyone questions your free route. But a question that most people get right doesn’t make a draw a prize competition, so it can’t replace a proper free route.',
                'If you add one, decide what happens to wrong answers and say so in your terms. If wrong answers are excluded from the draw, make sure the same applies to postal entries.',
            ]],
            ['h' => 'A checklist for your free entry route', 'list' => [
                '“Enter for free” shown next to the buy button on every competition.',
                'A free entry page with clear postal instructions and your address.',
                'The same details in your terms and conditions.',
                'A postal deadline that leaves time for delivery.',
                'The same entry limits for postal and paid entrants.',
                'Postal entries included in instant wins as well as main draws.',
                'A record of every postal entry received and added.',
                'Ads that mention the free route where they describe how to enter.',
            ]],
            ['h' => 'How RaffleLabs handles it', 'p' => [
                'Every RaffleLabs site has a free postal entry page with your address, linked at checkout and in the terms, which explains that free and paid entries have exactly the same chance. Spending limits, 18+ checks and the Voluntary Code’s card rules are built in, and draws are run by [Verity](/verity/). See the [compliance features](/features/).',
            ]],
        ],
        'faqs' => [
            ['Can I make the free route email only?', 'The Commission’s guidance allows email and online routes at the normal rate, but they must be genuinely accessible and no less convenient. Because people without internet access need a way in too, most sites offer post as the main free route.'],
            ['Can I limit postal entries to one per person?', 'Only if paid entrants have a similar limit. A much tighter limit on free entries treats the routes differently.'],
            ['Do postal entries apply to instant wins?', 'Yes. The Voluntary Code says the free and paid routes must be equivalent for instant-win draws, so a postal entry should get the same chance of an instant prize as a paid ticket.'],
            ['Do I have to pay to post a prize to the winner?', 'Usually yes, but the Commission’s guidance says winners paying normal costs such as delivery, or road tax on a car, doesn’t make entry paid. Say so in your terms.'],
        ],
        'sources' => [
            ['Gambling Act 2005, Schedule 2: Lotteries: payment to enter', 'https://www.legislation.gov.uk/ukpga/2005/19/schedule/2', 'legislation.gov.uk'],
            ['Gambling Act 2005, section 14: Lottery', 'https://www.legislation.gov.uk/ukpga/2005/19/section/14', 'legislation.gov.uk'],
            ['Prize competitions and free draws: the requirements of the Gambling Act 2005', 'https://assets.ctfassets.net/j16ev64qyf6l/3pj85vOPWgkchLNLVUs9PV/92c9622bea378560e4ecb375e3f94364/Prize-competitions-and-free-draws-the-requirements-of-the-gambling-act-2005.pdf', 'Gambling Commission'],
            ['Lotteries and the Gambling Act 2005: when is a lottery not a lottery', 'https://www.gamblingcommission.gov.uk/guidance/lotteries-and-the-gambling-act-2005/lotteries-and-the-ga05-when-is-a-lottery-not-a-lottery', 'Gambling Commission'],
            ['Sales promotions: free entry routes', 'https://www.asa.org.uk/Advice-Training-on-the-rules/Advice-Online-Database/Sales-Promotions-Free-entry-routes.aspx', 'Advertising Standards Authority'],
            ['Voluntary Code of Good Practice for Prize Draw Operators', 'https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators/voluntary-code-of-good-practice-for-prize-draw-operators', 'Department for Culture, Media and Sport'],
        ],
        'cta' => ['Want free entry built in from day one?', 'Book a free 30-minute demo and we’ll show you how postal entry works on RaffleLabs.'],
        'related' => ['licence-for-prize-competitions', 'prize-draw-voluntary-code', 'start-a-competition-website'],
    ],

    'marketing-a-competition-site' => [
        'keywords' => ['primary' => 'how to market a competition website', 'secondary' => ['promote raffle business', 'grow a prize competition site', 'competition site marketing plan']],
        'title' => 'Marketing a New Competition Site: Your First 90 Days',
        'h1' => 'Marketing a new competition site: the first 90 days',
        'description' => 'A 90-day plan for marketing a new UK prize competition site: building trust, an audience you own, live draws, referrals, influencers and paid ads, within the rules.',
        'published' => '2026-12-02',
        'updated' => '2026-12-02',
        'answer' => 'In its first 90 days, a new competition site should focus on trust and a returning audience rather than big prizes: run small competitions that sell out, draw every one live, publish real winners, build an email and community list with consent, reward referrals, and only add paid ads once Meta has approved you and you have competitions that already sell. Every promotion must stay 18+ and show the free entry route.',
        'sections' => [
            ['h' => 'What makes competition marketing different', 'p' => [
                'People are being asked to pay for a chance to win something from a business they’ve never heard of. Before anything else, they want proof that the prizes are real and the draws are fair. That makes trust the first thing to market, and the hardest thing to buy with ads.',
                'It also matters who comes back. A Gambling Commission report published in January 2026 found that players visit competition sites about 3.4 times a month on average and make about nine payments a year to a provider. A site lives on regulars, so the first 90 days are about finding them.',
                'This plan picks up where [how to start a competition business](/guides/start-a-competition-website/) ends: your site is live, payments work and your first competitions are ready.',
            ]],
            ['h' => 'Before you launch', 'list' => [
                '**A winners page**, ready to fill from the first draw.',
                '**Your social accounts**, owned by your business, with consistent names and your 18+ message in the bio.',
                '**A place for regulars**, such as an email list, a WhatsApp community or a Facebook group, with clear consent to hear from you.',
                '**A responsible-play page** explaining limits, breaks and support, which also reassures new players.',
                '**A content plan** for the first fortnight: prize reveals, countdowns, live draws and winner stories.',
            ]],
            ['h' => 'Days 1–30: prove you’re real', 'p' => [
                'The aim of the first month is a winners page full of genuine winners and a handful of people who’ve played twice.',
            ], 'steps' => [
                ['Run small, fast competitions.', 'Prizes your audience wants, at prices they’ll pay, with ticket numbers that can sell out within days.'],
                ['Draw every competition live.', 'Show the draw happening on Facebook, TikTok or YouTube, and explain how the winner is picked.'],
                ['Publish each winner.', 'Real names and photos or videos, with the winner’s permission, posted the same day.'],
                ['Answer everything quickly.', 'Comments and messages are where trust is won or lost; a fast, friendly reply is marketing.'],
                ['Pay out fast.', 'A winner who gets their prize quickly and says so publicly is worth more than any ad.'],
            ]],
            ['h' => 'Days 31–60: build an audience you own', 'p' => [
                'Social platforms can restrict an account overnight. A list you own, of people who’ve agreed to hear from you, is the safest asset a competition business has.',
            ], 'steps' => [
                ['Ask for consent properly.', 'Marketing by email or text needs the person’s consent, or one of the narrow soft opt-in exceptions. Make the tick box clear and unticked, and keep a record.'],
                ['Give people a reason to join.', 'Early access to new competitions, a members-only giveaway that’s free to enter, or reminders before draws close.'],
                ['Start a referral reward.', 'Give site credit when a friend joins and plays, so rewards go back into your own competitions.'],
                ['Run free giveaways.', 'A free-to-enter giveaway on your own Page grows your following without breaking ad rules, as long as it’s genuinely free.'],
                ['Show your process.', 'Behind-the-scenes posts of buying prizes, packing them and delivering them build familiarity.'],
            ]],
            ['h' => 'Days 61–90: grow carefully', 'p' => [
                'By now you should know which prizes and price points sell. The third month is about scaling what works, one step at a time.',
            ], 'steps' => [
                ['Raise prize values gradually.', 'Move up one step, check it still sells out, then move again.'],
                ['Add instant wins to your best sellers.', 'They lift sales, but the Voluntary Code asks operators to keep instant-win draws a minority of their competitions.'],
                ['Test paid ads, once approved.', 'Start with small budgets on competitions that already sell organically, and stop anything that costs more per sale than it earns.'],
                ['Work with one or two influencers.', 'Pick people whose audience is over 18 and matches your prizes, and make sure every paid post is clearly labelled as an ad.'],
                ['Plan a bigger draw.', 'A headline competition for the end of the quarter gives your regulars something to talk about.'],
            ], 'more' => 'meta-rmg-approval'],
            ['h' => 'A sample week', 'p' => [
                'Rhythm matters more than volume. Regulars learn when to expect new competitions and draws, and plan around them. A simple weekly pattern for a new site might look like this:',
            ], 'table' => [
                'caption' => 'An example weekly rhythm for a new competition site',
                'head' => ['Day', 'What happens'],
                'rows' => [
                    ['Monday', 'New competitions go live, with a prize reveal post'],
                    ['Tuesday', 'Behind-the-scenes post: buying or packing a prize'],
                    ['Wednesday', 'Midweek live draw for a smaller competition'],
                    ['Thursday', 'Reminder to your list for anything closing at the weekend'],
                    ['Friday', 'Winner story from the week, with permission'],
                    ['Sunday', 'Main live draw, then a preview of next week’s prizes'],
                ],
            ], 'after' => [
                'Adjust it to your audience: if your live draws get the most viewers on a Thursday evening, move the main draw there. The point is consistency, so people know when to come back.',
            ]],
            ['h' => 'Working with influencers', 'p' => [
                'Influencers can bring a ready-made audience, but the wrong partnership can bring the wrong one. Before you agree anything, ask to see their audience figures by age and country, and only work with people whose followers are mostly UK adults.',
                'Agree in writing what they’ll post, that each paid post will be clearly labelled as an ad from the start, that they’ll show the free entry route when they describe how to enter, and that they won’t promise anything you can’t deliver. Pay on results where you can, for example with a discount code that shows which sales came from them. If an influencer has a large following of their own, it may make more sense for them to run their own competition site; see [competition websites for influencers](/influencers/).',
            ]],
            ['h' => 'Which channels work for competition sites?', 'table' => [
                'caption' => 'Marketing channels for a new competition site',
                'head' => ['Channel', 'Good for', 'Watch out for'],
                'rows' => [
                    ['Your own Facebook and Instagram', 'Live draws, winners, community', 'Ads need Meta’s authorisation'],
                    ['TikTok and YouTube', 'Prize reveals, live draws', 'Each platform’s own rules on gambling-like content'],
                    ['Email and text', 'Regulars, draw reminders', 'Consent under PECR'],
                    ['WhatsApp or Facebook groups', 'Your most loyal players', 'Keep marketing messages consensual and 18+'],
                    ['Influencers', 'Reaching a ready-made audience', 'Clear “ad” labelling, 18+ audiences'],
                    ['Referrals and site credit', 'Bringing friends of players', 'Rewards counted in your costs'],
                    ['Search (Google)', 'Long-term, free traffic', 'Takes months to build'],
                ],
            ]],
            ['h' => 'The rules your marketing must follow', 'list' => [
                '**18+ only.** Don’t target or appeal to under-18s, in ads, influencer posts or giveaways.',
                '**Show the free route.** Free entry details are a significant condition, so your promotions must make them clear, not bury them in the terms.',
                '**No false hope.** The Voluntary Code says marketing must not suggest that entering is a way out of problems, a solution to money worries or an alternative to work.',
                '**Accurate prizes and odds.** Show the prize as it is and the maximum number of tickets, and don’t exaggerate the chance of winning.',
                '**Label ads.** Paid influencer posts must be obviously ads from the start, according to the advertising regulator’s guidance.',
                '**Consent for messages.** Email and text marketing need consent or a valid soft opt-in, and an easy way to unsubscribe.',
            ], 'more' => 'free-entry-route-and-skill-questions'],
            ['h' => 'What to measure', 'p' => [
                'Keep a simple sheet for every competition and review it weekly:',
            ], 'list' => [
                '**Sell-through:** the share of tickets sold by the draw.',
                '**Time to sell out:** how quickly a competition fills tells you whether the prize suits your audience.',
                '**Returning players:** the share of orders from people who’ve bought before.',
                '**Cost per order:** what you spent on ads or influencers divided by the orders they brought.',
                '**What’s left after the prize:** ticket income minus prize, fees and marketing.',
            ], 'after' => [
                'For the money side, see [what it costs to start a competition business](/guides/cost-to-start-a-competition-business/).',
            ]],
            ['h' => 'Common mistakes in the first 90 days', 'list' => [
                'Launching with a prize too big for the audience, then extending the end date.',
                'Running too many competitions at once, so none of them sell out.',
                'Spending on ads before there are winners to show.',
                'Buying followers or contact lists, which damages trust and breaks marketing rules.',
                'Going quiet between draws instead of building up to the next one.',
            ]],
            ['h' => 'How RaffleLabs helps', 'p' => [
                'RaffleLabs sites include instant wins, site credit, referral rewards, VIP levels and discount codes, live and auto draws by [Verity](/verity/), and a winners page. If you already have a following, see [competition websites for influencers](/influencers/).',
            ]],
        ],
        'faqs' => [
            ['How much should I spend on ads at first?', 'As little as possible until competitions sell without them. Ads amplify demand that already exists; they rarely create trust on their own.'],
            ['Can I run a giveaway to grow my page?', 'Yes, if it’s genuinely free to enter. A giveaway that needs a purchase is a paid competition and follows all the same rules.'],
            ['Should I use SEO for a competition site?', 'Yes, as a long-term channel. Pages for each prize category, clear competition pages and a winners page can bring free visitors from search, but it takes months, so don’t rely on it in your first 90 days.'],
            ['Do I need a big following to start?', 'No, but it helps. Without one, start smaller and spend longer on the first 30 days.'],
        ],
        'sources' => [
            ['Understanding the consumer landscape in free draws and prize competitions', 'https://www.gamblingcommission.gov.uk/report/understanding-the-consumer-landscape-in-free-draws-and-prize-competitions', 'Gambling Commission'],
            ['Voluntary Code of Good Practice for Prize Draw Operators', 'https://www.gov.uk/government/publications/voluntary-code-of-good-practice-for-prize-draw-operators/voluntary-code-of-good-practice-for-prize-draw-operators', 'Department for Culture, Media and Sport'],
            ['Sales promotions: free entry routes', 'https://www.asa.org.uk/Advice-Training-on-the-rules/Advice-Online-Database/Sales-Promotions-Free-entry-routes.aspx', 'Advertising Standards Authority'],
            ['Influencers’ guide to making clear that ads are ads', 'https://www.asa.org.uk/resource/influencers-guide.html', 'Advertising Standards Authority'],
            ['How do we comply with the PECR electronic mail marketing rules?', 'https://ico.org.uk/for-organisations/direct-marketing-and-privacy-and-electronic-communications/guidance-on-direct-marketing-using-electronic-mail/how-do-we-comply-with-the-pecr-electronic-mail-marketing-rules/', 'Information Commissioner’s Office'],
            ['Online gambling and games (advertising standards)', 'https://transparency.meta.com/en-gb/policies/ad-standards/restricted-goods-services/gambling-games/', 'Meta'],
        ],
        'cta' => ['Ready to launch?', 'Book a free 30-minute demo and we’ll show you the features that help a new site grow.'],
        'related' => ['start-a-competition-website', 'meta-rmg-approval', 'cost-to-start-a-competition-business'],
    ],

];
