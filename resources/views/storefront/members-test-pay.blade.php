<x-sf.layout title="Test payment">
    <div class="w form-narrow" style="padding-top:56px">
        <div class="card panel glow stack" style="--gap:16px;text-align:center">
            <span class="tag" style="align-self:center;background:#f59e0b;color:#111">Test mode</span>
            <h1 class="hf" style="font-size:26px">Join the {{ $membership->plan->name }}</h1>
            <p class="mu">This site is in test mode, so no card is charged. Choose what happens to the first {{ \App\Pricing\Money::format($membership->plan->price_pence) }} monthly payment.</p>
            <form method="POST" class="stack" style="--gap:10px">
                @csrf
                <button name="outcome" value="pay" class="btn btn-lg btn-block">Pay {{ \App\Pricing\Money::format($membership->plan->price_pence) }}</button>
                <button name="outcome" value="decline" class="ghost btn-block">Decline the payment</button>
            </form>
        </div>
    </div>
</x-sf.layout>
