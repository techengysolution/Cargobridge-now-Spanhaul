<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemMonitorRun extends Model
{
    protected $fillable = [
        'status', 'checks', 'failure_count', 'alert_sent_at', 'alert_error',
    ];

    protected function casts(): array
    {
        return [
            'checks' => 'array',
            'alert_sent_at' => 'datetime',
        ];
    }
}
