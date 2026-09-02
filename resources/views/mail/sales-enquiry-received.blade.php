<x-mail::message>
# New workflow-review request

A shipping-company prospect submitted the Spanhaul sales form.

<x-mail::panel>
**Company:** {{ $enquiry->company_name }}  
**Contact:** {{ $enquiry->contact_name }}{{ $enquiry->role ? ' · '.$enquiry->role : '' }}  
**Email:** {{ $enquiry->work_email }}  
**Phone:** {{ $enquiry->phone }}  
**Monthly packages:** {{ str_replace('_', '–', $enquiry->monthly_shipments) }}  
**Current process:** {{ $enquiry->current_process ? str_replace('_', ' ', $enquiry->current_process) : 'Not supplied' }}
</x-mail::panel>

@if ($enquiry->message)
## What they want us to understand

{!! nl2br(e($enquiry->message)) !!}
@endif

## First-touch attribution

**Source:** {{ $enquiry->utm_source ?: $enquiry->source }}  
**Medium:** {{ $enquiry->utm_medium ?: 'Not tagged' }}  
**Campaign:** {{ $enquiry->utm_campaign ?: 'Not tagged' }}  
**CTA / content:** {{ $enquiry->utm_content ?: 'Not tagged' }}  
**Landing page:** {{ $enquiry->landing_page ?: 'Not recorded' }}

<x-mail::button :url="route('owner.sales-enquiries.index')">
Open the sales inbox
</x-mail::button>

Replying to this email addresses the prospect directly. Handle these contact details only for the requested sales conversation and according to the Spanhaul privacy notice.

Thanks,  
Spanhaul
</x-mail::message>
