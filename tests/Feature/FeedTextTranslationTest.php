<?php

namespace Tests\Feature;

use App\Services\CustomerNotificationService;
use Tests\TestCase;

/**
 * Importer-facing labels follow the importer's language. Every group, hint and
 * channel label the notification settings show must have a Chinese entry.
 */
class FeedTextTranslationTest extends TestCase
{
    public function test_notification_labels_are_translated_to_chinese(): void
    {
        foreach (['package_updates', 'bills_payments', 'loading_schedule', 'problem_replies'] as $group) {
            $label = CustomerNotificationService::groupLabel($group);
            $this->assertNotSame($label, __($label, [], 'zh'), "No Chinese for group label: {$label}");

            $hint = CustomerNotificationService::groupHint($group);
            $this->assertNotSame($hint, __($hint, [], 'zh'), "No Chinese for hint: {$hint}");
        }

        // WhatsApp is a brand name and stays as it is in every language.
        foreach (['sms', 'app', 'email'] as $channel) {
            $label = CustomerNotificationService::channelLabel($channel);
            $this->assertNotSame($label, __($label, [], 'zh'), "No Chinese for channel: {$label}");
        }
    }
}
