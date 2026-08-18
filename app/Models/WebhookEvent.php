<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    public $timestamps = false;
    protected $fillable = ['provider', 'event_key', 'payload', 'processed_at', 'created_at'];
    protected function casts(): array { return ['payload' => 'array', 'processed_at' => 'datetime', 'created_at' => 'datetime']; }
}
