<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Package extends Model
{
    /**
     * The one true package vocabulary, in workflow order. Every screen —
     * staff packages, batches, owner shipments, customer tracking — must
     * show these and only these, so the same word means the same thing
     * everywhere. Exception statuses end the normal journey.
     */
    public const STATUSES = [
        'package_expected',
        'received_verified_china',
        'loaded_for_shipment',
        'departed_china',
        'in_transit',
        'arrived_ghana',
        'customs_clearance',
        'ready_for_collection',
        'delivered',
    ];

    public const EXCEPTION_STATUSES = [
        'unidentified_package',
        'discrepancy_reported',
        'damaged_package',
    ];
    use BelongsToCompany, HasFactory;

    protected $fillable = ['company_id', 'customer_id', 'warehouse_id', 'shipment_batch_id', 'consolidation_id', 'secure_token', 'internal_package_id', 'courier_tracking_number', 'shipping_mark', 'supplier', 'description', 'expected_quantity', 'expected_weight', 'received_quantity', 'quantity_unit', 'shipping_method', 'declared_value', 'declared_currency', 'actual_weight', 'length_cm', 'width_cm', 'height_cm', 'condition', 'current_status', 'warehouse_location', 'details_completed_at', 'details_source', 'details_completed_by', 'customer_notes', 'internal_notes', 'expected_at', 'received_at', 'completed_at', 'received_by',
        'collected_by_name', 'collected_by_phone', 'collected_by_relation', 'collected_at'];

    /**
         * Volume in cubic metres. Dimensions are per carton in centimetres;
         * the carton count is the received quantity when known, otherwise the
         * expected quantity, otherwise one.
         */
    /**
     * The same volume rule as getCbmAttribute(), as SQL, for reports that
     * group thousands of rows and cannot load them into PHP.
     *
     * It is written here — beside the accessor — on purpose: the two must
     * always agree, and a test sums a fixture both ways to prove they do.
     * Two differences from ordinary arithmetic had to be handled:
     *   - the carton count follows `?:` (0 falls through to the expected
     *     quantity), not `??`, so zero is not a valid carton count;
     *   - dividing by 1000000.0 keeps SQLite from doing integer division,
     *     which would report every carton as zero volume.
     */
    public static function volumeExpression(string $table = ''): string
    {
        $prefix = $table === '' ? '' : $table.'.';
        $cartons = "case when coalesce({$prefix}received_quantity, 0) > 0 then {$prefix}received_quantity"
            ." when coalesce({$prefix}expected_quantity, 0) > 0 then {$prefix}expected_quantity else 1 end";

        return "case when {$prefix}length_cm is null or {$prefix}width_cm is null or {$prefix}height_cm is null then 0"
            ." else ({$prefix}length_cm * {$prefix}width_cm * {$prefix}height_cm) / 1000000.0 * ({$cartons}) end";
    }

    public function getCbmAttribute(): float
    {
        if (! $this->length_cm || ! $this->width_cm || ! $this->height_cm) {
            return 0.0;
        }

        $cartons = (int) ($this->received_quantity ?: $this->expected_quantity ?: 1);

        return round(((float) $this->length_cm * (float) $this->width_cm * (float) $this->height_cm) / 1000000 * max(1, $cartons), 3);
    }

    protected function casts(): array
    {
        return ['expected_at' => 'datetime', 'received_at' => 'datetime', 'completed_at' => 'datetime', 'details_completed_at' => 'datetime', 'collected_at' => 'datetime', 'declared_value' => 'decimal:2', 'actual_weight' => 'decimal:2', 'expected_weight' => 'decimal:2'];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function batch(): BelongsTo { return $this->belongsTo(ShipmentBatch::class, 'shipment_batch_id'); }
    public function consolidation(): BelongsTo
    {
        return $this->belongsTo(Consolidation::class);
    }

    /** The person who finished the weight and measurements, when it is known. */
    public function detailsCompletedBy(): BelongsTo { return $this->belongsTo(User::class, 'details_completed_by'); }

    /** The person who verified the carton at the receiving desk. */
    public function receivedBy(): BelongsTo { return $this->belongsTo(User::class, 'received_by'); }

    /**
     * Weight plus all three measurements. A bill is calculated from these four
     * numbers, so a carton missing any of them is not priced yet.
     */
    public function hasCompleteMeasurements(): bool
    {
        return $this->actual_weight !== null
            && $this->length_cm !== null
            && $this->width_cm !== null
            && $this->height_cm !== null;
    }

    /**
     * Whether a received carton is still waiting to be weighed and measured.
     *
     * Only meaningful once the carton has actually arrived: an expected package
     * has nothing to measure yet, and flagging it would be noise on every list.
     */
    public function detailsPending(): bool
    {
        return $this->received_at !== null
            && $this->details_completed_at === null
            && ! $this->hasCompleteMeasurements();
    }

    public function histories(): HasMany { return $this->hasMany(StatusHistory::class)->latest('created_at'); }
    public function attachments(): HasMany { return $this->hasMany(PackageAttachment::class); }
    public function notifications(): HasMany { return $this->hasMany(Notification::class); }
}
