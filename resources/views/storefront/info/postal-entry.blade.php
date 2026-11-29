<x-sf.info title="Free postal entry" intro="You can enter any of our competitions for free, with exactly the same chance of winning as a paid entry.">
    <p>Send a postcard or letter (one entry per envelope) that includes:</p>
    <ul>
        <li>the name of the competition you’re entering</li>
        <li>your full name, postal address and date of birth</li>
        <li>your email address and phone number</li>
        <li>the email address of your account on this site, if you have one</li>
    </ul>
    <p>Send it by first or second class post to the postal address in our <a class="link" href="{{ url('/terms') }}">terms and conditions</a>@if ($operator->contact_email), or email <a class="link" href="mailto:{{ $operator->contact_email }}">{{ $operator->contact_email }}</a> for it @endif.</p>
    <p>It must arrive before the competition closes. Each valid postal entry gets one ticket, entered into the same draw as paid tickets. Entries that are incomplete, illegible or arrive late can’t be accepted.</p>
</x-sf.info>
