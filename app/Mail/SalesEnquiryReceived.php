<?php

namespace App\Mail;

use App\Models\SalesEnquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SalesEnquiryReceived extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public SalesEnquiry $enquiry) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->enquiry->work_email, $this->enquiry->contact_name)],
            subject: 'New Spanhaul workflow review request — '.$this->enquiry->company_name,
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.sales-enquiry-received');
    }

    public function attachments(): array
    {
        return [];
    }
}
