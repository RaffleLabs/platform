<x-sf.layout title="My tickets">
    <div class="w">
        <x-sf.account-nav active="tickets" />
        @if (\App\Storefront\Push::configured())
            <section class="card panel row between app-card" style="flex-wrap:wrap;gap:12px;margin-bottom:18px">
                <div class="stack" style="--gap:2px">
                    <b class="hf" style="font-size:16px">Get the app</b>
                    <span class="mu" style="font-size:13px">Add {{ $operator->name }} to your home screen and get a notification when you win or a draw happens.</span>
                    <span class="mu" style="font-size:12px" data-push-hint hidden>On iPhone: tap Share, then Add to Home Screen, then open it from there.</span>
                </div>
                <button type="button" class="btn" data-push><x-sf.icon name="bell" :size="15" /><span data-push-label>Turn on notifications</span></button>
            </section>
        @endif
        @if ($theme->get('vip') || $theme->get('daily_spin'))
            <div class="acct-perks">
                @if ($theme->get('vip'))
                    @php($vip = \App\Storefront\VipLevel::for($customer, $theme))
                    <section class="card vip-card" data-in>
                        <div class="row between" style="--gap:10px">
                            <span class="vip-badge"><x-sf.icon name="crown" :size="18" /></span>
                            <span class="mu" style="font-size:12px">VIP level</span>
                        </div>
                        <b class="hf vip-name">{{ $vip['tier']['name'] }}</b>
                        @if ($vip['tier']['perk'])<p class="mu" style="font-size:13px">{{ $vip['tier']['perk'] }}</p>@endif
                        @if ($vip['next'])
                            <div class="bar"><i data-fill style="width:{{ max(2, $vip['progress']) }}%"></i></div>
                            <p style="font-size:12.5px">{{ \App\Pricing\Money::format($vip['next']['min_pence'] - $vip['spent_pence']) }} more in entries to reach <b>{{ $vip['next']['name'] }}</b></p>
                        @else
                            <p style="font-size:12.5px"><b>Top level.</b> Thanks for playing with us.</p>
                        @endif
                        <a class="link" style="font-size:12px" href="{{ url('/account/limits') }}">Set spending limits</a>
                    </section>
                @endif
                @if ($theme->get('daily_spin'))
                    <a href="{{ url('/spin') }}" class="card spin-mini" data-in>
                        <span class="spin-mini-wheel" aria-hidden="true"><x-sf.wheel :prizes="$theme->get('spin_prizes')" size="mini" /></span>
                        <span class="stack" style="--gap:4px"><b class="hf" style="font-size:18px">Daily free spin</b><span class="mu" style="font-size:13px">Spin once a day for free site credit.</span><span class="btn btn-sm">Spin now</span></span>
                    </a>
                @endif
            </div>
        @endif
        @if ($wins->isNotEmpty())
            <section class="card panel glow stack" style="--gap:10px;margin-bottom:18px">
                <h2 class="hf" style="font-size:20px">Your wins</h2>
                @foreach ($wins as $w)
                    <div class="row between wrap" style="border-top:1px solid var(--fr);padding-top:10px"><span><b>{{ $w->prize_name }}</b> <span class="mu">· {{ $w->competition?->title }} · ticket #{{ $w->ticket_number }}</span></span><span class="tag tag-tint">{{ ['unclaimed' => 'We’ll be in touch', 'claimed' => 'Claimed', 'paid' => 'Paid', 'forfeited' => 'Forfeited'][$w->claim_status] ?? $w->claim_status }}</span></div>
                @endforeach
            </section>
        @endif
        @forelse ($entries as $item)
            @php($c = $item['competition'])
            <section class="card panel stack" style="--gap:12px;margin-bottom:12px">
                <div class="row between wrap">
                    <a href="{{ url('/competitions/'.$c->slug) }}" class="hf" style="font-size:17px">{{ $c->title }}</a>
                    <span class="mu" style="font-size:13px">{{ in_array($c->status(), ['live', 'sold_out']) ? 'Closes '.\App\Support\LocalTime::human($c->closes_at) : ucfirst(str_replace('_', ' ', $c->status())) }}</span>
                </div>
                <div class="tickets">
                    @foreach ($item['tickets'] as $e)
                        <span @class(['ticket', 'won' => $e['won'] === true, 'lost' => $e['won'] === false])>#{{ $e['ticket'] }}@if ($e['won']) · {{ $e['prize']['name'] }}@endif</span>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="card panel" style="text-align:center;padding:48px"><p class="mu">You haven’t entered anything yet.</p><a href="{{ url('/competitions') }}" class="btn" style="margin-top:16px">Find a competition</a></div>
        @endforelse
    </div>
</x-sf.layout>
