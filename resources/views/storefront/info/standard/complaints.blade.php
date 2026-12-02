{{-- Complaints process (DCMS Voluntary Code 1.2). --}}
<p>We want every competition to be fair and every customer to be treated well. If you’re unhappy with anything, from an order or a draw to how we’ve handled something, please tell us.</p>
<h2 class="hf">How to complain</h2>
<ul>
    @if ($operator->contact_email)
        <li>Email <a class="link" href="mailto:{{ $operator->contact_email }}">{{ $operator->contact_email }}</a> with “Complaint” in the subject.</li>
    @endif
    @if ($operator->postal_address)
        <li>Or write to {{ $operator->legal_name ?? $operator->name }}, {{ preg_replace('/\s*\n\s*/', ', ', trim($operator->postal_address)) }}.</li>
    @endif
    <li>Include your name, the email address on your account, the competition or order reference, and what you’d like us to do.</li>
</ul>
<h2 class="hf">What happens next</h2>
<ul>
    <li>We’ll confirm we’ve received your complaint within 2 working days.</li>
    <li>Someone not involved in the original issue will look into it, including any draw records. Every draw on this site can be checked on its public verification page.</li>
    <li>We’ll send you our full response within 14 days. If we need longer, we’ll tell you why and when to expect it.</li>
    <li>If you’re not happy with our response, reply and ask for it to be reviewed by a director. You’ll get their final decision within 14 days.</li>
</ul>
<h2 class="hf">If it still isn’t resolved</h2>
<p>If you’re still not satisfied after our final decision, you can seek independent advice from <a class="link" href="https://www.citizensadvice.org.uk" rel="noopener" target="_blank">Citizens Advice</a>, who can explain your options, including making a claim through the small claims court.</p>
<p>Making a complaint won’t affect your entries, your account or any prize you’ve won.</p>
