<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removing things from the system, on purpose, from the owner's control panel.
 *
 * The database enforces no foreign keys — every `_foreign` column on production
 * is an index and nothing more — so nothing cascades. A plain `delete()` on a
 * company would leave its packages, its importers, its notifications and its
 * payment history sitting in the database forever, invisible to every screen
 * and impossible to find. So deletion is done here, table by table, children
 * first, inside one transaction.
 *
 * Two rules hold this together:
 *
 *  1. **Money records are not the company's data.** Orders, payments and credit
 *     top-ups are TechEngy's own accounts. They are kept, and the confirmation
 *     says so, because deleting a company must not quietly delete revenue.
 *  2. **Every purge is written down before it happens.** The counts are recorded
 *     in the platform's audit trail, so "what did we delete, and when" has an
 *     answer that does not depend on the thing that was deleted.
 */
class OwnerPurgeService
{
    /**
     * Tables holding a company's own data, children before parents.
     *
     * Each entry is [table, column] and the value is always the company id.
     * Deliberately explicit: a new table added to the product should be added
     * here by hand, and a reviewer should be able to read the whole blast
     * radius of a company deletion in one list.
     */
    private const COMPANY_TABLES = [
        ['customs_clearance_events', 'company_id'],
        ['customs_clearances', 'company_id'],
        ['customer_problem_reports', 'company_id'],
        ['notifications', 'company_id'],
        ['status_histories', 'company_id'],
        ['importer_payments', 'company_id'],
        ['consolidations', 'company_id'],
        ['packages', 'company_id'],
        ['shipment_batches', 'company_id'],
        ['loading_schedules', 'company_id'],
        ['customer_access_codes', 'company_id'],
        ['customer_invites', 'company_id'],
        ['customers', 'company_id'],
        ['staff_notifications', 'company_id'],
        ['warehouses', 'company_id'],
        ['users', 'company_id'],
        ['activity_logs', 'company_id'],
        ['customer_problem_replies', 'company_id'],
        ['offline_receives', 'company_id'],
        ['integration_events', 'company_id'],
        ['api_audit_log', 'company_id'],
        ['api_credentials', 'company_id'],
    ];

    /** Kept on purpose. See rule 1 in the class docblock. */
    public const RETAINED_FOR_ACCOUNTING = [
        'company_subscriptions', 'payments', 'credit_topups', 'usage_statements',
    ];

    // ------------------------------------------------------------------ inventory

    /** What would go, if a package were deleted. */
    public function packageInventory(Package $package): array
    {
        return [
            'label' => $package->internal_package_id ?: $package->courier_tracking_number,
            'counts' => [
                'photos' => DB::table('package_attachments')->where('package_id', $package->id)->count(),
                'status history' => DB::table('status_histories')->where('package_id', $package->id)->count(),
                'notifications' => DB::table('notifications')->where('package_id', $package->id)->count(),
                'problem reports' => DB::table('customer_problem_reports')->where('package_id', $package->id)->count(),
                'staff alerts' => DB::table('staff_notifications')
                    ->where('subject_type', Package::class)->where('subject_id', $package->id)->count(),
            ],
        ];
    }

    /** What would go, if an importer were deleted. */
    public function customerInventory(Customer $customer): array
    {
        $packageIds = DB::table('packages')->where('customer_id', $customer->id)->pluck('id');

        return [
            'label' => $customer->name.' ('.$customer->customer_code.')',
            'counts' => [
                'packages' => $packageIds->count(),
                'photos' => DB::table('package_attachments')->whereIn('package_id', $packageIds)->count(),
                'status history' => DB::table('status_histories')->where('company_id', $customer->company_id)->whereIn('package_id', $packageIds)->count(),
                'notifications' => DB::table('notifications')->where('customer_id', $customer->id)->count(),
                'consolidations' => DB::table('consolidations')->where('customer_id', $customer->id)->count(),
                'payments' => DB::table('importer_payments')->where('customer_id', $customer->id)->count(),
                'customs records' => DB::table('customs_clearances')->where('customer_id', $customer->id)->count(),
                'trusted devices' => DB::table('customer_access_codes')->where('customer_id', $customer->id)->count(),
                'staff alerts' => DB::table('staff_notifications')
                    ->where('subject_type', Customer::class)->where('subject_id', $customer->id)->count()
                    + DB::table('staff_notifications')
                        ->where('subject_type', Package::class)->whereIn('subject_id', $packageIds)->count(),
            ],
            'accounting_note' => 'Payments this importer made to TechEngy are kept as accounting records.',
        ];
    }

