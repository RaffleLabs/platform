{{-- Wording kept from the live rafflelabs.co.uk/payment-gateway/ (Dec 2026), which ranks for it. --}}
@php($faqs = [
    ['How quickly can my payment account go live?', 'Most accounts are approved and live within 24 hours of your application. We’ll guide you through the short setup so you can start taking payments and running competitions straight away.'],
    ['What are the fees, and how do they work?', 'You get preferential rates that reduce as your transaction volume grows - so the more you sell, the less you pay per transaction. We’ll give you a clear quote based on how you trade once we understand your business.'],
    ['How fast will I receive my payouts?', 'Settlements are made on a next-day basis, keeping your cash flow healthy so you can fund bigger prizes and reinvest in growing your draws.'],
    ['Can you really reduce my decline rates?', 'Yes. Our solution uses smart transaction routing and sector-tuned acquiring to recover payments that would otherwise be declined, putting more revenue through your checkout with no extra work from you.'],
    ['Do you support Apple Pay and Google Pay?', 'Both Apple Pay and Google Pay are built in as standard, giving players one-tap wallet checkout on mobile - which means fewer abandoned entries and a faster path to purchase.'],
    ['Do I need a RaffleLabs website to get a merchant account?', 'Not at all. Our payment solution isn’t tied to our platform - if you already run a competition business, we can set you up on the website you’ve already got, whether that’s a custom-coded site or a WooCommerce store.'],
    ['Do you work specifically with prize competition businesses?', 'We do. Our payment solution is built around the needs of prize-competition and raffle operators, so it understands the sector and keeps your checkout running reliably through every draw.'],
])
<x-mk.layout title="Payment Gateway for Prize Competitions | RaffleLabs"
    description="A payment gateway built for prize competitions — lower decline rates, next-day payouts, fees that fall as you scale, plus Google Pay and Apple Pay."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['Payment Gateway', '/payment-gateway/']]">
    <x-mk.page-hero eyebrow="Payment gateway" title="A payment gateway built for prize competitions"
        lead="Our industry-leading payment solution helps competition businesses take more payments, cut decline rates, and get paid faster - with preferential fees that fall as you grow.">
        <ul class="hero-points mu">
            <li class="check">No RaffleLabs website needed - works with your existing site</li>
            <li class="check">An industry-leading solution built for the sector</li>
            <li class="check">Fewer declines, so you convert more sales</li>
            <li class="check">Live and taking payments within 24 hours</li>
            <li class="check">Next-day payouts to keep cash flow healthy</li>
            <li class="check">Preferential fees that fall as you grow</li>
            <li class="check">One-tap Apple Pay and Google Pay checkout</li>
        </ul>
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="#request" class="btn btn-lime btn-lg">Request pricing</a></div>
    </x-mk.page-hero>
    <section class="s" id="request"><div class="w narrow"><div class="sh"><h2 class="d">Request Pricing</h2><p class="mu">Tell us more about your business processing and we’ll be in touch with the estimated rates.</p></div>
        <x-mk.enquiry type="payments" button="Request Pricing" volume company /></div></section>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Everything you need to take payments at scale</h2><p class="mu">A payment setup designed around prize competitions - faster onboarding, better conversion, and fees that work harder as you grow.</p></div>
            <div class="g3">
                @foreach ([
                    ['Payments built for the sector', 'An industry-leading solution designed around prize competitions rather than retrofitted to them, so your checkout keeps converting through every big-draw launch and traffic spike.'],
                    ['Fewer declines, more sales', 'Smart transaction routing and sector-tuned acquiring recover payments that would otherwise be declined, putting more revenue through your checkout with no extra effort.'],
                    ['Live within 24 hours', 'Fast onboarding means most accounts are approved and taking payments within a day, so you can launch competitions without waiting weeks to get set up.'],
                    ['Get paid the next day', 'Next-day payouts keep your cash flow healthy, so you can fund bigger prizes and reinvest in growing your draws without waiting on your takings.'],
                    ['Fees that fall as you grow', 'Preferential rates that step down as your volume rises, so the more you sell the less you pay, and more of every transaction stays in your business.'],
                    ['One-tap wallet checkout', 'Apple Pay and Google Pay are built in, so players pay in seconds on mobile, meaning fewer abandoned entries and a smoother experience at the point of purchase.'],
                ] as [$t, $d])
                    <div class="cd pad tile"><h3 style="margin-top:0">{{ $t }}</h3><p class="mu">{{ $d }}</p></div>
                @endforeach
            </div>
        </div>
    </section>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">You don’t need a RaffleLabs website to get a merchant account</h2><p class="mu">Our payment solution isn’t tied to our platform. If you already run a competition business, we can set you up on the website you’ve already got - with the same preferential rates, fewer declines, and next-day payouts.</p></div>
            <div class="g2">
                <div class="cd pad tile"><h3 style="margin-top:0">Custom-coded websites</h3><p class="mu">Already have a bespoke, custom-built site? We’ll get your merchant account approved, then your developers can integrate payments using the full developer documentation - no rebuild required.</p></div>
                <div class="cd pad tile"><h3 style="margin-top:0">WooCommerce stores</h3><p class="mu">Running on WooCommerce? We’ll get your merchant account approved, then you can be up and running quickly with the dedicated WooCommerce plugin - keeping your current store exactly as it is.</p></div>
            </div>
        </div>
    </section>
    <x-mk.testimonials :only="['ca-competitions']" title="Payments set up for you" />
    <x-mk.reading path="/payment-gateway/" />
    <x-mk.faq :faqs="$faqs" :open="0" />
    <x-mk.cta title="Ready to take more payments?" text="Whether you’re launching a new competition business or moving from an existing setup, our team will get your merchant account approved - most within 24 hours." />
</x-mk.layout>
