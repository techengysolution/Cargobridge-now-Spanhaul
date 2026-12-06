<?php

namespace App\Services;

use App\Models\CompanyRolePermission;

/**
 * Per-company answers to "what may this role reach here?".
 *
 * The route gates (staff.role) define what a role can EVER do. This service
 * lets one company tighten that — a small operator may not want warehouse
 * staff looking at bills — without changing the product for anyone else and
 * without any company widening what the code allows.
 *
 * The company admin is always allowed: they are the ones holding the pen,
 * and a lockout switch that can lock out its only key is a bug.
 */
class StaffPermissions
{
    /** The areas a company can tighten, with plain-language labels. */
    public const CAPABILITIES = [
        'cargo' => 'Receive, manage and consolidate packages',
        'customs' => 'Customs clearance worklist and declarations',
        'billing' => 'Bills, payments and company reports',
        'customers' => 'Importer accounts and outbound messages',
        'settings' => 'Company settings, warehouses and team',
    ];

    private const ALWAYS_ALLOWED = ['company_admin', 'system_admin'];

    public function allows(int $companyId, ?string $role, string $capability): bool
    {
        if ($role === null || in_array($role, self::ALWAYS_ALLOWED, true)) {
            return true;
        }

        if (! array_key_exists($capability, self::CAPABILITIES)) {
            return true;
        }

        $row = CompanyRolePermission::query()
            ->where('company_id', $companyId)
            ->where('role', $role)
            ->where('capability', $capability)
            ->first();

        return $row ? (bool) $row->allowed : true;
    }

    /** Tighten (allowed=false) or restore (allowed=true, row removed). */
    public function set(int $companyId, string $role, string $capability, bool $allowed): void
    {
        if ($allowed) {
            CompanyRolePermission::query()
                ->where('company_id', $companyId)
                ->where('role', $role)
                ->where('capability', $capability)
                ->delete();

            return;
        }

        CompanyRolePermission::updateOrCreate(
            ['company_id' => $companyId, 'role' => $role, 'capability' => $capability],
            ['allowed' => false],
        );
    }

    /** role => capability => allowed — what the team screen renders. */
    public function matrix(int $companyId): array
    {
        $rows = CompanyRolePermission::query()
            ->where('company_id', $companyId)
            ->get()
            ->keyBy(fn (CompanyRolePermission $row) => $row->role.'|'.$row->capability);

        $matrix = [];
        foreach (['company_admin', 'china_warehouse', 'ghana_operations', 'finance', 'clearing_agent'] as $role) {
            foreach (array_keys(self::CAPABILITIES) as $capability) {
                $row = $rows->get($role.'|'.$capability);
                $matrix[$role][$capability] = $row ? (bool) $row->allowed : true;
            }
        }

        return $matrix;
    }
}
