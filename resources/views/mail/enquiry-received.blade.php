<x-mail::message>
# {{ \App\Models\Enquiry::TYPES[$enquiry->type] ?? $enquiry->type }} enquiry

<x-mail::table>
| | |
|:--|:--|
| Name | {{ $enquiry->first_name }} {{ $enquiry->last_name }} |
| Email | {{ $enquiry->email }} |
@if ($enquiry->phone)| Phone | {{ $enquiry->phone }} |
@endif
@if ($enquiry->company)| Company | {{ $enquiry->company }} |
@endif
@if ($enquiry->website)| Website | {{ $enquiry->website }} |
@endif
@if ($enquiry->volume)| Monthly volume | {{ $enquiry->volume }} |
@endif
| From | {{ $enquiry->page }} |
</x-mail::table>

@if ($enquiry->message)
{{ $enquiry->message }}
@endif

Reply to this email to answer them directly.
</x-mail::message>
