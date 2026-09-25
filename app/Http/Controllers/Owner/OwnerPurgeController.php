<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Services\OwnerPurgeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Deleting a package, an importer, or a whole shipping company.
 *
 * Three things make this safe enough to hand over:
 *
 *  1. **A typed confirmation, checked on the server.** The owner has to type the
 *     package's code, the importer's name, or the company's name. A button that
 *     deletes a tenant on one mis-tap is not something to ship.
 *  2. **The counts come first.** The page shows what will go before anything is
 *     pressed, and the deletion reports what actually went.
 *  3. **It is written down.** Every purge lands in the platform's audit trail
 *     with who did it and what it removed.
 *
 * The purge itself lives in OwnerPurgeService, because the database cascades
 * nothing and the order matters.
 */
class OwnerPurgeController extends Controller
{
    public function __construct(private readonly OwnerPurgeService $purge) {}

    public function deletePackage(Request $request, Package $package): RedirectResponse
    {
        // withoutGlobalScopes: the platform owner is not inside a tenant, so the
        // company scope would hide the very row being deleted.
        $package = Package::withoutGlobalScopes()->findOrFail($package->id);

        $inventory = $this->purge->packageInventory($package);
        $this->requireConfirmation($request, $inventory['label'], 'package');

        $removed = $this->purge->deletePackage($package, $request->user());

        return redirect()->route('owner.companies.show', $package->company_id)
            ->with('success', 'Package '.$inventory['label'].' was deleted, with '.$this->describe($removed).'.');
    }

    public function deleteCustomer(Request $request, Customer $customer): RedirectResponse
    {
        $customer = Customer::withoutGlobalScopes()->findOrFail($customer->id);

        $inventory = $this->purge->customerInventory($customer);
        $this->requireConfirmation($request, $customer->name, 'importer');

        $removed = $this->purge->deleteCustomer($customer, $request->user());

        return redirect()->route('owner.companies.show', $customer->company_id)
            ->with('success', $inventory['label'].' and their data were deleted: '.$this->describe($removed).'.');
    }

    public function deleteCompany(Request $request, Company $company): RedirectResponse
    {
        $company = Company::withoutGlobalScopes()->findOrFail($company->id);

        $inventory = $this->purge->companyInventory($company);
        $this->requireConfirmation($request, $company->name, 'company');

        $removed = $this->purge->deleteCompany($company, $request->user());

        return redirect()->route('owner.companies.index')
            ->with('success', $company->name.' was deleted from the system: '.$this->describe($removed).'.');
    }

    /**
     * The confirmation has to match what is being deleted, not a fixed word:
     * typing DELETE against the wrong company is still a mistake, typing that
     * company's name is not.
     */
    private function requireConfirmation(Request $request, string $expected, string $what): void
    {
        $given = trim((string) $request->input('confirm'));

        if (mb_strtolower($given) !== mb_strtolower(trim($expected))) {
            abort(422, 'To delete this '.$what.', type its name exactly: "'.$expected.'".');
        }
    }

    private function describe(array $removed): string
    {
        if ($removed === []) {
            return 'nothing else attached to it';
        }

        return collect($removed)
            ->map(fn (int $count, string $table) => $count.' '.$table)
            ->implode(', ');
    }
}
