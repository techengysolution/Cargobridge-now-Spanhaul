<?php

namespace App\Console\Commands;

use App\Models\IntegrationEvent;
use App\Models\WebhookDelivery;
use App\Services\WebhookDispatcher;
use Illuminate\Console\Command;

/**
 * Owner tool: send one event again to every active endpoint on its company
 * (slice 4). Appends fresh delivery attempts; the log is never rewritten.
 */
class ReplayWebhookEvent extends Command
{
    /** @var string */
    protected $signature = 'webhooks:replay {event : integration_events id}';

    /** @var string */
    protected $description = 'Re-deliver one integration event to every active endpoint on its company';

    public function handle(WebhookDispatcher $dispatcher): int
    {
        $which = (string) $this->argument('event');
        $event = IntegrationEvent::find($which);

        if ($event === null) {
            $this->error("no integration event #{$which}");

            return self::FAILURE;
        }

        $deliveries = $dispatcher->replay($event);

        if ($deliveries === []) {
            $this->warn("event #{$event->id} (company #{$event->company_id}) has no active endpoints; nothing was sent");

            return self::SUCCESS;
        }

        foreach ($deliveries as $delivery) {
            $line = "endpoint #{$delivery->credential_id} attempt {$delivery->attempt}: {$delivery->status}";

            if ($delivery->status === WebhookDelivery::STATUS_DELIVERED && $delivery->http_status !== null) {
                $line .= " (HTTP {$delivery->http_status})";
            } elseif ($delivery->error !== null) {
                $line .= " ({$delivery->error})";
            }

            $this->line($line);
        }

        return self::SUCCESS;
    }
}
