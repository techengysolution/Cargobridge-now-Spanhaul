<?php

namespace App\Mail;

use App\Models\SalesEnquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Honest receipt for a submitted sales enquiry. Sent to the person who
 * filled the form, queued so a slow mail path can never stall the visitor.
 */
class SalesEnquiryAutoAck extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public SalesEnquiry $enquiry)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "We have your Spanhaul request — {$this->enquiry->company_name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.sales-enquiry-autoack',
        );
    }
}
