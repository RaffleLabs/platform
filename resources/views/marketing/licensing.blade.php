{{-- Wording kept from the live rafflelabs.co.uk/licensing/ (Dec 2026), which ranks for it. The fee comes from the catalogue. --}}
@php($rmg = collect($content->catalog()['addons'])->firstWhere('key', 'rmg_licensing')['price'] ?? 'Price coming soon')
@php($faqs = [
    ['What is META RMG licensing?', 'Meta classifies prize competitions and raffles as Real Money Gaming (RMG). Before you can run paid ads for them on Facebook or Instagram, you have to be approved under Meta’s RMG advertising policy - a two-part application backed by supporting documentation.'],
    ['Do I need a RaffleLabs website to use this service?', 'No. You don’t need to be a RaffleLabs client - we can complete META RMG licensing for any prize competition website. Whatever platform your competition runs on, we’ll handle the full application for you.'],
    ['When do I actually need it?', 'The moment you want to run paid advertising for your prize competition on Facebook or Instagram. Organic posts are one thing, but paid campaigns are reviewed against Meta’s RMG rules and won’t run until you’re approved.'],
    ['What happens if I advertise without approval?', 'Your ads will be rejected, and Meta can restrict or ban your ad account entirely - cutting off your biggest growth channel. Getting approved first protects your account and keeps your campaigns running.'],
    ['What’s included in the '.$rmg.' fee?', 'Everything you need to apply: a full review of your website and terms with suggested edits before we submit, a legal letter of opinion drafted specifically for your application, full assistance preparing and submitting it, and a complete done-for-you service so you don’t have to navigate the process yourself.'],
    ['How long does approval take?', 'It varies with Meta’s review times and how quickly any follow-up information is provided, but our applications are approved in an average of around 10 days.'],
    ['What if my application is not approved?', 'We work with you until you’re approved. If Meta raises questions or asks for changes, we’ll help you respond and make the changes needed. The final decision rests with Meta, so approval can’t be guaranteed.'],
])
<x-mk.layout title="META RMG Licensing for Prize Competitions | RaffleLabs"
    description="Get approved to advertise your prize competition on Facebook and Instagram. Our done-for-you META RMG application service is {{ $rmg }}, including a full review of your website and terms."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['RMG Licensing', '/licensing/']]">
    <x-mk.page-hero eyebrow="META RMG licensing" title="Get approved to advertise your competition on Facebook & Instagram"
        lead="To run paid ads for your prize competition on Meta, you need Real Money Gaming (RMG) approval. We handle the entire application for you - from reviewing your website and terms to the legal letter of opinion and submission - so you can advertise with confidence.">
        <ul class="hero-points mu">
            <li class="check">Available for any prize competition website - no RaffleLabs site needed</li>
            <li class="check">We work with you until you are approved</li>
            <li class="check">Full website and terms review, with suggested edits before we submit</li>
            <li class="check">Average approvals within 10 days</li>
        </ul>
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="#enquiry" class="btn btn-lime btn-lg">Apply now</a></div>
    </x-mk.page-hero>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">When and why you need META RMG licensing</h2><p class="mu">Meta treats prize competitions as real money gaming. If you plan to grow through paid social, this approval is what unlocks it - here’s the what, why, and risk.</p></div>
            <div class="g3">
                <div class="cd pad tile"><h3 style="margin-top:0">When you need it</h3><p class="mu">Running paid ads for your prize competition on Facebook or Instagram triggers Meta’s Real Money Gaming policy. You have to be approved before your campaigns are allowed to run.</p></div>
                <div class="cd pad tile"><h3 style="margin-top:0">Why Meta requires it</h3><p class="mu">Meta classifies prize competitions as real money gaming and applies its own strict advertising standards for transparency and consumer protection - separate from UK law, which doesn’t treat competitions as gambling.</p></div>
                <div class="cd pad tile"><h3 style="margin-top:0">The risk without it</h3><p class="mu">Advertise without approval and Meta will reject your ads and can restrict or ban your ad account - cutting off the biggest channel you have for growing your competitions.</p></div>
            </div>
        </div>
    </section>
    <section class="s">
        <div class="w">
            <div class="band">
                <div><h2 class="d">A done-for-you service for {{ $rmg }}</h2>
                    <p class="mu" style="margin-top:8px">One fixed fee, no surprises. We manage your entire Real Money Gaming application from start to approval - on any prize competition website, whether or not it’s built by RaffleLabs.</p>
                    <h3 style="font-size:16px;font-weight:600;margin-top:14px">Your fee includes:</h3>
                    <ul style="display:grid;gap:8px;margin-top:10px" class="mu">
                        <li class="check">A full review of your website and terms, with suggested edits before we submit to Meta</li>
                        <li class="check">A legal letter of opinion drafted specifically for your application</li>
                        <li class="check">Full assistance preparing and submitting the application</li>
                        <li class="check">A complete done-for-you service - we handle the process from start to finish</li>
                    </ul>
                    <p class="mu" style="margin-top:10px">We work with you until you’re approved.</p></div>
                <a href="#enquiry" class="btn btn-lime btn-lg">Apply now</a>
            </div>
        </div>
    </section>
    <section class="s" id="start"><div class="w narrow"><div class="sh"><h2 class="d">Start your application</h2><p class="mu">Available for any prize competition website - no RaffleLabs site needed.</p></div>
        <x-mk.enquiry type="licensing" button="Apply now" company /></div></section>
    <x-mk.testimonials :only="['wild-win']" title="Help with the legal side too" />
    <x-mk.reading path="/licensing/" />
    <x-mk.faq :faqs="$faqs" :open="0" />
    <x-mk.cta title="Ready to advertise on Facebook & Instagram?" text="Get your prize competition approved for paid ads on Meta. We review your website and terms, suggest any edits, then handle the full application for you." />
</x-mk.layout>
