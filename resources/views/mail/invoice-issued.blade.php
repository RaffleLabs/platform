@php($M = \App\Pricing\Money::class)
<x-mail::message>
# Invoice {{ $invoice->number }}

Here’s your RaffleLabs bill for {{ $invoice->operator->name }}, {{ $invoice->period_start->format('j F') }} to {{ $invoice->period_end->format('j F Y') }}.

<x-mail::table>
| | |
|:--|--:|
@if ($invoice->monthly_pence > 0)| Platform | {{ $M::format($invoice->monthly_pence) }} |
@endif
| {{ number_format($invoice->orders_count) }} paid {{ $invoice->orders_count === 1 ? 'order' : 'orders' }} at {{ $M::format($invoice->per_order_pence) }} | {{ $M::format($invoice->order_fees_pence) }} |
| **Total** | **{{ $M::format($invoice->total_pence) }}** |
</x-mail::table>

@if ($hasCard)
We’ll take this from your saved card in the next few hours.
@else
Please add a card so we can take payment.
@endif

<x-mail::button :url="$billingUrl">View billing</x-mail::button>

{{ \App\Models\PlatformSetting::get('prices_include_vat', true) ? 'Prices include VAT.' : 'Prices exclude VAT.' }}
</x-mail::message>
