<?php

namespace App\Mail;

use App\Models\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * One customer update, by email.
 *
 * The same words the importer would have read in their portal or received by
 * text, in a plain transactional email: who it is from, what happened, and the
 * link that lands them on their own consignment. No tracking pixels, no
 * marketing, nothing that could be mistaken for a newsletter — an importer
 * should be able to read it in a preview pane and know what happened.
 */
class CustomerUpdate extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Notification $notification) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine(),
        );
    }

    public function content(): Content
    {
        $package = $this->notification->package;

        return new Content(
            view: 'mail.customer-update',
            with: [
                // Not 'message': Blade hands every mail view the Illuminate\Mail\Message
                // object under that name, and the mailable's own words would be lost.
                'body' => (string) $this->notification->rendered_message,
                'locale' => (string) ($this->notification->rendered_locale ?: config('app.fallback_locale', 'en')),
                'reference' => $package?->internal_package_id ?: $package?->courier_tracking_number,
                'tracking' => $package?->courier_tracking_number,
                'company' => $this->notification->company?->name,
                'supportEmail' => $this->notification->company?->support_email
                    ?: $this->notification->company?->contact_email
                    ?: config('mail.from.address'),
                'supportPhone' => $this->notification->company?->support_phone
                    ?: $this->notification->company?->contact_phone,
                'link' => $package?->courier_tracking_number
                    ? 'https://'.preg_replace('#^https?://#', '', (string) config('portals.customer_domain')).'/track?q='.urlencode((string) $package->courier_tracking_number)
                    : 'https://'.preg_replace('#^https?://#', '', (string) config('portals.customer_domain')).'/track',
            ],
        );
    }

    /**
     * The subject names the consignment where there is one, so an importer with
     * several shipments can tell at a glance which email is about which.
     */
    private function subjectLine(): string
    {
        $package = $this->notification->package;
        $reference = $package?->internal_package_id ?: $package?->courier_tracking_number;

        $event = str_replace(['notifications.', '_'], ['', ' '], (string) $this->notification->event_type);

        return $reference
            ? ucfirst($event).' — '.$reference
            : 'Shipment update';
    }
}
