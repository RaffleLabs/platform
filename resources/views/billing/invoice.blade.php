@php($M = \App\Pricing\Money::class)
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Invoice {{ $invoice->number }} | RaffleLabs</title>
    <style>
        * { box-sizing: border-box; }
        body { font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #16181d; background: #f4f5f7; margin: 0; padding: 32px 16px; }
        .sheet { max-width: 760px; margin: 0 auto; background: #fff; border-radius: 14px; padding: 40px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .top { display: flex; justify-content: space-between; gap: 24px; flex-wrap: wrap; }
        h1 { font-size: 28px; margin: 0 0 4px; }
        .mu { color: #5b6170; }
        .pill { display: inline-block; padding: 3px 10px; border-radius: 99px; font-size: 13px; font-weight: 600; }
        .paid { background: #dcfce7; color: #166534; } .due, .failed { background: #fef3c7; color: #92400e; } .void { background: #e5e7eb; color: #374151; }
        table { width: 100%; border-collapse: collapse; margin-top: 28px; }
        th, td { text-align: left; padding: 10px 0; border-bottom: 1px solid #e4e6eb; }
        td.n, th.n { text-align: right; }
        tr.total td { font-weight: 700; font-size: 17px; border-bottom: 0; }
        .cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-top: 28px; }
        .actions { max-width: 760px; margin: 0 auto 16px; display: flex; gap: 12px; }
        .actions a, .actions button { font: inherit; color: #16181d; background: #fff; border: 1px solid #d5d8de; border-radius: 10px; padding: 8px 14px; text-decoration: none; cursor: pointer; }
        @media print { body { background: #fff; padding: 0; } .sheet { box-shadow: none; padding: 0; } .actions { display: none; } }
    </style>
</head>
<body>
    <div class="actions"><a href="/sites/{{ $operator->slug }}/billing">← Back to billing</a><button type="button" onclick="window.print()">Print or save as PDF</button></div>
    <main class="sheet">
        <div class="top">
            <div>
                <h1>Invoice</h1>
                <div class="mu">{{ $invoice->number }}</div>
                <div style="margin-top:8px"><span class="pill {{ $invoice->status }}">{{ ['paid' => 'Paid', 'due' => 'Due', 'failed' => 'Payment failed', 'void' => 'Cancelled'][$invoice->status] ?? $invoice->status }}</span></div>
            </div>
            <div style="text-align:right">
                <strong>RaffleLabs</strong><br>
                <span class="mu">{{ $company['legal_name'] }}<br>{{ $company['address'] }}<br>Company no. {{ $company['company_number'] }}<br>{{ $company['email'] }}</span>
            </div>
        </div>

        <div class="cols">
            <div>
                <div class="mu">Billed to</div>
                <strong>{{ $operator->legal_name ?: $operator->name }}</strong><br>
                @if ($operator->postal_address)<span class="mu" style="white-space:pre-line">{{ $operator->postal_address }}</span><br>@endif
                @if ($operator->contact_email)<span class="mu">{{ $operator->contact_email }}</span>@endif
            </div>
            <div>
                <div class="mu">Period</div>
                <strong>{{ $invoice->period_start->format('j F Y') }} to {{ $invoice->period_end->format('j F Y') }}</strong><br>
                <span class="mu">Issued {{ $invoice->created_at->setTimezone(config('platform.timezone'))->format('j F Y') }}@if ($invoice->paid_at) · Paid {{ $invoice->paid_at->setTimezone(config('platform.timezone'))->format('j F Y') }}@endif</span>
            </div>
        </div>

        <table>
            <thead><tr><th>Description</th><th class="n">Amount</th></tr></thead>
            <tbody>
                @if ($invoice->monthly_pence > 0)
                    <tr><td>RaffleLabs platform: {{ $operator->name }}</td><td class="n">{{ $M::format($invoice->monthly_pence) }}</td></tr>
                @endif
                <tr><td>{{ number_format($invoice->orders_count) }} paid {{ $invoice->orders_count === 1 ? 'order' : 'orders' }} at {{ $M::format($invoice->per_order_pence) }} each</td><td class="n">{{ $M::format($invoice->order_fees_pence) }}</td></tr>
                <tr class="total"><td>Total</td><td class="n">{{ $M::format($invoice->total_pence) }}</td></tr>
            </tbody>
        </table>
        <p class="mu" style="margin-top:20px;font-size:13px">{{ $vatInclusive ? 'Prices include VAT.' : 'Prices exclude VAT.' }} Paid orders are card payments taken on your site; free postal entries and orders paid entirely with site credit aren’t charged.</p>
    </main>
</body>
</html>
