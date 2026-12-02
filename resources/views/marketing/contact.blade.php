<x-mk.layout title="Contact RaffleLabs | Prize Competition Website Development"
    description="Contact RaffleLabs about a prize competition website, payments, RMG licensing or funding. Email info@rafflelabs.co.uk or send us a message."
    :path="$path" :breadcrumbs="[['Contact', '/contact/']]">
    <x-mk.page-hero eyebrow="Contact" title="Let’s talk" lead="Tell us what you’re planning and we’ll come back to you. Prefer to see it first? Book a live demo." />
    <section class="s" style="padding-top:36px" id="message">
        <div class="w g2" style="align-items:start">
            <div><h2 class="d" style="font-size:26px;margin-bottom:16px">Send us a message</h2><x-mk.enquiry type="contact" button="Send message" message id="contact-form" /></div>
            <div class="cd pad" style="display:grid;gap:14px">
                <div><h3 style="font-size:15px;font-weight:600">Email</h3><a class="link" href="mailto:{{ $content->get('company.email') }}">{{ $content->get('company.email') }}</a></div>
                <div><h3 style="font-size:15px;font-weight:600">Live demo</h3><p class="mu">A free 30-minute walkthrough. <a class="link" href="/book-a-demo/">Book a live demo</a></p></div>
                <div><h3 style="font-size:15px;font-weight:600">Registered office</h3><p class="mu">{{ $content->get('company.legal_name') }}, {{ $content->get('company.address') }}</p></div>
            </div>
        </div>
    </section>
    <x-mk.testimonials :only="['topnotch-superior-prizes']" title="Support when you need it" />
</x-mk.layout>
