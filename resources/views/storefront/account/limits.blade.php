@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Limits and breaks">
    <div class="w">
        <x-sf.account-nav active="limits" />
        <div class="two" style="align-items:start">
            <section class="card panel stack" style="--gap:14px">
                <h2 class="hf" style="font-size:20px">Monthly spending limit</h2>
                <p class="mu">Set the most you can spend on tickets in a calendar month. Lowering it works straight away; raising or removing it takes 24 hours.</p>
                <div class="row between"><span class="mu">Spent this month</span><b>{{ $M::format($spent) }}</b></div>
                <div class="row between"><span class="mu">Your limit</span><b>{{ $customer->monthly_limit_pence !== null ? $M::format($customer->monthly_limit_pence) : 'No limit' }}</b></div>
                @if ($customer->limit_change_after)
                    <div class="notice">Changing to {{ $customer->pending_limit_pence !== null ? $M::format($customer->pending_limit_pence) : 'no limit' }} on {{ \App\Support\LocalTime::human($customer->limit_change_after) }}.</div>
                @endif
                <form method="POST" action="{{ url('/account/limits') }}" class="stack" style="--gap:10px">
                    @csrf @method('PUT')
                    <x-sf.field name="limit" label="New monthly limit (£)" inputmode="decimal" placeholder="e.g. 50" hint="Enter 0 to stop all spending. Leave blank to remove your limit." />
                    <button class="btn" style="align-self:flex-start">Save limit</button>
                </form>
            </section>
            <section class="card panel stack" style="--gap:14px">
                <h2 class="hf" style="font-size:20px">Take a break</h2>
                <p class="mu">Stop yourself entering for a while. A break can’t be ended early. If you’re worried about how much you spend, <a class="link" href="{{ url('/responsible-play') }}">there’s free help</a>.</p>
                <form method="POST" action="{{ url('/account/break') }}" class="stack" style="--gap:10px" onsubmit="return confirm('Start a break? You won’t be able to end it early.')">
                    @csrf
                    <label for="period" class="sr-only">How long</label>
                    <select id="period" name="period" class="select">
                        <option value="1d">24 hours</option>
                        <option value="7d">7 days</option>
                        <option value="30d">30 days</option>
                        <option value="6m">6 months</option>
                    </select>
                    <button class="ghost" style="align-self:flex-start">Start my break</button>
                </form>
            </section>
        </div>
        <section class="card panel stack" style="--gap:12px;margin-top:18px">
            <h2 class="hf" style="font-size:20px">Close your account</h2>
            @if ($customer->isClosed())
                <p class="mu">Your account was closed on {{ \App\Support\LocalTime::human($customer->closed_at) }}. You can still see your tickets, orders and credit here.</p>
            @else
                <p class="mu">Close your account for good. You won’t be able to enter again and we won’t send you marketing. You can still sign in to see your tickets, orders and any site credit. To reopen it later you’d need to contact us.</p>
                <form method="POST" action="{{ url('/account/close') }}" class="stack" style="--gap:10px;max-width:360px">
                    @csrf
                    <x-sf.field name="confirm" label="Type CLOSE to confirm" autocomplete="off" />
                    <button class="ghost" style="align-self:flex-start">Close my account</button>
                </form>
            @endif
        </section>
        @if ($referralUrl)
            <section class="card panel glow stack" style="--gap:10px;margin-top:18px">
                <h2 class="hf" style="font-size:20px">Refer a friend</h2>
                <p class="mu">Share your link. When a friend signs up and their first order completes, you get {{ $M::format($operator->referral_reward_pence) }} site credit.</p>
                <div class="row wrap"><span class="mono" style="word-break:break-all">{{ $referralUrl }}</span><button type="button" class="ghost" data-copy="{{ $referralUrl }}">Copy link</button></div>
            </section>
        @endif
    </div>
</x-sf.layout>
