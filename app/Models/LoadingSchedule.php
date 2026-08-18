<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoadingSchedule extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'reference', 'shipping_method', 'origin', 'destination', 'cargo_cutoff_at', 'loading_at', 'estimated_departure_at', 'estimated_arrival_at', 'status', 'notification_version', 'published_at', 'customer_note', 'internal_note', 'created_by'];

    protected function casts(): array
    {
        return [
            'cargo_cutoff_at' => 'datetime', 'loading_at' => 'datetime',
            'estimated_departure_at' => 'datetime', 'estimated_arrival_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function notifications(): HasMany { return $this->hasMany(Notification::class); }
}
