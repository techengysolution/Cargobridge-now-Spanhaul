<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonitorSetting extends Model
{
    protected $fillable = [
        'enabled', 'alert_email', 'backup_path', 'alert_cooldown_minutes',
        'device_tested_at', 'device_tester', 'device_details', 'device_result',
        'device_notes', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'device_tested_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        $owner = User::query()->where('role', 'system_admin')->first();

        return self::query()->firstOrCreate([], [
            'enabled' => true,
            'alert_email' => $owner?->email,
            'backup_path' => rtrim((string) getenv('HOME'), '/').'/backups',
            'alert_cooldown_minutes' => 60,
        ]);
    }
}
