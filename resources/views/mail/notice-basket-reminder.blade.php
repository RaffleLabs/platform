<x-mail::message>
# Still thinking about it?

You left these in your basket:

@foreach ($lines as $l)
**{{ $l['title'] }}** · {{ $l['quantity'] }} {{ $l['quantity'] === 1 ? 'ticket' : 'tickets' }} · closes {{ $l['closes'] }}<br>
@endforeach

<x-mail::button :url="$siteUrl.'/basket'">
Go to my basket
</x-mail::button>

18+ · Free postal entry available · [Stop these emails]({{ $unsubscribeUrl }})

{{ $operator?->name }}
</x-mail::message>
