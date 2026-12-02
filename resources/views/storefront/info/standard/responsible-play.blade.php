{{-- Responsible play (DCMS Voluntary Code 1.4, 1.5 and 1.8). Every tool listed here is live in the customer's account. --}}
<ul>
    <li>Set yourself a budget before you enter, and stick to it.</li>
    <li>Never enter to try to win back money you’ve spent, or to solve money worries. Competitions are not a way to make money.</li>
    <li>Remember there’s always a <a class="link" href="{{ url('/postal-entry') }}">free way to enter</a>.</li>
    <li>You must be 18 or over to enter. We check your date of birth when you create an account.</li>
</ul>
<h2 class="hf">Tools in your account</h2>
<ul>
    <li><strong>Monthly spending limit.</strong> Set the most you can spend each calendar month, from when you sign up or any time after in <a class="link" href="{{ url('/account/limits') }}">your account</a>. You can set it to £0. Lowering it works straight away; raising or removing it takes 24 hours.</li>
    <li><strong>Take a break.</strong> Stop yourself entering for 24 hours, 7 days, 30 days or 6 months. A break can’t be ended early, and we won’t send you marketing while it lasts.</li>
    <li><strong>Close your account.</strong> Close it for good from your account page. You can still sign in to see your tickets, orders and any site credit.</li>
</ul>
@if (app(\App\Payments\CardPolicy::class)->applies($operator))
<h2 class="hf">Paying by card</h2>
<ul>
    <li>Credit cards can’t be used for competitions with instant wins. Please use a debit card.</li>
    <li>You can spend up to {{ \App\Pricing\Money::format(app(\App\Payments\CardPolicy::class)->monthlyLimit()) }} a month by credit card on other competitions.</li>
</ul>
@endif
<h2 class="hf">Looking out for you</h2>
<p>We keep an eye on signs that someone might be spending more than is good for them, such as spending rising quickly or often reaching their limit. If we’re concerned, we’ll get in touch, and we may pause entries on an account while we talk it through.</p>
@if ($operator->contact_email)
    <p>If you’d like us to pause or close your account for you, email <a class="link" href="mailto:{{ $operator->contact_email }}">{{ $operator->contact_email }}</a>.</p>
@endif
<h2 class="hf">Free, confidential support</h2>
<p>If you’re worried about money, your wellbeing or how much you spend, these services can help:</p>
<ul>
    <li><a class="link" href="https://www.nationaldebtline.org" rel="noopener" target="_blank">National Debtline</a>: free debt advice, 0808 808 4000.</li>
    <li><a class="link" href="https://moneyadvicetrust.org" rel="noopener" target="_blank">Money Advice Trust</a>: the charity behind National Debtline and Business Debtline.</li>
    <li><a class="link" href="https://www.citizensadvice.org.uk" rel="noopener" target="_blank">Citizens Advice</a>: help with money, debt and much more.</li>
    <li><a class="link" href="https://www.samaritans.org" rel="noopener" target="_blank">Samaritans</a>: someone to talk to, day or night, on 116 123.</li>
    <li><a class="link" href="https://www.mind.org.uk" rel="noopener" target="_blank">Mind</a>: mental health information and support, 0300 123 3393.</li>
    <li><a class="link" href="https://www.gamcare.org.uk" rel="noopener" target="_blank">GamCare</a>: support if spending on prize draws or gambling is a worry, 0808 8020 133.</li>
</ul>
