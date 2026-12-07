@props(['active'])
<div class="page-head stack" style="--gap:16px">
    @if ($block = $customer->entryBlock())
        <div class="notice">{{ $block }}</div>
    @endif
    <div class="row between wrap">
        <div class="stack" style="--gap:4px"><span class="lab">My account</span><h1 class="hf page-title">Hi {{ $customer->first_name }}</h1></div>
        <div class="card" style="padding:12px 16px"><span class="mu" style="font-size:12px">Site credit</span><br><b class="hf bc" style="font-size:22px">{{ \App\Pricing\Money::format($customer->credit_pence) }}</b></div>
    </div>
    <nav class="seg" aria-label="Account">
        <a href="{{ url('/account') }}" @class(['on' => $active === 'tickets'])>My tickets</a>
        <a href="{{ url('/account/orders') }}" @class(['on' => $active === 'orders'])>Orders</a>
        <a href="{{ url('/account/wallet') }}" @class(['on' => $active === 'wallet'])>Credit</a>
        @if (\App\Models\Tenant\MembershipPlan::where('is_active', true)->exists() || \App\Models\Tenant\Membership::where('customer_id', auth('customer')->id())->exists())
            <a href="{{ url('/account/membership') }}" @class(['on' => $active === 'membership'])>Membership</a>
        @endif
        <a href="{{ url('/account/details') }}" @class(['on' => $active === 'details'])>Details</a>
        <a href="{{ url('/account/limits') }}" @class(['on' => $active === 'limits'])>Limits &amp; breaks</a>
        <form method="POST" action="{{ url('/logout') }}" style="display:contents">@csrf<button>Sign out</button></form>
    </nav>
</div>
