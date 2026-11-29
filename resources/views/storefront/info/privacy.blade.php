<x-sf.info title="Privacy policy">
    @if (! empty($operator->theme['privacy']))
        {!! nl2br(e($operator->theme['privacy'])) !!}
    @else
        <p>{{ $operator->name }} is the controller of the personal data you give us on this website. This website is provided by RaffleLabs, which processes data on our behalf.</p>
        <h2 class="hf">What we collect</h2>
        <p>Your name, email address, date of birth, phone number (optional), your orders and tickets, and basic technical information such as your IP address when you place an order. Card payments are handled by our payment provider; we never see or store your card details.</p>
        <h2 class="hf">Why</h2>
        <ul>
            <li>To run competitions you enter, contact winners and award prizes (performing our contract with you).</li>
            <li>To check you’re 18 or over and prevent fraud (legal obligation and legitimate interests).</li>
            <li>To send you news about competitions, only if you’ve opted in (consent, which you can withdraw at any time).</li>
        </ul>
        <h2 class="hf">Draw records</h2>
        <p>Published draw records never include your name or email: entries appear only as ticket numbers and a short code that you alone can match to your order.</p>
        <h2 class="hf">How long we keep it</h2>
        <p>Order and draw records are kept for six years for legal and accounting reasons. You can ask us to delete your account at any time, subject to those records.</p>
        <h2 class="hf">Your rights</h2>
        <p>You can ask for a copy of your data, ask us to correct or delete it, or object to how we use it. @if ($operator->contact_email)Email <a class="link" href="mailto:{{ $operator->contact_email }}">{{ $operator->contact_email }}</a>.@endif You can also complain to the Information Commissioner’s Office (ico.org.uk).</p>
    @endif
</x-sf.info>
