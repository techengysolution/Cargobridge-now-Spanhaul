<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use BelongsToCompany;

    public const METHODS = ['mobile_money', 'bank_transfer', 'cash', 'card', 'other'];

    protected $fillable = ['company_id', 'amount', 'currency', 'paid_on', 'method', 'reference', 'period_start', 'period_end', 'is_void', 'notes', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_on' => 'date',
            'period_start' => 'date',
            'period_end' => 'date',
            'is_void' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
