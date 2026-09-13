<x-mail::message>
# Thanks — your request is in

Hi {{ $enquiry->contact_name }},

We have your note about **{{ $enquiry->company_name }}** and a real person on the
Techengy team will answer it personally. Serious enquiries get a reply within
one business day, usually far sooner.

<x-mail::panel>
**What you asked us to look at:**  \
{{ $enquiry->message ?: 'A workflow review for ' . $enquiry->company_name . '.' }}

**Reference for this enquiry:** {{ $enquiry->id }} — quote it in any reply and we
pick up exactly where you left off.
</x-mail::panel>

## What happens next

1. We review your volume ({{ str_replace('_', ' ', (string) $enquiry->monthly_shipments ?: 'not stated' }})
   and how you run shipments today.
2. We come back with a straight answer: what Spanhaul would change for you,
   what it costs, and what it would take to trial it. No pressure, no jargon.
3. If it fits, we set up your company on the same system your importers
   already use to track cargo.

Questions in the meantime? Just reply to this email — it reaches the team
directly.

<x-mail::button :url="route('marketing.pricing')">
See pricing while you wait
</x-mail::button>

Talk soon,<br>
The Techengy Solutions team<br>
info@techengysolutions.com
</x-mail::message>
