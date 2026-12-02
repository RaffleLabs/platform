@php($faqs = [
    ['How quickly can my payment account go live?', 'Most accounts are approved and taking payments within 24 hours of applying, after a short guided setup.'],
    ['What are the fees, and how do they work?', 'Our rates step down as your volume grows. We quote on your trading profile, so request pricing and we’ll come back to you.'],
    ['How fast will I receive my payouts?', 'Next day. Settlements are paid the day after you take the payment.'],
    ['Can you really reduce my decline rates?', 'Yes. Smart routing and acquiring tuned for prize competitions recover payments other providers decline, with no extra work from you.'],
    ['Do you support Apple Pay and Google Pay?', 'Yes, both come as standard for one-tap checkout on phones.'],
    ['Do I need a RaffleLabs website to get a merchant account?', 'No. It works with custom-coded websites and WooCommerce stores too.'],
    ['Do you work specifically with prize competition businesses?', 'Yes. The service is built for prize competition and raffle operators.'],
])
<x-mk.layout title="Payment Gateway for Prize Competitions | RaffleLabs"
    description="A payment gateway for prize competitions: most accounts live within 24 hours, next-day payouts, fewer declines, Apple Pay and Google Pay."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Payment Gateway', '/payment-gateway/']]">
    <x-mk.page-hero eyebrow="Payment gateway" title="A payment gateway built for prize competitions"
        lead="Take card payments without the usual fight: most accounts are live within 24 hours, payouts arrive the next day and fees fall as you grow.">
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="#enquiry" class="btn btn-lime btn-lg">Request pricing</a></div>
    </x-mk.page-hero>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Everything you need to take payments at scale</h2></div>
            <div class="g3">
                @foreach ([['Payments built for the sector', 'Acquiring set up for prize competitions and raffles, not a generic shop.'], ['Fewer declines, more sales', 'Smart routing recovers payments other providers turn down.'], ['Live within 24 hours (most accounts)', 'A short guided setup and most accounts are approved within a day.'], ['Get paid the next day', 'Next-day settlement keeps your cash flowing for prizes.'], ['Fees that fall as you grow', 'Preferential rates that step down as your volume rises.'], ['One-tap wallet checkout', 'Apple Pay and Google Pay built in.']] as [$t, $d])
                    <div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>
                @endforeach
            </div>
        </div>
    </section>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">You don’t need a RaffleLabs website to get a merchant account</h2></div>
            <div class="g2">
                <div class="cd pad tile"><h3 style="margin-top:0">Custom-coded websites</h3><p class="mu">Connect with our developer documentation.</p></div>
                <div class="cd pad tile"><h3 style="margin-top:0">WooCommerce stores</h3><p class="mu">Install the plugin and start taking payments.</p></div>
            </div>
        </div>
    </section>
    <section class="s" id="request"><div class="w narrow"><div class="sh"><h2 class="d">Request pricing</h2><p class="mu">Tell us about your business and we’ll send you a quote.</p></div>
        <x-mk.enquiry type="payments" button="Request pricing" volume company /></div></section>
    <x-mk.testimonials :only="['ca-competitions']" title="Payments set up for you" />
    <x-mk.reading path="/payment-gateway/" />
    <x-mk.faq :faqs="$faqs" :open="0" />
</x-mk.layout>
