<x-sf.info title="Free postal entry" intro="You can enter any of our competitions for free, with exactly the same chance of winning as a paid entry.">
    <p>Send a postcard or letter (one entry per envelope) that includes:</p>
    <ul>
        <li>the name of the competition you’re entering</li>
        <li>your full name, postal address and date of birth</li>
        <li>your email address and phone number</li>
        <li>the email address of your account on this site, if you have one</li>
    </ul>
    @if ($operator->postal_address)
        <p>Send it by first or second class post to:</p>
        <p style="padding:14px 18px;border-radius:var(--rs);background:var(--b1);font-weight:600">{{ $operator->legal_name ?? $operator->name }}<br>{!! nl2br(e($operator->postal_address)) !!}</p>
    @else
        <p>Send it by first or second class post to our postal address. @if ($operator->contact_email) You can get it by emailing <a class="link" href="mailto:{{ $operator->contact_email }}">{{ $operator->contact_email }}</a>. @endif</p>
    @endif
    <p>It must arrive before the competition closes. Each valid postal entry gets one ticket, entered into the same draw as paid tickets. Entries that are incomplete, illegible or arrive late can’t be accepted.</p>
</x-sf.info>
