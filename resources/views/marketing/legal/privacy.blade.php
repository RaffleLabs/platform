@php($c = $content->get('company'))
<x-mk.legal title="Privacy Policy" updated="30 May 2026" :path="$path" description="How RaffleLabs (StartPoint Web Design Ltd) collects, uses and protects your personal information, and your rights.">
    <p>This privacy policy explains how RaffleLabs (“we”, “us”, “our”) collects, uses, and protects your personal information when you visit our website or get in touch with us about our services. We are committed to protecting your privacy and handling your data in line with the UK General Data Protection Regulation (UK GDPR) and the Data Protection Act 2018.</p>
    <h2>1. Who we are</h2>
    <p>RaffleLabs is a trading name of {{ $c['legal_name'] }}, a company registered in England and Wales under company number {{ $c['company_number'] }}, with its registered office at {{ $c['address'] }}. We are the data controller responsible for your personal data.</p>
    <p>If you have any questions about this policy or how we handle your information, you can contact us at <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>.</p>
    <h2>2. The information we collect</h2>
    <p>We may collect and process the following information about you:</p>
    <ul>
        <li>Contact details you provide through our enquiry forms, such as your first and last name, email address, telephone number, company name, and website.</li>
        <li>Enquiry details — any information you include in a message to us about your business or requirements.</li>
        <li>Technical and usage data — such as your IP address, browser type, device information, and how you interact with our website, collected automatically where applicable.</li>
    </ul>
    <p>We do not knowingly collect special category data through this website. Please do not send us sensitive personal information unless we specifically request it.</p>
    <h2>3. How we collect your information</h2>
    <ul>
        <li>Directly from you — when you complete an enquiry or contact form, email us, or otherwise communicate with us.</li>
        <li>Automatically — through cookies and similar technologies when you use our website (see “Cookies” below).</li>
    </ul>
    <h2>4. How we use your information</h2>
    <p>We use your personal data for the following purposes:</p>
    <ul>
        <li>To respond to your enquiry and provide you with information about our services.</li>
        <li>To provide, manage, and improve our services to you.</li>
        <li>To communicate with you about your enquiry or any services you have requested.</li>
        <li>To maintain our business records and meet our legal and regulatory obligations.</li>
        <li>To improve and secure our website.</li>
    </ul>
    <p>Our lawful bases for processing your data are:</p>
    <ul>
        <li>Consent — where you have agreed to us contacting you about your enquiry.</li>
        <li>Legitimate interests — to respond to enquiries, run and grow our business, and keep our website secure, provided your rights do not override those interests.</li>
        <li>Contract — where processing is necessary to take steps at your request before entering into, or to perform, a contract with you.</li>
        <li>Legal obligation — where we are required to process your data to comply with the law.</li>
    </ul>
    <h2>5. Sharing your information</h2>
    <p>We do not sell your personal data. We may share it with trusted third parties who help us operate our business and deliver our services, including IT and hosting providers, and payment and funding partners where relevant to your enquiry. These parties act as our processors and are only permitted to use your data on our instructions and in line with this policy.</p>
    <p>We may also disclose your information where required to do so by law, or to protect our rights, property, or safety, or those of others.</p>
    <h2>6. International transfers</h2>
    <p>Where any of our providers process data outside the UK, we take steps to ensure your data is protected by appropriate safeguards, such as UK-approved standard contractual clauses or an adequacy decision.</p>
    <h2>7. How long we keep your information</h2>
    <p>We keep your personal data only for as long as necessary to fulfil the purposes for which we collected it, including to satisfy any legal, accounting, or reporting requirements. Enquiry data that does not lead to an ongoing relationship is typically held for up to 24 months before being deleted or anonymised.</p>
    <h2>8. Your rights</h2>
    <p>Under data protection law, you have the right to:</p>
    <ul>
        <li>Request access to the personal data we hold about you.</li>
        <li>Request correction of inaccurate or incomplete data.</li>
        <li>Request erasure of your data in certain circumstances.</li>
        <li>Object to or request restriction of our processing.</li>
        <li>Request the transfer of your data (data portability).</li>
        <li>Withdraw consent at any time, where we rely on consent.</li>
    </ul>
    <p>To exercise any of these rights, please contact us at <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>. We will respond within the timeframes required by law.</p>
    <h2 id="cookies">9. Cookies</h2>
    <p>Our website may use cookies and similar technologies to function correctly and to help us understand how visitors use the site. You can control or disable cookies through your browser settings, although some parts of the site may not work as intended if you do.</p>
    @if ($analytics = \App\Marketing\Analytics::config())
        {{-- FOR REVIEW (Liam / solicitor): this wording only shows once analytics are switched on. Update the date at the top when it goes live. --}}
        <p>This website uses cookies that are needed for it to work: a session cookie and a security token that protects our forms.</p>
        <p>We also measure how the site is used: which pages are visited, where visitors came from, and which buttons and forms are used. That tells us what to improve. We use Plausible Analytics, which is run by an Estonian company and stores data in the EU. It doesn’t use cookies, doesn’t collect information that identifies you, and doesn’t follow you across other websites, and we don’t use the statistics for advertising.</p>
        <p>@if ($analytics['consent'] === 'optin')These statistics are only collected if you choose “Allow statistics”.@else These statistics are anonymous and collected for every visit unless you switch them off.@endif You can change your choice at any time in <a href="/privacy-policy/#cookies" data-cookie-settings>Cookie settings</a>. We remember your choice for 12 months in a small cookie called rl_stats.</p>
    @else
    <p>This website only uses cookies that are needed for it to work: a session cookie and a security token that protects our forms. We don’t use advertising or analytics cookies, so there is nothing to switch off. If that changes, we’ll ask for your consent first.</p>
    @endif
    <h2>10. Data security</h2>
    <p>We have appropriate technical and organisational measures in place to protect your personal data against unauthorised access, loss, misuse, or alteration. However, no method of transmission over the internet is completely secure, and we cannot guarantee absolute security.</p>
    <h2>11. Third-party links</h2>
    <p>Our website may contain links to third-party websites. We are not responsible for the privacy practices or content of those sites, and we encourage you to read their privacy policies.</p>
    <h2>12. Changes to this policy</h2>
    <p>We may update this privacy policy from time to time. Any changes will be posted on this page with an updated “last updated” date.</p>
    <h2>13. How to contact us &amp; complaints</h2>
    <p>If you have any questions, concerns, or requests regarding this policy or your personal data, please contact us at <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>.</p>
    <p>You also have the right to lodge a complaint with the Information Commissioner’s Office (ICO), the UK supervisory authority for data protection issues, at <a href="https://ico.org.uk/" rel="noopener" target="_blank">ico.org.uk</a>. We would, however, appreciate the chance to address your concerns before you approach the ICO, so please contact us in the first instance.</p>
    <h2>Related policies</h2>
    <p>See also our <a href="/terms-of-use/">terms of use</a> and our <a href="/complaints-policy/">complaints policy</a>.</p>
</x-mk.legal>
