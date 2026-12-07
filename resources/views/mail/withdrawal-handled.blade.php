<x-mail::message>
@if ($withdrawal->status === 'paid')
# Your withdrawal is on its way

We’ve paid **{{ \App\Pricing\Money::format($withdrawal->amount_pence) }}** to your bank. It usually arrives within a few hours, and always within 3 working days.
@else
# About your withdrawal

We couldn’t pay your withdrawal of **{{ \App\Pricing\Money::format($withdrawal->amount_pence) }}**, so it’s back in your cash balance.

**Why:** {{ $withdrawal->note }}
@endif

<x-mail::button :url="$walletUrl">
View your balance
</x-mail::button>

{{ $operator?->name }}
</x-mail::message>
