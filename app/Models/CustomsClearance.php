<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One importer's consignment passing through customs.
 *
 * Spanhaul has no feed from ICUMS, but the information already exists in the
 * hands of the person clearing the cargo. Recording it there, in the stages
 * the port uses, is what lets an importer see progress without phoning.
 */
class CustomsClearance extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'customer_id', 'shipment_batch_id', 'consolidation_id',
        'boe_number', 'ucr_number', 'manifest_number', 'bl_number',
        'clearing_agent_id', 'clearing_agent_name', 'clearing_agent_phone',
        'stage', 'risk_channel', 'currency', 'duty_assessed', 'duty_paid',
        'released_at', 'ready_for_collection_at',
        'collection_code', 'collection_point', 'collection_hours', 'collection_instructions',
        'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'duty_assessed' => 'decimal:2',
            'duty_paid' => 'decimal:2',
            'released_at' => 'datetime',
            'ready_for_collection_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ShipmentBatch::class, 'shipment_batch_id');
    }

    public function consolidation(): BelongsTo
    {
        return $this->belongsTo(Consolidation::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(CustomsClearanceEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function stageLabel(): string
    {
        return config('customs.stages.'.$this->stage, str_replace('_', ' ', (string) $this->stage));
    }

    /** Where this stage sits in the journey; 0 when the stage is unknown. */
    public function stagePosition(): int
    {
        $position = array_search($this->stage, array_keys(config('customs.stages', [])), true);

        return $position === false ? 0 : $position;
    }

    /** Everything from here on, for a progress strip on the importer's screen. */
    public function remainingStages(): array
    {
        $stages = config('customs.stages', []);
        $position = array_search($this->stage, array_keys($stages), true);

        return $position === false ? $stages : array_slice($stages, $position + 1, null, true);
    }
}
