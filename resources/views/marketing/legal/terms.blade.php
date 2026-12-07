@php($c = $content->get('company'))
<x-mk.legal title="Terms of Use" updated="30 May 2026" :path="$path" description="The terms for using the RaffleLabs website, run by StartPoint Web Design Ltd: using our content, links, enquiries, liability and the law that applies.">
    <p>These terms of use explain the rules for using the RaffleLabs website. By accessing or using this website, you agree to these terms. If you do not agree to them, please do not use the site.</p>
    <h2>1. Who we are</h2>
    <p>This website is operated by {{ $c['legal_name'] }}, trading as RaffleLabs, a company registered in England and Wales under company number {{ $c['company_number'] }}, with its registered office at {{ $c['address'] }} (“we”, “us”, “our”). You can contact us at <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>.</p>
    <h2>2. Acceptance of these terms</h2>
    <p>By using this website you confirm that you accept these terms of use and agree to comply with them. We may revise these terms at any time by updating this page, and your continued use of the site means you accept the revised terms.</p>
    <h2>3. Using our website</h2>
    <p>You agree to use our website only for lawful purposes. You must not:</p>
    <ul>
        <li>Use the site in any way that breaches any applicable law or regulation.</li>
        <li>Use the site in any way that is fraudulent, or has any fraudulent or harmful purpose or effect.</li>
        <li>Attempt to gain unauthorised access to the site, the server on which it is stored, or any connected server, computer, or database.</li>
        <li>Introduce any viruses, malware, or other material that is malicious or technologically harmful.</li>
        <li>Copy, reproduce, scrape, or systematically extract content from the site without our permission.</li>
    </ul>
    <p>We may suspend or withdraw access to the site, or any part of it, at any time without notice.</p>
    <h2>4. Intellectual property</h2>
    <p>All content on this website — including text, graphics, logos, branding, design, and code — is owned by us or our licensors and is protected by intellectual property laws. You may view and print content for your own personal, non-commercial use. You must not otherwise use, copy, reproduce, or distribute any content without our prior written permission.</p>
    <h2>5. Information only — not advice</h2>
    <p>The content on this website is provided for general information only. It does not constitute professional, legal, financial, or other advice, and you should not rely on it as such. Any figures, timeframes, eligibility indications, or outcomes described on the site (including in relation to website builds, payments, funding, or licensing) are illustrative, are not guarantees, and may vary depending on your circumstances.</p>
    <h2>6. Enquiries and no contract</h2>
    <p>Submitting an enquiry or contact form does not create any contract between us and does not guarantee that we will provide any service, or that any application, account, funding, or approval will be successful. Any services we provide are subject to separate terms agreed with you before we begin work.</p>
    <h2>7. Our services and third parties</h2>
    <p>Some of our services may be delivered or fulfilled with the help of carefully selected third-party partners. Where this is the case, additional or separate terms may apply, and we will make these clear to you at the appropriate time. We are not responsible for the acts, omissions, or terms of any third party except as set out in the agreement we have with you.</p>
    <h2>8. Third-party links</h2>
    <p>Our website may contain links to third-party websites and resources. These links are provided for your convenience only. We have no control over, and accept no responsibility for, the content or availability of those sites.</p>
    <h2>9. Disclaimers</h2>
    <p>Our website is provided “as is” and “as available”. While we make reasonable efforts to keep the site up to date and accurate, we make no representations, warranties, or guarantees, whether express or implied, that the site or its content is accurate, complete, or error-free, or that the site will be available uninterrupted or secure.</p>
    <h2>10. Limitation of liability</h2>
    <p>To the fullest extent permitted by law, we exclude all liability for any loss or damage arising out of or in connection with your use of, or inability to use, this website, or reliance on any content on it. Nothing in these terms excludes or limits our liability for death or personal injury caused by our negligence, for fraud or fraudulent misrepresentation, or for any other liability that cannot be excluded or limited under English law.</p>
    <h2>11. Changes to the website and these terms</h2>
    <p>We may update or change the website and these terms from time to time to reflect changes to our services, our users’ needs, or our business priorities. Please check this page periodically to take notice of any changes.</p>
    <h2>12. Governing law and jurisdiction</h2>
    <p>These terms, their subject matter, and their formation are governed by the laws of England and Wales. You and we both agree that the courts of England and Wales will have exclusive jurisdiction over any dispute or claim arising out of or in connection with them.</p>
    <h2>13. Contact us</h2>
    <p>If you have any questions about these terms of use, please contact us at <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>.</p>
    <h2>Related policies</h2>
    <p>See also our <a href="/privacy-policy/">privacy policy</a> and our <a href="/complaints-policy/">complaints policy</a>.</p>
</x-mk.legal>
