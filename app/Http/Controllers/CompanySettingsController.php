<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Company self-service settings.
 *
 * A shipping company maintains its own contact details and the warehouse
 * address its importers are shown, without TechEngy having to edit the
 * database. Only the company administrator of that company can change
 * them, and only for their own company.
 */
class CompanySettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $company = $request->user()->company;

        return Inertia::render('Settings/Company', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'contact_name' => $company->contact_name,
                'contact_email' => $company->contact_email,
                'contact_phone' => $company->contact_phone,
                'support_email' => $company->support_email,
                'support_phone' => $company->support_phone,
                'china_warehouse_address' => $company->china_warehouse_address,
                'ghana_office_address' => $company->ghana_office_address,
                'brand_color' => $company->brand_color,
                'logo_data' => $company->logo_data,
            ],
            'inviteUrl' => route('customer.join', $company),
            'warehouses' => $company->warehouses()->orderBy('name')->get(['id', 'name', 'code', 'city', 'address', 'is_active']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $company = $request->user()->company;

        $data = $request->validate([
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:40'],
            'china_warehouse_address' => ['nullable', 'string', 'max:1000'],
            'ghana_office_address' => ['nullable', 'string', 'max:1000'],
            'brand_color' => ['nullable', 'string', 'max:20'],
            'logo_data' => ['nullable', 'string', 'max:300000'],
        ]);

        $company->update($data);

        return back()->with('success', 'Company details saved. Importers see the new warehouse address immediately.');
    }

    /**
     * A company manages its own warehouse list. Kept deliberately narrow:
     * name, city and the address importers are given.
     */
    public function storeWarehouse(Request $request): RedirectResponse
    {
        $company = $request->user()->company;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['required', 'string', 'size:2'],
            'address' => ['nullable', 'string', 'max:1000'],
            'timezone' => ['nullable', 'timezone'],
        ]);

        $code = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $data['name']) ?: 'WH', 0, 3))
            .'-'.str_pad((string) ($company->warehouses()->count() + 1), 2, '0', STR_PAD_LEFT);

        $company->warehouses()->create($data + [
            'code' => $code,
            'timezone' => $data['timezone'] ?? 'Asia/Shanghai',
            'is_active' => true,
        ]);

        return back()->with('success', 'Warehouse added.');
    }

    public function toggleWarehouse(Request $request, \App\Models\Warehouse $warehouse): RedirectResponse
    {
        abort_unless($warehouse->company_id === $request->user()->company_id, 403);

        $warehouse->update(['is_active' => ! $warehouse->is_active]);

        return back()->with('success', $warehouse->is_active ? 'Warehouse activated.' : 'Warehouse deactivated.');
    }
}
