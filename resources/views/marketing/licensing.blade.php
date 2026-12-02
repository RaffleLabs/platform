@php($faqs = [
    ['What is META RMG licensing?', 'Meta treats prize competitions as Real Money Gaming (RMG). You need approval under its RMG advertising policy before you can run paid ads on Facebook or Instagram.'],
    ['Do I need a RaffleLabs website to use this service?', 'No. We handle applications for any prize competition website.'],
    ['When do I actually need it?', 'When you want to run paid ads on Facebook or Instagram. Organic posts don’t need it.'],
    ['What happens if I advertise without approval?', 'Your ads are rejected, and your ad account can be restricted or banned.'],
    ['What’s included in the £1,000 fee?', 'A review of your website and terms with suggested edits, a legal letter of opinion written for your application, help preparing and submitting it, and us handling it from start to finish.'],
    ['How long does approval take?', 'Around 10 days on average, depending on Meta’s review times and how quickly any follow-up questions are answered.'],
    ['What if my application is not approved?', 'We help you answer Meta’s questions and make the changes they ask for. Meta makes the final decision, so approval can’t be guaranteed.'],
])
<x-mk.layout title="META RMG Licensing for Prize Competitions | RaffleLabs"
    description="META RMG licensing for prize competitions, done for you for £1,000: website and terms review, legal letter of opinion, submission. Approval in about 10 days."
    :path="$path" :schema="[\App\Marketing\MarketingContent::faqSchema($faqs)]" :breadcrumbs="[['RMG Licensing', '/licensing/']]">
    <x-mk.page-hero eyebrow="META RMG licensing" title="Get approved to advertise your competition on Facebook & Instagram"
        lead="Paid ads for prize competitions need Meta’s Real Money Gaming approval. We prepare and submit your application for you, and stay with it until it’s decided.">
        <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap"><a href="#enquiry" class="btn btn-lime btn-lg">Apply now</a></div>
    </x-mk.page-hero>
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">When and why you need META RMG licensing</h2></div>
            <div class="g3">
                <div class="cd pad tile"><h3 style="margin-top:0">When you need it</h3><p class="mu">Running paid Facebook or Instagram ads for a prize competition falls under Meta’s Real Money Gaming policy, so you need approval before campaigns run.</p></div>
                <div class="cd pad tile"><h3 style="margin-top:0">Why Meta requires it</h3><p class="mu">Meta treats prize competitions as real money gaming and applies its own advertising standards, separate from UK law.</p></div>
                <div class="cd pad tile"><h3 style="margin-top:0">The risk without it</h3><p class="mu">Ads get rejected, and your ad account can be restricted or banned.</p></div>
            </div>
        </div>
    </section>
    <section class="s">
        <div class="w">
            <div class="band">
                <div><h2 class="d">A done-for-you service for £1,000</h2>
                    <h3 style="font-size:16px;font-weight:600;margin-top:14px">Your fee includes:</h3>
                    <ul style="display:grid;gap:8px;margin-top:10px" class="mu">
                        <li class="check">A full review of your website and terms, with suggested edits before we submit</li>
                        <li class="check">A legal letter of opinion written for your application</li>
                        <li class="check">Preparing and submitting the application</li>
                        <li class="check">Answering Meta’s questions with you until it’s decided</li>
                    </ul></div>
                <a href="#enquiry" class="btn btn-lime btn-lg">Apply now</a>
            </div>
        </div>
    </section>
    <section class="s" id="start"><div class="w narrow"><div class="sh"><h2 class="d">Start your application</h2><p class="mu">Available for any prize competition website.</p></div>
        <x-mk.enquiry type="licensing" button="Apply now" company /></div></section>
    <x-mk.testimonials :only="['wild-win']" title="Help with the legal side too" />
    <x-mk.reading path="/licensing/" />
    <x-mk.faq :faqs="$faqs" :open="0" />
</x-mk.layout>
