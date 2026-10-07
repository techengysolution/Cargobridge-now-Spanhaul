<?php

namespace App\Console\Commands;

use App\Services\WebhookDispatcher;
use Illuminate\Console\Command;

/**
 * The one-minute heartbeat of the outbound webhook dispatcher (slice 4).
 * Delivers what is due right now; the rest keeps its backoff.
 */
class DispatchWebhooks extends Command
{
    /** @var string */
    protected $signature = 'webhooks:dispatch {--limit=200 : Maximum events to work through this run}';

    /** @var string */
    protected $description = 'Deliver queued integration events to customer webhook endpoints';

    public function handle(WebhookDispatcher $dispatcher): int
    {
        [$events, $attempts] = $dispatcher->dispatchDue((int) $this->option('limit'));

        $this->info("webhooks: {$events} event(s) worked, {$attempts} delivery attempt(s) made");

        return self::SUCCESS;
    }
}
