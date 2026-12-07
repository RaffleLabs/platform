<x-mail::message>
# Welcome, {{ $customer->first_name }}!

Thanks for joining {{ $operator?->name }}. Here’s how it works:

- **Pick a competition** and choose how many tickets you want.
- **Instant wins** are revealed straight after you pay, and prizes go into your account.
- **Every draw is verified**: after each draw you can check the result yourself from the competition page.
- There’s always a **free way to enter** by post: see the free entry page on our site.

<x-mail::button :url="$siteUrl.'/competitions'">
See what’s live
</x-mail::button>

You can set a monthly spending limit or take a break any time from your account.

{{ $operator?->name }}
</x-mail::message>
