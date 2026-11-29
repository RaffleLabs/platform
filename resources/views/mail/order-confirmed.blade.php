<x-mail::message>
# You’re in!

Thanks for your order with {{ $operator?->name }}. Here are your tickets.

@foreach ($lines as $item)
@php($line = $item['line'])
**{{ $line->competition->title }}**<br>
{{ $line->quantity }} {{ $line->quantity === 1 ? 'ticket' : 'tickets' }} · {{ \App\Pricing\Money::format($line->total_pence) }}<br>
@if ($line->status === 'entered')
Ticket {{ count($item['tickets']) === 1 ? 'number' : 'numbers' }}: {{ implode(', ', $item['tickets']) }}<br>
Your entry code: `{{ $line->owner_tag }}` (find it in the public entry list after the draw)
@else
We couldn’t enter these tickets ({{ $line->refused_reason }}), so {{ \App\Pricing\Money::format($line->total_pence) }} has gone back to your account as site credit.
@endif

@endforeach

@if ($order->credit_applied_pence > 0)
Site credit used: {{ \App\Pricing\Money::format($order->credit_applied_pence) }}<br>
@endif
**Paid: {{ \App\Pricing\Money::format($order->total_pence) }}** · Order {{ $order->reference }}

<x-mail::button :url="$orderUrl">
View your order
</x-mail::button>

Every draw is verified by Verity: after a draw you can check the result yourself from the competition page.

{{ $operator?->name }}
</x-mail::message>
