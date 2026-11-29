<x-sf.info title="FAQs">
    <h2 class="hf">Who can enter?</h2>
    <p>Anyone aged 18 or over who lives in the UK, apart from our staff and their households.</p>
    <h2 class="hf">How do I know the draw is fair?</h2>
    <p>Every draw is run by Verity. Before tickets go on sale, the draw is locked in with a public commitment. The winner then comes from a public random number (drand) that nobody can know in advance, and anyone can re-check the result on the competition’s verification page.</p>
    <h2 class="hf">What happens if a competition doesn’t sell out?</h2>
    <p>It’s still drawn at the closing time shown, from the tickets sold.</p>
    <h2 class="hf">How do instant wins work?</h2>
    <p>Some ticket numbers carry an instant prize. Which ones is fixed, and committed to publicly, before sales open. Reveal your tickets after buying to see if you’ve won. Every ticket also stays in the main draw.</p>
    <h2 class="hf">What is site credit?</h2>
    <p>Credit prizes and refunds go into your account as site credit, which is used automatically next time you check out.</p>
    <h2 class="hf">How will I know if I’ve won?</h2>
    <p>We’ll email you, and your win shows in your account straight away.</p>
    <h2 class="hf">Can I enter for free?</h2>
    <p>Yes. See <a class="link" href="{{ url('/postal-entry') }}">free postal entry</a>.</p>
    @if ($operator->contact_email)
        <h2 class="hf">Something else?</h2>
        <p>Email us at <a class="link" href="mailto:{{ $operator->contact_email }}">{{ $operator->contact_email }}</a>.</p>
    @endif
</x-sf.info>
