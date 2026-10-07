<?php

namespace App\Console\Commands;

use App\Models\ApiCredential;
use App\Models\WebhookDelivery;
use App\Services\WebhookDispatcher;
use Illuminate\Console\Command;

/**
 * Owner tool: prove that one registered endpoint receives signed deliveries
 * (slice 4). Sends a webhook.test event — a real outbox row, replayable.
 */
class TestWebhook extends Command
{
    /** @var string */
    protected $signature = 'webhooks:test {credential : api_credentials id or name}';

    /** @var string */
    protected $description = 'Send a webhook.test event to one registered endpoint';

    public function handle(WebhookDispatcher $dispatcher): int
    {
        $which = (string) $this->argument('credential');

        $credential = ApiCredential::query()
            ->where('id', $which)
            ->orWhere('name', $which)
            ->first();

        if ($credential === null) {
            $this->error("no api credential with id or name '{$which}'");

            return self::FAILURE;
        }

        if (trim((string) $credential->webhook_url) === '') {
            $this->error("credential '{$credential->name}' has no webhook_url registered");

            return self::FAILURE;
        }

        $delivery = $dispatcher->test($credential);

        if ($delivery === null || $delivery->status === WebhookDelivery::STATUS_PENDING) {
            $this->warn('no new attempt was made (still cooling off from a previous one)');

            return self::FAILURE;
        }

        if ($delivery->status === WebhookDelivery::STATUS_DELIVERED) {
            $this->info("delivered: HTTP {$delivery->http_status} (attempt {$delivery->attempt})");

            return self::SUCCESS;
        }

        $this->error("{$delivery->status}: ".($delivery->error !== null ? $delivery->error : 'HTTP '.(string) $delivery->http_status)." (attempt {$delivery->attempt})");

        return self::FAILURE;
    }
}
