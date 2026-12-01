<ul>
    <li>Set yourself a budget before you enter, and stick to it.</li>
    <li>Never enter to try to win back money you’ve spent.</li>
    <li>Remember there’s always a <a class="link" href="{{ url('/postal-entry') }}">free way to enter</a>.</li>
    <li>You must be 18 or over to enter.</li>
</ul>
@if (app(\App\Payments\CardPolicy::class)->applies($operator))
<h2 class="hf">Paying by card</h2>
<ul>
    <li>Credit cards can’t be used for competitions with instant wins. Please use a debit card.</li>
    <li>You can spend up to {{ \App\Pricing\Money::format(app(\App\Payments\CardPolicy::class)->monthlyLimit()) }} a month by credit card on other competitions.</li>
    <li>You can set your own monthly spending limit, or take a break, from your account.</li>
</ul>
@endif
<h2 class="hf">Need a break?</h2>
@if ($operator->contact_email)
    <p>Email <a class="link" href="mailto:{{ $operator->contact_email }}">{{ $operator->contact_email }}</a> and we’ll close your account or stop you entering for as long as you ask.</p>
@endif
<h2 class="hf">Support</h2>
<p>If you’re worried about how much you spend, free and confidential help is available from <a class="link" href="https://www.gamcare.org.uk" rel="noopener" target="_blank">GamCare</a> (0808 8020 133) and <a class="link" href="https://www.begambleaware.org" rel="noopener" target="_blank">BeGambleAware</a>.</p>
