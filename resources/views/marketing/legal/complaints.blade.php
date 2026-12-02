@php($c = $content->get('company'))
<x-mk.legal title="Complaints Policy" updated="31 July 2026" :path="$path" description="How to make a complaint to RaffleLabs (StartPoint Web Design Ltd), what happens next, how long it takes, and where to go if you’re not happy with our answer.">
    <h2>Who we are</h2>
    <p>RaffleLabs is a trading name of {{ $c['legal_name'] }} (company no. {{ $c['company_number'] }}), registered in England and Wales.</p>
    <h2>What this policy covers</h2>
    <p>Complaints about our websites, services and the way we’ve dealt with you.</p>
    <h2>What this policy does not cover</h2>
    <p>Complaints about a competition’s draws, prizes, refunds or entries go to the competition operator who runs it. Complaints about a partner’s product or service go to that partner first.</p>
    <h2>How to make a complaint</h2>
    <p>If you can, raise it with your usual RaffleLabs contact first. To make a formal complaint, email <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a> with “Complaint” in the subject line, or use our <a href="/contact/">contact form</a> if you need another format. Complaining is free.</p>
    <h2>What happens next</h2>
    <p>We’ll acknowledge your complaint within 5 working days and send you our response within 20 working days. If we need longer, we’ll tell you why in writing and give you a new date. We aim to give a final response within eight weeks.</p>
    <h2>If you are not happy with our response</h2>
    <p>Tell us within 20 working days of our response. A director will review your complaint and send a final response.</p>
    <h2>Complaints about one of our partners</h2>
    <p>Contact the partner first. Eligible complaints about regulated providers may go to the Financial Ombudsman Service, usually within six months of the provider’s final response.</p>
    <h2>Complaints about how we handle your personal data</h2>
    <p>Email us at the same address. You can also contact the Information Commissioner’s Office (ico.org.uk).</p>
    <h2>Our commitments to you</h2>
    <p>We’ll treat your complaint fairly, keep you informed and put things right where we’ve got them wrong.</p>
    <h2>Records and learning from complaints</h2>
    <p>We keep complaint records for at least three years and use them to improve what we do.</p>
    <h2>Changes to this policy</h2>
    <p>We may update this policy. The date at the top shows when it last changed.</p>
    <h2>Contact us</h2>
    <p>Email <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>.</p>
    <h2>Related policies</h2>
    <p>See also our <a href="/privacy-policy/">privacy policy</a> and our <a href="/terms-of-use/">terms of use</a>.</p>
</x-mk.legal>
