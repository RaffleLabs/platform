<x-mail::message>
# Closing soon

These competitions close in the next few hours:

@foreach ($competitions as $c)
**[{{ $c['title'] }}]({{ $c['url'] }})** · {{ $c['price'] }} · closes {{ $c['closes'] }}<br>
@endforeach

<x-mail::button :url="$siteUrl.'/competitions'">
Get your tickets
</x-mail::button>

18+ · Free postal entry available · [Stop these emails]({{ $unsubscribeUrl }})

{{ $operator?->name }}
</x-mail::message>
