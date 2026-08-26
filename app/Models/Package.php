<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Package extends Model
{
    use BelongsToCompany, HasFactory;

    protected $fillable = ['company_id', 'customer_id', 'warehouse_id', 'shipment_batch_id', 'secure_token', 'internal_package_id', 'courier_tracking_number', 'shipping_mark', 'supplier', 'description', 'expected_quantity', 'received_quantity', 'quantity_unit', 'shipping_method', 'declared_value', 'declared_currency', 'actual_weight', 'length_cm', 'width_cm', 'height_cm', 'condition', 'current_status', 'warehouse_location', 'customer_notes', 'internal_notes', 'expected_at', 'received_at', 'completed_at', 'received_by'];

    protected function casts(): array
    {
        return ['expected_at' => 'datetime', 'received_at' => 'datetime', 'completed_at' => 'datetime', 'declared_value' => 'decimal:2', 'actual_weight' => 'decimal:2'];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function batch(): BelongsTo { return $this->belongsTo(ShipmentBatch::class, 'shipment_batch_id'); }
    public function histories(): HasMany { return $this->hasMany(StatusHistory::class)->latest('created_at'); }
    public function attachments(): HasMany { return $this->hasMany(PackageAttachment::class); }
    public function notifications(): HasMany { return $this->hasMany(Notification::class); }
}
