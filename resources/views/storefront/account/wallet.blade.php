@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Site credit">
    <div class="w">
        <x-sf.account-nav active="wallet" />
        @if ($cashOn)
            <section class="card panel stack" style="--gap:14px;margin-bottom:22px">
                <div class="row between" style="flex-wrap:wrap;gap:8px">
                    <div class="stack" style="--gap:2px"><span class="mu">Cash balance</span><b class="hf" style="font-size:28px">{{ $M::format($customer->cash_pence) }}</b></div>
                    @if ($withdrawals->isNotEmpty())<span class="notice" style="font-size:13px">{{ $M::format($withdrawals->sum('amount_pence')) }} on its way to your bank</span>@endif
                </div>
                <p class="mu" style="font-size:13px">Cash prizes from instant wins land here. Withdraw them to your bank, or move them to site credit to spend on entries.</p>
                @if ($customer->cash_pence > 0)
                    <details>
                        <summary class="link" style="cursor:pointer">Withdraw to my bank</summary>
                        <form method="POST" action="{{ url('/account/cash/withdraw') }}" class="stack" style="--gap:12px;margin-top:12px;max-width:460px">
                            @csrf
                            <x-sf.field name="amount" label="Amount (£)" inputmode="decimal" :value="number_format($customer->cash_pence / 100, 2, '.', '')" required />
                            <x-sf.field name="account_name" label="Name on the account" autocomplete="name" required />
                            <div class="two">
                                <x-sf.field name="sort_code" label="Sort code" inputmode="numeric" placeholder="12-34-56" required />
                                <x-sf.field name="account_number" label="Account number" inputmode="numeric" maxlength="8" required />
                            </div>
                            <p class="mu" style="font-size:12px">Your bank details are kept securely and deleted once you’ve been paid.</p>
                            <button class="btn" style="align-self:flex-start">Request withdrawal</button>
                        </form>
                    </details>
                    <form method="POST" action="{{ url('/account/cash/to-credit') }}" class="row" style="--gap:8px;flex-wrap:wrap">
                        @csrf
                        <label class="sr-only" for="to-credit">Amount to move to site credit</label>
                        <input id="to-credit" name="amount" class="input" style="width:120px;min-height:40px" inputmode="decimal" placeholder="£">
                        <button class="ghost">Move to site credit</button>
                    </form>
                    @error('amount')<p class="error">{{ $message }}</p>@enderror
                @endif
                @if ($cashTransactions->isNotEmpty())
                    <details>
                        <summary class="link" style="cursor:pointer">Cash history</summary>
                        <ul class="stack" style="--gap:6px;margin-top:10px;font-size:13px">
                            @foreach ($cashTransactions as $t)
                                <li class="row between"><span>{{ ['instant_win' => 'Instant win', 'withdrawal' => 'Withdrawal', 'withdrawal_returned' => 'Withdrawal returned', 'to_credit' => 'Moved to site credit', 'adjustment' => 'Adjustment'][$t->reason] ?? $t->reason }}@if ($t->note) <span class="mu">· {{ $t->note }}</span>@endif</span><b>{{ $t->amount_pence > 0 ? '+' : '−' }}{{ ltrim($M::format(abs($t->amount_pence)), '-') }}</b></li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>
            <h2 class="hf" style="font-size:18px;margin-bottom:8px">Site credit · {{ $M::format($customer->credit_pence) }}</h2>
        @endif
        <p class="mu" style="margin-bottom:14px">Credit from instant wins and refunds is used automatically at checkout.</p>
        <div class="card" style="overflow-x:auto">
            <table class="table table-stack">
                <thead><tr><th>Date</th><th>What</th><th style="text-align:right">Amount</th><th style="text-align:right">Balance</th></tr></thead>
                <tbody>
                @forelse ($transactions as $t)
                    <tr>
                        <td class="mu" data-label="Date">{{ \App\Support\LocalTime::human($t->created_at) }}</td>
                        <td data-label="What">{{ ['instant_win' => 'Instant win', 'order' => 'Spent on order', 'refund' => 'Refund', 'adjustment' => 'Adjustment', 'referral' => 'Refer a friend', 'daily_spin' => 'Daily free spin', 'import' => 'Moved from your old site', 'membership' => 'Members’ club'][$t->reason] ?? $t->reason }}@if ($t->note) <span class="mu">· {{ $t->note }}</span>@endif</td>
                        <td style="text-align:right;font-weight:700" data-label="Amount">{{ $t->amount_pence > 0 ? '+' : '−' }}{{ ltrim($M::format(abs($t->amount_pence)), '-') }}</td>
                        <td style="text-align:right" class="mu" data-label="Balance">{{ $M::format($t->balance_after_pence) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="mu table-empty" style="text-align:center;padding:32px">No credit yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:16px">{{ $transactions->links() }}</div>
    </div>
</x-sf.layout>
