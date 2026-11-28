@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Site credit">
    <div class="w">
        <x-sf.account-nav active="wallet" />
        <p class="mu" style="margin-bottom:14px">Credit from instant wins and refunds is used automatically at checkout.</p>
        <div class="card" style="overflow-x:auto">
            <table class="table">
                <thead><tr><th>Date</th><th>What</th><th style="text-align:right">Amount</th><th style="text-align:right">Balance</th></tr></thead>
                <tbody>
                @forelse ($transactions as $t)
                    <tr>
                        <td class="mu">{{ \App\Support\LocalTime::human($t->created_at) }}</td>
                        <td>{{ ['instant_win' => 'Instant win', 'order' => 'Spent on order', 'refund' => 'Refund', 'adjustment' => 'Adjustment', 'referral' => 'Refer a friend'][$t->reason] ?? $t->reason }}@if ($t->note) <span class="mu">· {{ $t->note }}</span>@endif</td>
                        <td style="text-align:right;font-weight:700">{{ $t->amount_pence > 0 ? '+' : '−' }}{{ ltrim($M::format(abs($t->amount_pence)), '-') }}</td>
                        <td style="text-align:right" class="mu">{{ $M::format($t->balance_after_pence) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="mu" style="text-align:center;padding:32px">No credit yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:16px">{{ $transactions->links() }}</div>
    </div>
</x-sf.layout>
