{{-- Kept from the live rafflelabs.co.uk/lets-talk/ (Dec 2026), which has its own search listing. --}}
<x-mk.layout title="Let's Talk — Build a Prize Competition Website | RaffleLabs"
    description="Planning a prize competition business? Start an informal, no-obligation conversation with the RaffleLabs team about your website, payments and launch."
    :path="$path" :breadcrumbs="[['Let’s talk', '/lets-talk/']]">
    <x-mk.page-hero eyebrow="Let’s talk" title="Let’s talk about your competition business"
        lead="Whether you’re launching from scratch or looking to grow what you’ve already built, we’ll talk through your ideas and how we can help - no pressure, no obligation." />
    <section class="s" style="padding-top:36px" id="message">
        <div class="w g2" style="align-items:start">
            <div><h2 class="d" style="font-size:26px;margin-bottom:16px">Start the conversation</h2><x-mk.enquiry type="contact" button="Send message" message id="contact-form" /></div>
            <div class="cd pad" style="display:grid;gap:14px">
                <p class="mu">“Hi, I’m Liam. I build the custom platforms behind our clients’ competitions - get in touch and I’ll help you work out the right setup for your business.”</p>
                <p class="su" style="font-size:14px">Liam · Web Developer</p>
                <div><h3 style="font-size:15px;font-weight:600">Email us</h3><a class="link" href="mailto:{{ $content->get('company.email') }}">{{ $content->get('company.email') }}</a></div>
                <div><h3 style="font-size:15px;font-weight:600">Prefer to see it first?</h3><p class="mu"><a class="link" href="/book-a-demo/">Book a free live demo</a>, or read about <a class="link" href="/custom-platforms/">custom platforms you own</a>.</p></div>
            </div>
        </div>
    </section>
    <x-mk.testimonials :only="['wild-win']" title="Help from the first conversation" />
</x-mk.layout>
