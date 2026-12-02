@props(['only' => null, 'caption' => null])
@php
    $fees = $content->feeTable();
    $rows = $only ? array_values(array_filter($fees['rows'], fn ($r) => $r['ours'] || in_array($r['label'], $only, true))) : $fees['rows'];
@endphp
<div class="tbl-wrap"><table class="tbl">
    @if ($caption)<caption class="sr-only">{{ $caption }}</caption>@endif
    <thead><tr><th scope="col">Paid orders a month</th>@foreach ($fees['volumes'] as $n)<th scope="col">{{ number_format($n) }}</th>@endforeach</tr></thead>
    <tbody>
        @foreach ($rows as $row)
            <tr @class(['ours' => $row['ours']])><th scope="row">{{ $row['label'] }}</th>@foreach ($row['costs'] as $c)<td>{{ \App\Pricing\Money::format($c) }}</td>@endforeach</tr>
        @endforeach
    </tbody>
</table></div>
<p class="su" style="font-size:13px;margin-top:10px">Monthly platform fees including VAT at 20%, worked out from each provider’s published prices, last checked {{ $content->pricesChecked() }}. Card processing is charged separately by your payment provider. Setup fees aren’t included.</p>
