<x-mail::message>
# Hi {{ $customer->first_name }},

{{ $operator?->name }} has moved to a new website. Your account has come with us{{ $balancePence > 0 ? ', along with your balance' : '' }}.

@if ($balancePence > 0)
**Your balance: {{ \App\Pricing\Money::format($balancePence) }}** of site credit, ready to use.
@endif

Passwords can’t be moved for security reasons, so please choose a new one to sign in.

<x-mail::button :url="$link">
Set my password
</x-mail::button>

The link works for {{ $days }} days. After that, use “Forgot password” on the sign-in page.

{{ $operator?->name }}
</x-mail::message>
