@php($c = $content->get('company'))
<x-mk.legal title="Privacy Policy" updated="30 May 2026" :path="$path" description="How RaffleLabs (StartPoint Web Design Ltd) collects, uses and protects your personal information, and your rights.">
    <h2>Who we are</h2>
    <p>RaffleLabs is a trading name of {{ $c['legal_name'] }} (company no. {{ $c['company_number'] }}), registered office {{ $c['address'] }}. We are the controller of the personal information described here.</p>
    <h2>The information we collect</h2>
    <ul><li>Contact details you give us in our forms: your name, email address, phone number, company and website.</li><li>What you tell us in your enquiry.</li><li>Technical information such as your IP address, browser and device when you use the site.</li></ul>
    <p>We don’t knowingly collect special category data.</p>
    <h2>How we collect your information</h2>
    <p>Directly from you when you fill in a form or contact us, and automatically when you use this website.</p>
    <h2>How we use your information</h2>
    <p>To answer your enquiries, provide and manage our services, communicate with you about your requests, keep business records and meet legal obligations, and keep this website secure and working well. We rely on your consent, our legitimate interests, the performance of a contract, and legal obligations.</p>
    <h2>Sharing your information</h2>
    <p>We share information only with providers who help us run our business (such as IT and hosting providers) and, where relevant to your enquiry, our payment and funding partners. We never sell your data.</p>
    <h2>International transfers</h2>
    <p>If information is transferred outside the UK, we protect it with UK-approved standard contractual clauses or rely on an adequacy decision.</p>
    <h2>How long we keep your information</h2>
    <p>Only as long as we need it. Enquiries that don’t lead to an ongoing relationship are usually kept for up to 24 months.</p>
    <h2>Your rights</h2>
    <p>You can ask to access, correct or delete your information, object to or restrict how we use it, ask for a copy to take elsewhere, and withdraw consent at any time. You can complain to the Information Commissioner’s Office (ico.org.uk), but please contact us first so we can help.</p>
    <h2 id="cookies">Cookies</h2>
    @if ($analytics = \App\Marketing\Analytics::config())
        {{-- FOR REVIEW (Liam / solicitor): this wording only shows once analytics are switched on. Update the date at the top when it goes live. --}}
        <p>This website uses cookies that are needed for it to work: a session cookie and a security token that protects our forms.</p>
        <p>We also measure how the site is used: which pages are visited, where visitors came from, and which buttons and forms are used. That tells us what to improve. We use Plausible Analytics, which is run by an Estonian company and stores data in the EU. It doesn’t use cookies, doesn’t collect information that identifies you, and doesn’t follow you across other websites, and we don’t use the statistics for advertising.</p>
        <p>@if ($analytics['consent'] === 'optin')These statistics are only collected if you choose “Allow statistics”.@else These statistics are anonymous and collected for every visit unless you switch them off.@endif You can change your choice at any time in <a href="/privacy-policy/#cookies" data-cookie-settings>Cookie settings</a>. We remember your choice for 12 months in a small cookie called rl_stats.</p>
    @else
    <p>This website only uses cookies that are needed for it to work: a session cookie and a security token that protects our forms. We don’t use advertising or analytics cookies, so there is nothing to switch off. If that changes, we’ll ask for your consent first.</p>
    @endif
    <h2>Data security</h2>
    <p>We use appropriate technical and organisational measures to protect your information.</p>
    <h2>Third-party links</h2>
    <p>Other websites we link to have their own privacy policies, and we aren’t responsible for them.</p>
    <h2>Changes to this policy</h2>
    <p>We may update this policy. The date at the top shows when it last changed.</p>
    <h2>How to contact us &amp; complaints</h2>
    <p>Email <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>.</p>
    <h2>Related policies</h2>
    <p>See also our <a href="/terms-of-use/">terms of use</a> and our <a href="/complaints-policy/">complaints policy</a>.</p>
</x-mk.legal>
