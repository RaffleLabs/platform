@php($M = \App\Pricing\Money::class)
<x-sf.layout title="Orders">
    <div class="w">
        <x-sf.account-nav active="orders" />
        <div class="card" style="overflow-x:auto">
            <table class="table">
                <thead><tr><th>Order</th><th>Date</th><th>Competitions</th><th>Status</th><th style="text-align:right">Paid</th></tr></thead>
                <tbody>
                @forelse ($orders as $o)
                    <tr>
                        <td><a class="link" href="{{ url('/orders/'.$o->reference) }}">{{ $o->reference }}</a></td>
                        <td class="mu">{{ \App\Support\LocalTime::human($o->created_at) }}</td>
                        <td>{{ $o->lines->map(fn ($l) => $l->quantity.' × '.$l->competition?->title)->join(', ') }}</td>
                        <td>{{ ['fulfilled' => 'Complete', 'pending' => 'Awaiting payment', 'failed' => 'Not paid', 'cancelled' => 'Cancelled', 'paid' => 'Paid'][$o->status] ?? $o->status }}</td>
                        <td style="text-align:right">{{ $M::format($o->total_pence) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="mu" style="text-align:center;padding:32px">No orders yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:16px">{{ $orders->links() }}</div>
    </div>
</x-sf.layout>
