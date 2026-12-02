@php($faqs = [
    ['How much can I borrow?', 'From £5,000 up to £2m, typically up to twice your monthly card sales, based on your trading volume and history.'],
    ['How do repayments work?', 'You repay a fixed, agreed percentage of your card sales, so repayments rise and fall with your takings.'],
    ['What does it cost?', 'One fixed fee, agreed upfront. No compounding interest and no hidden charges.'],
    ['Do I need to put up security or assets?', 'No property or assets are needed and you don’t need to own a home, but a personal guarantee is required.'],
    ['Am I eligible?', 'Generally, if you’ve taken card payments for at least 3 months and take £5,000 or more a month by card. Limited companies, sole traders and partnerships can all apply.'],
    ['How quickly can I get funded?', 'Offers usually come back within about 24 hours of a complete application, and funds are released once your terms are agreed and repayments are set up.'],
    ['Can I get more funding later?', 'Yes. Once you’ve repaid part of your funding you can top up, often the same day.'],
    ['Do I need a RaffleLabs website to apply?', 'No. Funding is open to any prize competition business.'],
])
<x-mk.layout title="Funding for Prize Competition Businesses | RaffleLabs"
    description="Prize competition funding from £5k to £2m, repaid as a share of card sales. One fixed fee, no security, offers within 24 hours."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Funding', '/funding/']]">
    <x-mk.page-hero eyebrow="Funding" title="Funding to grow your prize competition business"
        lead="Bigger prizes, more competitions, more marketing: funding that’s repaid from your card sales, so you pay less in quieter weeks.">
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="#enquiry" class="btn btn-lime btn-lg">Discover your options</a></div>
    </x-mk.page-hero>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Funding built around how your business trades</h2></div>
            <div class="g3">
                @foreach ([['Borrow £5k to £2m', 'Typically up to twice your monthly card sales.'], ['Repayments that flex with sales', 'A fixed share of your card takings, so you pay less when it’s quiet.'], ['One transparent fixed fee', 'Agreed upfront. No compounding interest, no hidden charges.'], ['No security required', 'No property or assets needed (a personal guarantee is).'], ['Offers within 24 hours', 'For a complete application.'], ['Same-day top-ups', 'Repaid part of it? Top up, often the same day.']] as [$t, $d])
                    <div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>
                @endforeach
            </div>
        </div>
    </section>
    <section class="s">
        <div class="w g2">
            <div class="cd pad"><h2 class="d" style="font-size:26px">Do you qualify?</h2>
                <ul style="display:grid;gap:8px;margin-top:14px" class="mu">
                    <li class="check">At least 3 months of card sales, online or in person</li>
                    <li class="check">£5,000 or more a month in card sales</li>
                    <li class="check">Limited companies, sole traders and partnerships</li>
                    <li class="check">You don’t need to own a home, or be a RaffleLabs client</li>
                </ul></div>
            <div class="cd pad"><h2 class="d" style="font-size:26px">From application to funded in four steps</h2>
                <ol style="display:grid;gap:12px;margin-top:14px">
                    @foreach ([['Apply in minutes', 'Share your business details and securely connect your sales data.'], ['Get your offer', 'Usually within 24 hours of a complete application.'], ['Agree your terms', 'Adjust the repayment share to suit your cash flow.'], ['Get funded', 'Set up automatic repayments and the funds are released.']] as $i => [$t, $d])
                        <li style="display:flex;gap:12px"><span class="num d" style="font-size:22px">0{{ $i + 1 }}</span><span><h3 style="font-size:16px;font-weight:600">{{ $t }}</h3><span class="mu">{{ $d }}</span></span></li>
                    @endforeach
                </ol></div>
        </div>
    </section>
    <section class="s" id="apply"><div class="w narrow"><div class="sh"><h2 class="d">Apply for funding</h2></div>
        <x-mk.enquiry type="funding" button="Discover your options" volume company /></div></section>
    <x-mk.reading path="/funding/" />
    <x-mk.faq :faqs="$faqs" :open="0" />
</x-mk.layout>
