<x-mail::message>
@if ($event === 'joined')
# Welcome to the {{ $membership->plan->name }}!

Your first **{{ \App\Pricing\Money::format($membership->plan->credit_pence) }}** of site credit is in your account, ready to spend.

You’ll be charged {{ \App\Pricing\Money::format($membership->plan->price_pence) }} each month on {{ $membership->current_period_ends_at->timezone('Europe/London')->format('jS') }} and get your credit the same day. Cancel any time from your account.
@else
# Your membership has ended

Your {{ $membership->plan->name }} membership has been {{ $why }}. You won’t be charged again, and any site credit you have stays in your account.
@endif

<x-mail::button :url="$siteUrl.'/account/membership'">
Your membership
</x-mail::button>

{{ $operator?->name }}
</x-mail::message>
