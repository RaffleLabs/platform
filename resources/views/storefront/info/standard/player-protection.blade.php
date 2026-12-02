{{--
    Every player protection on the site in one place (DCMS Voluntary Code 3.4). Each line describes something the
    platform actually does for this operator, so it stays true: the card rules show only while they're switched on.
--}}
@php
    $cards = app(\App\Payments\CardPolicy::class);
    $hours = (int) config('platform.min_draw_hours', 24);
@endphp
<p>These protections are built into our site, in line with the Department for Culture, Media and Sport’s Voluntary Code of Good Practice for Prize Draw Operators.</p>
<h2 class="hf">Protecting players</h2>
<ul>
    <li><strong>18 or over only.</strong> We check your date of birth when you create an account, and we don’t aim our advertising at anyone under 18.</li>
    @if ($cards->applies($operator))
        <li><strong>Credit cards.</strong> Credit cards can’t be used for competitions with instant wins, and you can spend no more than {{ \App\Pricing\Money::format($cards->monthlyLimit()) }} a month by credit card.</li>
    @endif
    <li><strong>Spending limits.</strong> You can set your own monthly limit, including £0, when you sign up or any time after. It can’t be exceeded.</li>
    <li><strong>Breaks and closing your account.</strong> Take a break for 24 hours, 7 days, 30 days or 6 months, or close your account for good. We don’t send marketing while you’re on a break or after you close your account.</li>
    <li><strong>Looking out for you.</strong> We watch for signs that someone may be spending more than is good for them, and we get in touch. Where it’s needed we pause entries on an account while we talk it through.</li>
    <li><strong>Support.</strong> Our <a class="link" href="{{ url('/responsible-play') }}">responsible play page</a> lists free, confidential help, including National Debtline, Citizens Advice, Samaritans and Mind.</li>
    <li><strong>Responsible marketing.</strong> We never suggest that entering is a way to solve money worries, replace a job or escape problems.</li>
</ul>
<h2 class="hf">Fair, open draws</h2>
<ul>
    <li><strong>Chance decides.</strong> Prizes are awarded by chance. Every entry, paid or free, has the same chance of winning.</li>
    <li><strong>Verifiable draws.</strong> Each draw is locked in before any ticket is sold and decided by a public random number nobody can know in advance. Every draw has a public verification page, so anyone can check the result.</li>
    <li><strong>Clear chances.</strong> Every competition shows the most tickets that can be sold, so you can see your chance of winning.</li>
    <li><strong>Free entry.</strong> You can enter any competition for free by post, with the same chance as a paid entry. <a class="link" href="{{ url('/postal-entry') }}">How to enter by post</a>.</li>
    <li><strong>Prizes as advertised.</strong> Draws go ahead whatever the number of tickets sold. We don’t lower a prize, move the draw date or cancel a draw because of low sales. Winners get the advertised prize, or a cash alternative where one is offered.</li>
    <li><strong>Time to enter.</strong> Every competition is open for at least {{ $hours }} hours before its draw, and competitions with instant wins are never the majority of those we run.</li>
</ul>
<h2 class="hf">Accountability</h2>
<ul>
    <li>We review how we meet these commitments regularly and put right anything that falls short.</li>
    <li>We expect anyone who helps us run our competitions to follow the same standards.</li>
    <li>If something’s gone wrong, our <a class="link" href="{{ url('/complaints') }}">complaints process</a> explains how we’ll put it right.</li>
</ul>
