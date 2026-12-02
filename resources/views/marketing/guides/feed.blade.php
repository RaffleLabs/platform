@php
    use App\Marketing\MarketingContent as MC;
    $rfc = fn (string $d) => \Illuminate\Support\Carbon::parse($d, 'Europe/London')->setTime(9, 0)->toRfc2822String();
    $latest = $guides->max(fn ($g) => $g['updated']);
@endphp
{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
    <title>RaffleLabs guides for competition businesses</title>
    <link>{{ $base }}/guides/</link>
    <atom:link href="{{ $base }}/guides/feed.xml" rel="self" type="application/rss+xml" />
    <description>Plain-English guides for UK prize competition and raffle businesses, from RaffleLabs: starting up, the licence question, payments, Meta approval, costs and marketing.</description>
    <language>en-gb</language>
    <lastBuildDate>{{ $rfc($latest) }}</lastBuildDate>
@foreach ($guides as $slug => $g)
    <item>
        <title>{{ $g['h1'] }}</title>
        <link>{{ $base }}/guides/{{ $slug }}/</link>
        <guid isPermaLink="true">{{ $base }}/guides/{{ $slug }}/</guid>
        <pubDate>{{ $rfc($g['published']) }}</pubDate>
        <description>{{ MC::plain($g['answer']) }}</description>
    </item>
@endforeach
</channel>
</rss>
