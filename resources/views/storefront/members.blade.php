@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Members’ club" description="Join the {{ $operator->name }} members’ club: site credit every month, for less.">
    <div class="w">
        <div class="page-head stack" style="--gap:6px">
            <h1 class="hf page-title">Members’ club</h1>
            <p class="mu" style="max-width:620px">Pay monthly and get more than you pay in site credit every month, ready to spend on any competition. Cancel any time from your account.</p>
        </div>
        @if ($errors->has('plan'))<div class="notice bad" role="alert" style="margin-bottom:18px">{{ $errors->first('plan') }}</div>@endif
        @if ($current)
            <div class="notice" style="margin-bottom:18px">You’re a member on the <b>{{ $current->plan->name }}</b> plan. <a class="link" href="{{ url('/account/membership') }}">Manage your membership</a></div>
        @endif
        <div class="member-plans">
            @foreach ($plans as $plan)
                <section class="card panel stack member-plan" style="--gap:12px">
                    <h2 class="hf" style="font-size:22px">{{ $plan->name }}</h2>
                    <div><b class="hf" style="font-size:34px">{{ $M::format($plan->price_pence) }}</b> <span class="mu">a month</span></div>
                    <p class="bc" style="font-weight:700">{{ $M::format($plan->credit_pence) }} site credit every month</p>
                    @if ($plan->credit_pence > $plan->price_pence)<p class="mu" style="font-size:13px">That’s {{ $M::format($plan->credit_pence - $plan->price_pence) }} extra each month.</p>@endif
                    @if ($plan->description)<p class="mu" style="font-size:14px">{{ $plan->description }}</p>@endif
                    @if (! $current && $supported)
                        @auth('customer')
                            <form method="POST" action="{{ url('/members/'.$plan->id.'/join') }}">@csrf<button class="btn btn-block">Join for {{ $M::format($plan->price_pence) }}</button></form>
                        @else
                            <a href="{{ url('/register') }}" class="btn btn-block">Create an account to join</a>
                        @endauth
                    @endif
                </section>
            @endforeach
        </div>
        <ul class="mu stack" style="--gap:6px;font-size:13px;margin-top:24px;max-width:720px">
            <li>Your card is charged each month on the day you joined, and the credit is added straight away.</li>
            <li>Cancel any time in My account → Membership: you keep it until the end of the month you’ve paid for.</li>
            <li>Membership counts towards any monthly spending limit you set, and stops if you take a break. 18+ only.</li>
            <li>Site credit can only be used for entries on this site and can’t be withdrawn as cash.</li>
        </ul>
    </div>
</x-sf.layout>
