<x-sf.info title="Terms and conditions">
    @if (! empty($operator->theme['terms']))
        {!! nl2br(e($operator->theme['terms'])) !!}
    @else
        <p>These terms apply to every competition run by {{ $operator->legal_name ?? $operator->name }}@if ($operator->company_number) (company number {{ $operator->company_number }})@endif ("we", "us") on this website.</p>
        <h2 class="hf">1. Who can enter</h2>
        <p>Entrants must be 18 or over and resident in the United Kingdom. Our employees, their households and anyone professionally connected with a competition can’t enter.</p>
        <h2 class="hf">2. How to enter</h2>
        <p>You can enter online by buying tickets, or for free by post as described on our <a class="link" href="{{ url('/postal-entry') }}">free postal entry</a> page. Paid and free entries have exactly the same chance of winning. Each competition page shows the number of tickets available, the ticket price, any limit per person and the closing time.</p>
        <h2 class="hf">3. The draw</h2>
        <p>Winners are selected at random using Verity: the draw is committed to publicly before tickets go on sale and uses a public drand randomness round after entries close. The full record of every draw is published on its verification page. A competition may close early or have its closing time extended only for a reason we publish on that page.</p>
        <h2 class="hf">4. Instant wins</h2>
        <p>Where a competition has instant wins, the winning ticket numbers are fixed before sales open. You win an instant prize if your ticket number is one of them, which you can see by revealing your tickets.</p>
        <h2 class="hf">5. Prizes</h2>
        <p>Winners are contacted by email and phone. We may ask for proof of identity and age before awarding a prize. Where a cash alternative is offered it is shown on the competition page. Site credit can only be used on this website and has no cash value.</p>
        <h2 class="hf">6. Unclaimed prizes</h2>
        <p>If a winner can’t be contacted or doesn’t complete the claim within 14 days, the prize may be redrawn using the same verifiable process, and the reason is published.</p>
        <h2 class="hf">7. Refunds</h2>
        <p>If we can’t enter your tickets (for example the competition sold out while you were paying), the amount is returned to you as site credit, or to your card on request.</p>
        @if ($operator->postal_address)
            <p>Postal address: {{ preg_replace('/\s*\R\s*/', ', ', trim($operator->postal_address)) }}.</p>
        @endif
        <h2 class="hf">8. Contact</h2>
        <p>@if ($operator->contact_email)Email <a class="link" href="mailto:{{ $operator->contact_email }}">{{ $operator->contact_email }}</a>.@else Contact us through this website.@endif</p>
    @endif
</x-sf.info>