    /** What would go, if a shipping company were deleted. */
    public function companyInventory(Company $company): array
    {
        $counts = ['importers' => DB::table('customers')->where('company_id', $company->id)->count(),
            'staff accounts' => DB::table('users')->where('company_id', $company->id)->count()];

        foreach (self::COMPANY_TABLES as [$table, $column]) {
            if (in_array($table, ['customers', 'users'], true)) {
                continue;
            }
            $counts[str_replace('_', ' ', $table)] = DB::table($table)->where($column, $company->id)->count();
        }

        $counts['photos on disk'] = DB::table('package_attachments')
            ->whereIn('package_id', DB::table('packages')->where('company_id', $company->id)->pluck('id'))
            ->count();

        return [
            'label' => $company->name,
            'counts' => $counts,
            'retained' => self::RETAINED_FOR_ACCOUNTING,
            'accounting_note' => 'TechEngy’s own accounting — invoices, payments and SMS credit top-ups — is kept. '
                .'Deleting a customer’s data must not delete the company’s revenue records.',
        ];
    }

    /**
     * The same lists for a whole page of rows at once, so the panel can say what
     * each deletion would remove before anything is pressed.
     *
     * Batched — one query per table, not one per row — and keyed by the row id
     * it belongs to. Older rows fall out of these pages anyway; this is about
     * the ones the owner is looking at now.
     *
     * @param  \Illuminate\Support\Collection<int, Package>  $packages
     * @return array<int, array<string, int>>
     */
    public function packageInventories($packages): array
    {
        $ids = $packages->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $count = fn (string $table, string $column = 'package_id') => DB::table($table)
            ->whereIn($column, $ids)->groupBy($column)
            ->selectRaw($column.' as parent, count(*) as total')->pluck('total', 'parent')->all();

        $photos = $count('package_attachments');
        $history = $count('status_histories');
        $notes = $count('notifications');
        $reports = $count('customer_problem_reports');
        $alerts = DB::table('staff_notifications')
            ->where('subject_type', Package::class)->whereIn('subject_id', $ids)
            ->groupBy('subject_id')->selectRaw('subject_id as parent, count(*) as total')
            ->pluck('total', 'parent')->all();

        $inventories = [];
        foreach ($ids as $id) {
            $inventories[$id] = array_filter([
                'photos' => (int) ($photos[$id] ?? 0),
                'status history' => (int) ($history[$id] ?? 0),
                'notifications' => (int) ($notes[$id] ?? 0),
                'problem reports' => (int) ($reports[$id] ?? 0),
                'staff alerts' => (int) ($alerts[$id] ?? 0),
            ]);
        }

        return $inventories;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Customer>  $customers
     * @return array<int, array<string, int>>
     */
    public function customerInventories($customers): array
    {
        $ids = $customers->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $byCustomer = fn (string $table) => DB::table($table)
            ->whereIn('customer_id', $ids)->groupBy('customer_id')
            ->selectRaw('customer_id as parent, count(*) as total')->pluck('total', 'parent')->all();

        $packages = $byCustomer('packages');
        $notes = $byCustomer('notifications');
        $consolidations = $byCustomer('consolidations');
        $payments = $byCustomer('importer_payments');
        $customs = $byCustomer('customs_clearances');
        $devices = $byCustomer('customer_access_codes');
        $reports = $byCustomer('customer_problem_reports');

        // Photos and status rows hang off the packages, not the importer.
        $packageOwners = DB::table('packages')->whereIn('customer_id', $ids)->pluck('customer_id', 'id')->all();
        $sumByCustomer = function (string $table) use ($packageOwners): array {
            $rows = DB::table($table)->whereIn('package_id', array_keys($packageOwners))->groupBy('package_id')
                ->selectRaw('package_id as parent, count(*) as total')->pluck('total', 'parent')->all();
            $totals = [];
            foreach ($rows as $packageId => $total) {
                $customerId = $packageOwners[$packageId];
                $totals[$customerId] = ($totals[$customerId] ?? 0) + $total;
            }

            return $totals;
        };
        $photos = $sumByCustomer('package_attachments');
        $history = $sumByCustomer('status_histories');

        // Staff alerts carry no customer id: they point at the thing they are
        // about through subject_type/subject_id, so an importer's alerts are the
        // ones about the importer plus the ones about their packages.
        $alerts = DB::table('staff_notifications')
            ->where('subject_type', Customer::class)->whereIn('subject_id', $ids)
            ->groupBy('subject_id')->selectRaw('subject_id as parent, count(*) as total')
            ->pluck('total', 'parent')->all();
        $packageAlertRows = DB::table('staff_notifications')
            ->where('subject_type', Package::class)->whereIn('subject_id', array_keys($packageOwners))
            ->groupBy('subject_id')->selectRaw('subject_id as parent, count(*) as total')
            ->pluck('total', 'parent')->all();
        foreach ($packageAlertRows as $packageId => $total) {
            $customerId = $packageOwners[$packageId];
            $alerts[$customerId] = ($alerts[$customerId] ?? 0) + $total;
        }

        $inventories = [];
        foreach ($ids as $id) {
            $inventories[$id] = array_filter([
                'packages' => (int) ($packages[$id] ?? 0),
                'photos' => (int) ($photos[$id] ?? 0),
                'status history' => (int) ($history[$id] ?? 0),
                'notifications' => (int) ($notes[$id] ?? 0),
                'consolidations' => (int) ($consolidations[$id] ?? 0),
                'payments' => (int) ($payments[$id] ?? 0),
                'customs records' => (int) ($customs[$id] ?? 0),
                'problem reports' => (int) ($reports[$id] ?? 0),
                'trusted devices' => (int) ($devices[$id] ?? 0),
                'staff alerts' => (int) ($alerts[$id] ?? 0),
            ]);
        }

        return $inventories;
    }

    // ------------------------------------------------------------------- deletions

    /** @return array<string, int> what was actually removed */
    public function deletePackage(Package $package, User $owner): array
    {
        $inventory = $this->packageInventory($package);
        $label = $inventory['label'];
        $companyId = $package->company_id;

        $removed = DB::transaction(function () use ($package, $inventory, $companyId, $label, $owner) {
            $attachments = DB::table('package_attachments')->where('package_id', $package->id)->get(['disk', 'path']);

            // Written inside the transaction, so a purge is recorded if and only
            // if it actually happened.
            $this->recordPurge('owner.purge.package', $companyId, $this->companyName($companyId), Package::class, $package->id, $label, $this->flatten($inventory['counts']), $owner);

            DB::table('package_attachments')->where('package_id', $package->id)->delete();
            DB::table('status_histories')->where('package_id', $package->id)->delete();
            DB::table('notifications')->where('package_id', $package->id)->delete();
            DB::table('customer_problem_reports')->where('package_id', $package->id)->delete();
            $this->deleteStaffAlerts(Package::class, [$package->id]);
            DB::table('packages')->where('id', $package->id)->delete();

            // The rows are the record; the files are the actual cargo photos, and
            // leaving them behind would mean deleted cargo still on the disk.
            foreach ($attachments as $attachment) {
                Storage::disk($attachment->disk)->delete($attachment->path);
            }

            return $this->flatten($inventory['counts']);
        });

        return $removed;
    }

    /** @return array<string, int> */
    public function deleteCustomer(Customer $customer, User $owner): array
    {
        $inventory = $this->customerInventory($customer);
        $label = $inventory['label'];
        $companyId = $customer->company_id;
        $customerId = $customer->id;

        $removed = $this->flatten($inventory['counts']);

        DB::transaction(function () use ($customerId, $companyId, $label, $removed, $owner) {
            $packageIds = DB::table('packages')->where('customer_id', $customerId)->pluck('id');
            $attachments = DB::table('package_attachments')->whereIn('package_id', $packageIds)->get(['disk', 'path']);

            $this->recordPurge('owner.purge.importer', $companyId, $this->companyName($companyId), Customer::class, $customerId, $label, $removed, $owner);

            DB::table('customs_clearance_events')->whereIn(
                'customs_clearance_id',
                DB::table('customs_clearances')->where('customer_id', $customerId)->pluck('id'),
            )->delete();

            DB::table('package_attachments')->whereIn('package_id', $packageIds)->delete();
            DB::table('status_histories')->whereIn('package_id', $packageIds)->delete();
            DB::table('notifications')->where('customer_id', $customerId)->delete();
            DB::table('customer_problem_reports')->where('customer_id', $customerId)->delete();
            DB::table('customs_clearances')->where('customer_id', $customerId)->delete();
            DB::table('importer_payments')->where('customer_id', $customerId)->delete();
            DB::table('consolidations')->where('customer_id', $customerId)->delete();
            DB::table('packages')->where('customer_id', $customerId)->delete();
            DB::table('customer_access_codes')->where('customer_id', $customerId)->delete();
            $this->deleteStaffAlerts(Package::class, $packageIds->all());
            $this->deleteStaffAlerts(Customer::class, [$customerId]);
            DB::table('customers')->where('id', $customerId)->delete();

            foreach ($attachments as $attachment) {
                Storage::disk($attachment->disk)->delete($attachment->path);
            }
        });

        return $removed;
    }

    /** @return array<string, int> */
    public function deleteCompany(Company $company, User $owner): array
    {
        $inventory = $this->companyInventory($company);
        $label = $inventory['label'];
        $companyId = $company->id;

        $removed = $this->flatten($inventory['counts']);

        DB::transaction(function () use ($companyId, $label, $removed, $owner) {
            // The trail first. audit_logs.company_id is nullable with a
            // null-on-delete foreign key, and this record must outlive the
            // company it describes, so it is written without the reference and
            // carries the company's id and name in its payload instead. Written
            // here, inside the transaction, it also cannot claim a deletion that
            // rolled back.
            $this->recordPurge('owner.purge.company', $companyId, $label, Company::class, $companyId, $label, $removed, $owner);

            // The staff sign-ins next: a deleted employee must not keep a live
            // session or a usable password-reset link.
            $userIds = DB::table('users')->where('company_id', $companyId)->pluck('id');
            $emails = DB::table('users')->where('company_id', $companyId)->pluck('email');

            DB::table('sessions')->whereIn('user_id', $userIds)->delete();
            DB::table('password_reset_tokens')->whereIn('email', $emails)->delete();
            DB::table('staff_notification_reads')->whereIn('user_id', $userIds)->delete();

            // Every photo, before the rows that point at them go.
            $attachments = DB::table('package_attachments')
                ->whereIn('package_id', DB::table('packages')->where('company_id', $companyId)->pluck('id'))
                ->get(['disk', 'path']);

            foreach (self::COMPANY_TABLES as [$table, $column]) {
                DB::table($table)->where($column, $companyId)->delete();
            }

            DB::table('companies')->where('id', $companyId)->delete();

            foreach ($attachments as $attachment) {
                Storage::disk($attachment->disk)->delete($attachment->path);
            }
        });

        return $removed;
    }

    /**
     * Staff alerts point at the thing they are about through subject_type and
     * subject_id. Left alone, a deleted package would leave an alert in someone's
     * portal linking to a row that no longer exists, so the alerts about the
     * deleted rows go with them.
     *
     * @param  array<int, int>  $ids
     */
    private function deleteStaffAlerts(string $subjectType, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $alertIds = DB::table('staff_notifications')
            ->where('subject_type', $subjectType)->whereIn('subject_id', $ids)->pluck('id');

        DB::table('staff_notification_reads')->whereIn('staff_notification_id', $alertIds)->delete();
        DB::table('staff_notifications')->whereIn('id', $alertIds)->delete();
    }

    /** Counts, in a shape that reads well in a log line. */
    private function flatten(array $counts): array
    {
        return array_filter(array_map('intval', $counts), fn (int $n) => $n > 0);
    }

    /** The name, kept for the record even after the row that held it is gone. */
    private function companyName(?int $companyId): ?string
    {
        return $companyId
            ? DB::table('companies')->where('id', $companyId)->value('name')
            : null;
    }

    /**
     * What was removed, by whom, and when.
     *
     * Two deliberate choices. It is written inside the caller's transaction, so
     * a purge that rolls back leaves no claim that it happened. And it is
     * written with no company reference: audit_logs is the platform's trail, not
     * the customer's, and a record of deleting a company cannot depend on that
     * company still being there.
     */
    private function recordPurge(string $action, ?int $companyId, ?string $companyName, string $type, int $id, string $label, array $removed, User $owner): void
    {
        DB::table('audit_logs')->insert([
            'company_id' => null,
            'user_id' => $owner->id,
            'action' => $action,
            'auditable_type' => $type,
            'auditable_id' => $id,
            'before' => json_encode([
                'label' => $label,
                'company_id' => $companyId,
                'company_name' => $companyName,
                'removed' => $removed,
            ]),
            'after' => null,
            'ip_address' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 500),
            'created_at' => now(),
        ]);
    }
}
