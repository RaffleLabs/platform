<x-mail::message>
# Congratulations, you’ve won!

Your ticket **#{{ $winner->ticket_number }}** in **{{ $competition?->title }}** has won **{{ $winner->prize_name }}**.

@if ($credited)
{{ \App\Pricing\Money::format($winner->prize_value_pence) }} has been added to your account as site credit, ready to spend.
@else
The {{ $operator?->name }} team will be in touch to arrange your prize. Keep an eye on your inbox (and your spam folder).
@endif

<x-mail::button :url="$accountUrl">
Go to your account
</x-mail::button>

{{ $operator?->name }}
</x-mail::message>
