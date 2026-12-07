<x-mail::message>
# Your refund

{{ $operator?->name }} has refunded part or all of order {{ $order->reference }}.

**Reason:** {{ $reason }}

@foreach ($lines as $line)
**{{ $line->competition->title }}**: {{ \App\Pricing\Money::format($line->refunded_pence) }}<br>
@if ($line->status === 'withdrawn')
These tickets have been cancelled.
@elseif ($line->refund_note)
Your tickets stay in the draw.
@endif

@endforeach

@if ($cardPence > 0)
**{{ \App\Pricing\Money::format($cardPence) }}** is on its way back to your card. Card refunds usually show within 3 to 5 working days.<br>
@endif
@if ($creditPence > 0)
**{{ \App\Pricing\Money::format($creditPence) }}** has been added to your account as site credit, ready to use now.<br>
@endif

<x-mail::button :url="$orderUrl">
View your order
</x-mail::button>

{{ $operator?->name }}
</x-mail::message>
