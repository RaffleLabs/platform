<x-sf.info :title="$title" :intro="$intro">
    @if ($custom !== null)
        {!! \App\Storefront\InfoPages::html($custom) !!}
        @if ($slug === 'postal-entry')
            {{-- Always shown, so a free entry route is never missing. --}}
            <h2 class="hf">Where to send it</h2>
            @if ($operator->postal_address)
                <p style="padding:14px 18px;border-radius:var(--rs);background:var(--b1);font-weight:600">{{ $operator->legal_name ?? $operator->name }}<br>{!! nl2br(e($operator->postal_address)) !!}</p>
            @elseif ($operator->contact_email)
                <p>Email <a class="link" href="mailto:{{ $operator->contact_email }}">{{ $operator->contact_email }}</a> for our postal address.</p>
            @endif
        @endif
    @else
        @include("storefront.info.standard.{$slug}")
    @endif
    @if ($slug === 'privacy' && ($tracking = (array) $theme->get('tracking')))
        <h2 class="hf">Cookies and tracking</h2>
        <p>With your permission, this site uses {{ collect(array_keys($tracking))->map(fn ($k) => \App\Storefront\Tracking::SERVICES[$k][0])->join(', ', ' and ') }} to measure our advertising and how the site is used. They only run if you accept cookies, and you can change your mind at any time with “Cookie settings” at the bottom of every page.</p>
    @endif
</x-sf.info>
