<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recorded step on a consignment's way through customs.
 *
 * Append-only by design: a correction is a new row carrying a note, so the
 * story the importer was told can always be reconstructed exactly as it was
 * told, even after somebody fixes a mistake.
 */
class CustomsClearanceEvent extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = [
        'company_id', 'customs_clearance_id', 'stage', 'from_stage', 'note',
        'source', 'actor_user_id', 'actor_name', 'notified_channels', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'notified_channels' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function clearance(): BelongsTo
    {
        return $this->belongsTo(CustomsClearance::class, 'customs_clearance_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function stageLabel(): string
    {
        return config('customs.stages.'.$this->stage, str_replace('_', ' ', (string) $this->stage));
    }
}
