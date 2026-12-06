<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's tightening of one role's reach in one area.
 * Absence of a row means "as the code allows" — see StaffPermissions.
 */
class CompanyRolePermission extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'role', 'capability', 'allowed'];

    protected function casts(): array
    {
        return ['allowed' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
