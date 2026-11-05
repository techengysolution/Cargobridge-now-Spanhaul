<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAccessCode extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['company_id', 'customer_id', 'phone', 'code_hash', 'attempts', 'expires_at', 'used_at', 'ip_address', 'created_at'];
    protected $hidden = ['code_hash'];
    protected function casts(): array { return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'created_at' => 'datetime']; }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
}
