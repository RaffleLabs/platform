@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Membership">
    <div class="w">
        <x-sf.account-nav active="membership" />
        @if ($membership && $membership->isCurrent())
            <section class="card panel stack" style="--gap:12px;max-width:620px">
                <h2 class="hf" style="font-size:22px">{{ $membership->plan->name }}</h2>
                <p>{{ $M::format($membership->plan->price_pence) }} a month · {{ $M::format($membership->plan->credit_pence) }} site credit every month{{ $membership->card_last4 ? ' · card ending '.$membership->card_last4 : '' }}</p>
                @if ($membership->status === 'past_due')
                    <div class="notice bad">Your last payment didn’t go through. We’ll try again on {{ \App\Support\LocalTime::human($membership->current_period_ends_at) }}.</div>
                @endif
                @if ($membership->cancel_at_period_end)
                    <p class="mu">Cancelled: your membership ends on {{ $membership->current_period_ends_at->timezone('Europe/London')->format('j F Y') }} and you won’t be charged again.</p>
                    <form method="POST" action="{{ url('/account/membership/resume') }}">@csrf<button class="btn">Keep my membership</button></form>
                @else
                    <p class="mu">Next payment and credit: {{ $membership->current_period_ends_at->timezone('Europe/London')->format('j F Y') }}.</p>
                    <form method="POST" action="{{ url('/account/membership/cancel') }}" onsubmit="return confirm('Cancel your membership? You keep it until the end of this month.')">@csrf<button class="ghost">Cancel membership</button></form>
                @endif
            </section>
        @else
            <section class="card panel stack" style="--gap:12px;max-width:620px">
                @if ($membership?->status === 'pending' && $membership->gateway !== 'test' && $membership->created_at->gt(now()->subDays(2)))
                    <p class="mu">We’re confirming your first payment for {{ $membership->plan->name }}. You’ll get an email as soon as you’re in.</p>
                @else
                    <p class="mu">You’re not a member{{ $membership && $membership->status !== 'pending' ? ' any more' : '' }}.</p>
                @endif
                @if ($hasPlans)<a href="{{ url('/members') }}" class="btn" style="align-self:flex-start">See the members’ club</a>@endif
            </section>
        @endif
    </div>
</x-sf.layout>
