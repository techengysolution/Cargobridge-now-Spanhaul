<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsageStatement extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'period_start', 'period_end', 'shipments', 'packages_count', 'consolidations_count',
        'sms_count', 'sms_free_count', 'whatsapp_count',
        'shipment_rate', 'sms_rate', 'whatsapp_rate', 'rebate_percent',
        'shipments_amount', 'sms_amount', 'whatsapp_amount', 'total', 'credits_applied',
        'status', 'issued_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'shipments' => 'integer',
            'packages_count' => 'integer',
            'consolidations_count' => 'integer',
            'shipment_rate' => 'decimal:2',
            'sms_rate' => 'decimal:2',
            'whatsapp_rate' => 'decimal:2',
            'shipments_amount' => 'decimal:2',
            'sms_amount' => 'decimal:2',
            'whatsapp_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'credits_applied' => 'decimal:2',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** What remains payable after credits. */
    public function balanceDue(): float
    {
        return max(0, (float) $this->total - (float) $this->credits_applied);
    }
}
