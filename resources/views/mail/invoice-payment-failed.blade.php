@php($M = \App\Pricing\Money::class)
<x-mail::message>
# We couldn’t take payment

We tried to take {{ $M::format($invoice->total_pence) }} for invoice {{ $invoice->number }} ({{ $invoice->operator->name }}), but it didn’t go through: {{ $invoice->last_error }}

@if ($willRetry)
We’ll try again in {{ \App\Billing\ChargeInvoices::RETRY_DAYS }} days. If your card has changed, please add the new one before then.
@else
We won’t try this card again. Please add a new card, or get in touch and we’ll sort it out with you.
@endif

<x-mail::button :url="$billingUrl">Update your card</x-mail::button>
</x-mail::message>
