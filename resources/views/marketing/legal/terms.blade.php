@php($c = $content->get('company'))
<x-mk.legal title="Terms of Use" updated="30 May 2026" :path="$path" description="The terms for using the RaffleLabs website, run by StartPoint Web Design Ltd: using our content, links, enquiries, liability and the law that applies.">
    <h2>Who we are</h2>
    <p>This website is run by {{ $c['legal_name'] }}, trading as RaffleLabs, registered in England and Wales (company no. {{ $c['company_number'] }}), registered office {{ $c['address'] }}.</p>
    <h2>Acceptance of these terms</h2>
    <p>By using this website you accept these terms. We may change them at any time, and using the site after a change means you accept it.</p>
    <h2>Using our website</h2>
    <p>Use the site lawfully and not for anything fraudulent. Don’t try to gain unauthorised access, introduce malware, or copy or scrape our content without permission. We can suspend or withdraw access at any time without notice.</p>
    <h2>Intellectual property</h2>
    <p>The content of this site, including text, graphics, logos, design and code, belongs to us or our licensors. You may view and print it for personal, non-commercial use; anything else needs our written permission.</p>
    <h2>Information only — not advice</h2>
    <p>Content on this site is general information, not professional, legal or financial advice. Figures and outcomes are illustrative and not guaranteed.</p>
    <h2>Enquiries and no contract</h2>
    <p>Sending us an enquiry doesn’t create a contract or guarantee any service, account, funding or approval. Our services are governed by separate terms agreed before work starts.</p>
    <h2>Our services and third parties</h2>
    <p>Some services involve third-party partners, who may have their own terms. We aren’t responsible for third parties except as set out in our agreement with you.</p>
    <h2>Third-party links</h2>
    <p>Links to other websites are for convenience only. We don’t control them and aren’t responsible for them.</p>
    <h2>Disclaimers</h2>
    <p>The site is provided “as is” and “as available”, without warranties of accuracy, completeness, uninterrupted availability or security.</p>
    <h2>Limitation of liability</h2>
    <p>To the fullest extent the law allows, we exclude liability for any loss arising from using this site or relying on its content. Nothing limits our liability for death or personal injury caused by negligence, for fraud, or for anything else that can’t be excluded under English law.</p>
    <h2>Changes to the website and these terms</h2>
    <p>We may update the site and these terms at any time, so please check this page from time to time.</p>
    <h2>Governing law and jurisdiction</h2>
    <p>These terms are governed by the laws of England and Wales, and the courts of England and Wales have exclusive jurisdiction.</p>
    <h2>Contact us</h2>
    <p>Email <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>.</p>
    <h2>Related policies</h2>
    <p>See also our <a href="/privacy-policy/">privacy policy</a> and our <a href="/complaints-policy/">complaints policy</a>.</p>
</x-mk.legal>
