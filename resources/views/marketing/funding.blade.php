{{-- Wording kept from the live rafflelabs.co.uk/funding/ (Dec 2026), which ranks for it. --}}
@php($faqs = [
    ['How much can I borrow?', 'Funding ranges from £5,000 up to £2m, typically up to twice your monthly card sales. The amount you’re offered depends on your trading volume and history.'],
    ['How do repayments work?', 'Repayments are taken as a fixed, agreed percentage of your card sales. When your sales are strong you repay a little more, and when they’re quieter you repay less - so it stays in step with your cash flow.'],
    ['What does it cost?', 'You pay a single transparent fixed fee, agreed up front. There’s no compounding interest and no hidden charges, so you know the total cost of your funding from day one.'],
    ['Do I need to put up security or assets?', 'No. There’s no need to secure the funding against property or other assets, and home ownership isn’t required. A personal guarantee is required to proceed.'],
    ['Am I eligible?', 'Most businesses with at least 3 months of trading and £5,000+ in monthly card sales can apply. We work with limited companies, sole traders and partnerships, and home ownership isn’t needed.'],
    ['How quickly can I get funded?', 'With a complete application you can have an offer back within around 24 hours. Once your terms are agreed and your sales are set up to route repayments, funds are released shortly after.'],
    ['Can I get more funding later?', 'Yes. Once you’ve repaid part of your funding you can top up, often the same day, so further capital is available as your business grows.'],
    ['Do I need a RaffleLabs website to apply?', 'No. Our funding is available to any prize competition business - you don’t need to be a RaffleLabs client to apply.'],
])
<x-mk.layout title="Funding for Prize Competition Businesses | RaffleLabs"
    description="Prize competition funding from £5k to £2m, repaid as a share of card sales. One fixed fee, no security, offers within 24 hours."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Funding', '/funding/']]">
    <x-mk.page-hero eyebrow="Funding" title="Funding to grow your prize competition business"
        lead="Flexible funding that moves with your sales - use it to launch bigger draws, boost your prize budget, or smooth out cash flow. Repayments rise and fall with your takings, so quieter periods cost you less.">
        <ul class="hero-points mu">
            <li class="check">Funding from £5k up to £2m</li>
            <li class="check">Repayments rise and fall with your card sales</li>
            <li class="check">One transparent fixed fee - no hidden costs</li>
            <li class="check">Offers in as little as 24 hours</li>
        </ul>
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="#apply" class="btn btn-lime btn-lg">Discover your options</a></div>
    </x-mk.page-hero>
    <section class="s" id="apply"><div class="w narrow"><div class="sh"><h2 class="d">Apply for funding</h2><p class="mu">Tell us about your business and we’ll come back with your options.</p></div>
        <x-mk.enquiry type="funding" button="Discover your options" volume company /></div></section>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Funding built around how your business trades</h2><p class="mu">Capital that flexes with your sales, with a clear fixed cost and none of the hurdles of traditional lending.</p></div>
            <div class="g3">
                @foreach ([
                    ['Borrow £5k to £2m', 'Access from £5,000 up to £2m - funding of up to twice your monthly card sales - so you can launch bigger draws, boost your prize budget, or invest in growth.'],
                    ['Repayments that flex with sales', 'Repay through a fixed share of your card takings. When things are quieter you pay back less, so funding works around your cash flow rather than against it.'],
                    ['One transparent fixed fee', 'A single fixed fee agreed up front, with no compounding interest and no hidden costs. You know exactly what you’ll repay from the moment you accept.'],
                    ['No security required', 'No assets or property to put up, and home ownership isn’t needed. A personal guarantee is all that’s required to get started.'],
                    ['Offers within 24 hours', 'Share a few details and securely connect your sales data, and you could have a funding offer back within 24 hours.'],
                    ['Same-day top-ups', 'Once you’ve repaid part of your funding, you can top up the same day - so more capital is there exactly when you need it to grow.'],
                ] as [$t, $d])
                    <div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>
                @endforeach
            </div>
        </div>
    </section>
    <section class="s">
        <div class="w g2">
            <div class="cd pad"><h2 class="d" style="font-size:26px">Do you qualify?</h2>
                <p class="mu" style="margin-top:8px">If you take card payments and have a few months of trading behind you, there’s a good chance you’re eligible.</p>
                <ul style="display:grid;gap:8px;margin-top:14px" class="mu">
                    <li class="check">At least 3 months of card sales (online or in person)</li>
                    <li class="check">£5,000 or more in monthly card sales</li>
                    <li class="check">Open to limited companies, sole traders and partnerships</li>
                    <li class="check">No property or home ownership required</li>
                    <li class="check">A personal guarantee is required</li>
                </ul></div>
            <div class="cd pad"><h2 class="d" style="font-size:26px">From application to funded in four steps</h2>
                <p class="mu" style="margin-top:8px">A straightforward process designed to get capital into your business quickly.</p>
                <ol style="display:grid;gap:12px;margin-top:14px">
                    @foreach ([
                        ['Apply in minutes', 'Share a few details about your business and securely connect your sales data so we can see your card takings.'],
                        ['Get your offer', 'We’ll come back with a funding offer, typically within 24 hours of a complete application.'],
                        ['Agree your terms', 'Happy with the offer? We can fine-tune the repayment share to suit your cash flow before you accept.'],
                        ['Get funded', 'Once your sales are set to route repayments automatically, your funds are released and you’re away.'],
                    ] as $i => [$t, $d])
                        <li style="display:flex;gap:12px"><span class="num d" style="font-size:22px">0{{ $i + 1 }}</span><span><h3 style="font-size:16px;font-weight:600">{{ $t }}</h3><span class="mu">{{ $d }}</span></span></li>
                    @endforeach
                </ol></div>
        </div>
    </section>
    <x-mk.reading path="/funding/" />
    <x-mk.faq :faqs="$faqs" :open="0" />
    <x-mk.cta title="Ready to grow your competitions?" text="Flexible funding from £5k to £2m, with repayments that move with your sales. Find out what you qualify for - it only takes minutes to apply." />
</x-mk.layout>
