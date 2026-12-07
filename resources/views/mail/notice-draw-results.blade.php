<x-mail::message>
@if ($won)
# You’ve won!

Your ticket in **{{ $competition->title }}** was drawn. We’ll be in touch about your prize, so keep an eye on your inbox.
@else
# The {{ $competition->title }} draw has happened

You didn’t win this time, but thanks for entering.
@endif

@foreach ($winners as $w)
**{{ $w['prize'] }}:** ticket #{{ $w['ticket'] }}{{ $w['name'] ? ' · '.$w['name'] : '' }}<br>
@endforeach

<x-mail::button :url="$verifyUrl">
Check the draw yourself
</x-mail::button>

@if (! $won && $next)
**Still time to win:** {{ $next }}. [See what’s live]({{ $siteUrl }}/competitions)
@endif

{{ $operator?->name }}
</x-mail::message>
