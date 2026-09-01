<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppReadiness extends Model
{
    protected $table = 'whatsapp_readiness';

    protected $fillable = [
        'basic_test_accepted_at', 'launch_test_accepted_at', 'last_webhook_at',
        'login_template_approved_at', 'shipment_template_approved_at', 'billing_template_approved_at',
        'test_recipient_masked', 'test_message_ids', 'token_owner',
        'webhook_owner', 'template_owner', 'token_rotated_at',
        'next_token_rotation_at', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'basic_test_accepted_at' => 'datetime',
            'launch_test_accepted_at' => 'datetime',
            'last_webhook_at' => 'datetime',
            'login_template_approved_at' => 'datetime',
            'shipment_template_approved_at' => 'datetime',
            'billing_template_approved_at' => 'datetime',
            'test_message_ids' => 'array',
            'token_rotated_at' => 'datetime',
            'next_token_rotation_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate([]);
    }

    public function launchReady(): bool
    {
        return filled($this->token_owner)
            && filled($this->webhook_owner)
            && filled($this->template_owner)
            && $this->login_template_approved_at !== null
            && $this->shipment_template_approved_at !== null
            && $this->billing_template_approved_at !== null
            && $this->launch_test_accepted_at?->greaterThan(now()->subDays(30))
            && $this->last_webhook_at?->greaterThan(now()->subDays(30))
            && $this->next_token_rotation_at?->isFuture();
    }
}
