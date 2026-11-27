<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CustomerInvite;
use App\Models\Warehouse;
use App\Services\PaystackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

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
    public function edit(Request $request, PaystackService $paystack): Response
    {
        $company = $request->user()->company;
        $latestInvite = $company->customerInvites()
            ->where('expires_at', '>', now())
            ->orderByDesc('id')
            ->first();
        $banks = [];
        $paystackError = null;
        if ($paystack->configured()) {
            try {
                $banks = $paystack->banks();
            } catch (Throwable $exception) {
                report($exception);
                $paystackError = 'Paystack bank setup is temporarily unavailable. Existing settlement details remain unchanged.';
            }
        }

        return Inertia::render('Settings/Company', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'contact_name' => $company->contact_name,
                'contact_email' => $company->contact_email,
                'contact_phone' => $company->contact_phone,
                'support_email' => $company->support_email,
                'support_phone' => $company->support_phone,
                'momo_number' => $company->momo_number,
                'momo_account_name' => $company->momo_account_name,
                'importer_bill_show_sms' => (bool) $company->importer_bill_show_sms,
                'importer_bill_show_platform_fee' => (bool) $company->importer_bill_show_platform_fee,
                'china_warehouse_address' => $company->china_warehouse_address,
                'warehouse_receiver_prefix' => $company->warehouse_receiver_prefix,
                'cargo_detail_stage' => $company->cargo_detail_stage ?: 'china',
                'billing_style' => $company->billing_style ?: 'cedis',
                'usd_rate_per_cbm' => $company->usd_rate_per_cbm,
                'ghs_per_usd' => $company->ghs_per_usd,
                'china_warehouse_contact' => $company->china_warehouse_contact,
                'china_warehouse_receiver' => $company->china_warehouse_receiver,
                'china_warehouse_region' => $company->china_warehouse_region,
                'china_warehouse_zip' => $company->china_warehouse_zip,
                'has_separate_sea_warehouse' => (bool) $company->has_separate_sea_warehouse,
                'china_sea_warehouse_address' => $company->china_sea_warehouse_address,
                'china_sea_warehouse_contact' => $company->china_sea_warehouse_contact,
                'china_sea_warehouse_receiver' => $company->china_sea_warehouse_receiver,
                'china_sea_warehouse_region' => $company->china_sea_warehouse_region,
                'china_sea_warehouse_zip' => $company->china_sea_warehouse_zip,
                'ghana_office_address' => $company->ghana_office_address,
                'brand_color' => $company->brand_color,
                'logo_data' => $company->logo_data,
                'paystack_business_name' => $company->paystack_business_name,
                'paystack_bank_name' => $company->paystack_bank_name,
                'paystack_account_name' => $company->paystack_account_name,
                'paystack_account_last4' => $company->paystack_account_last4,
                'paystack_connection_status' => $company->paystack_connection_status,
                'paystack_mode' => $company->paystack_mode,
                'paystack_connected_at' => $company->paystack_connected_at,
            ],
            'invites' => $company->customerInvites()
                ->with('creator:id,name')
                ->where('expires_at', '>', now())
                ->orderByDesc('id')
                ->limit(20)
                ->get()
                ->map(fn (CustomerInvite $invite) => [
                    'token' => $invite->token,
                    'url' => route('customer.join.company', ['company' => $invite->company->slug, 'invite' => $invite->token]),
                    'expires_at' => $invite->expires_at->toIso8601String(),
                    'expired' => $invite->isExpired(),
                    'remaining' => $invite->remainingLabel(),
                    'uses' => $invite->uses_count,
                    'created_by' => $invite->creator?->name,
                ]),
            'inviteUrl' => $latestInvite ? route('customer.join.company', ['company' => $latestInvite->company->slug, 'invite' => $latestInvite->token]) : null,
            'paystack' => [
                'enabled' => $paystack->configured(),
                'mode' => $paystack->mode(),
                'banks' => $banks,
                'error' => $paystackError,
                'webhook_url' => route('webhooks.paystack'),
            ],
            'warehouses' => $company->warehouses()->orderBy('name')->get(['id', 'name', 'code', 'city', 'address', 'shipping_method', 'is_active']),
        ]);
    }

    /**
     * Generate a fresh, unguessable 24-hour invite link for this company.
     * Every call produces a new link (one per share), so the company controls
     * exactly which customer or group receives which link and when it expires.
     */
    public function storeInvite(Request $request): RedirectResponse
    {
        $company = $request->user()->company;

        $invite = DB::transaction(fn () => CustomerInvite::issue($company, $request->user()));

        return back()->with('success', __('New invite link created. It expires 24 hours from now.'));
    }

    public function update(Request $request): RedirectResponse
    {
        $company = $request->user()->company;

        $style = $request->input('billing_style', $company->billing_style ?: 'cedis');
        if ($style === 'usd' && blank($request->input('ghs_per_usd', $company->ghs_per_usd))) {
            throw ValidationException::withMessages([
                'ghs_per_usd' => 'Set your dollar rate (GHS per USD 1.00) before pricing in dollars. Every bill is charged to the importer in cedis.',
            ]);
        }

        $data = $request->validate([
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:40'],
            // Where the money goes, printed on every bill until Paystack is
            // switched on. The owner's words: "currently just momo or cash".
            // A number with no name still prints and can still be paid; a NAME
            // with no number is a payment instruction nobody can follow, so the
            // number is what is required once a name is given.
            'momo_number' => ['nullable', 'string', 'max:40', 'required_with:momo_account_name'],
            'momo_account_name' => ['nullable', 'string', 'max:120'],
            // The two pass-throughs. Boolean and optional: the settings form
            // posts them together, and a company that never touches them keeps
            // its customers' bills exactly as they are.
            'importer_bill_show_sms' => ['sometimes', 'boolean'],
            'importer_bill_show_platform_fee' => ['sometimes', 'boolean'],
            'china_warehouse_address' => ['sometimes', 'required', 'string', 'max:1000'],
            'warehouse_receiver_prefix' => ['sometimes', 'required', 'string', 'min:2', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'china_warehouse_contact' => ['sometimes', 'required', 'string', 'max:40'],
            'china_warehouse_receiver' => ['nullable', 'string', 'max:120'],
            'china_warehouse_region' => ['nullable', 'string', 'max:160'],
            'china_warehouse_zip' => ['nullable', 'string', 'max:20'],
            'has_separate_sea_warehouse' => ['sometimes', 'boolean'],
            'china_sea_warehouse_address' => ['nullable', 'string', 'max:1000', 'required_with:china_sea_warehouse_region,china_sea_warehouse_receiver,china_sea_warehouse_contact,china_sea_warehouse_zip'],
            'china_sea_warehouse_contact' => ['nullable', 'string', 'max:40'],
            'china_sea_warehouse_receiver' => ['nullable', 'string', 'max:120'],
            'china_sea_warehouse_region' => ['nullable', 'string', 'max:160'],
            'china_sea_warehouse_zip' => ['nullable', 'string', 'max:20'],
            'ghana_office_address' => ['nullable', 'string', 'max:1000'],
            'cargo_detail_stage' => ['sometimes', Rule::in(Company::CARGO_DETAIL_STAGES)],
            'billing_style' => ['sometimes', Rule::in(Company::BILLING_STYLES)],
            'usd_rate_per_cbm' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'ghs_per_usd' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
            'brand_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            // MEDIUMTEXT safely holds this bounded payload. The browser also
            // scales new uploads well below the limit before submitting them.
            'logo_data' => [
                'nullable',
                'string',
                'max:500000',
                'regex:/\Adata:image\/(?:png|jpe?g|webp|gif);base64,[A-Za-z0-9+\/=\r\n]+\z/',
            ],
        ], [
            // Pricing in dollars without a rate produces bills that cannot be
            // totalled in cedis — which is what every importer is charged in.
            'ghs_per_usd.required' => 'Set your dollar rate (GHS per USD 1.00) before pricing in dollars. Every bill is charged to the importer in cedis.',
            'china_sea_warehouse_address.required_with' => 'Enter your Sea warehouse physical address, or clear the extra Sea fields / merge Air & Sea above.',
            'brand_color.regex' => 'Choose a colour from the picker.',
            'logo_data.max' => 'The logo is still too large. Choose a smaller image and try again.',
            'logo_data.regex' => 'Choose a PNG, JPEG, WebP or GIF image for the company logo.',
        ]);

        $prefixChanged = false;
        if (isset($data['warehouse_receiver_prefix'])) {
            $data['warehouse_receiver_prefix'] = strtoupper($data['warehouse_receiver_prefix']);
            $previousPrefix = strtoupper((string) $company->warehouse_receiver_prefix);
            $prefixChanged = $previousPrefix !== $data['warehouse_receiver_prefix'];

            if ($prefixChanged && $previousPrefix !== '') {
                // Keep every earlier prefix as a lookup alias. Staff and
                // importers see the new prefix immediately, while cartons
                // labelled before this edit still match their owner.
                $settings = (array) ($company->settings ?? []);
                $aliases = collect((array) ($settings['warehouse_receiver_prefix_aliases'] ?? []))
                    ->push($previousPrefix)
                    ->map(fn (mixed $prefix): string => strtoupper(trim((string) $prefix)))
                    ->filter()
                    ->reject(fn (string $prefix): bool => $prefix === $data['warehouse_receiver_prefix'])
                    ->unique()
                    ->values()
                    ->all();
                $settings['warehouse_receiver_prefix_aliases'] = $aliases;
                $data['settings'] = $settings;
            }
        }
        if (! array_key_exists('has_separate_sea_warehouse', $data) && filled($data['china_sea_warehouse_address'] ?? null)) {
            $data['has_separate_sea_warehouse'] = true;
        }
        $company->update($data);

        return back()->with('success', $prefixChanged
            ? 'Company details saved. Staff and importers now use the new receiver prefix; earlier carton labels remain recognised.'
            : 'Company details saved. Importers immediately see the personalized warehouse address and contact.');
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
            'shipping_method' => ['nullable', Rule::in(Warehouse::SHIPPING_METHODS)],
            'timezone' => ['nullable', 'timezone'],
        ]);

        $code = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $data['name']) ?: 'WH', 0, 3))
            .'-'.str_pad((string) ($company->warehouses()->count() + 1), 2, '0', STR_PAD_LEFT);

        $company->warehouses()->create($data + [
            'code' => $code,
            'shipping_method' => $data['shipping_method'] ?? 'both',
            'timezone' => $data['timezone'] ?? 'Asia/Shanghai',
            'is_active' => true,
        ]);

        return back()->with('success', __('Warehouse added.'));
    }

    public function updateWarehouse(Request $request, Warehouse $warehouse): RedirectResponse
    {
        abort_unless($warehouse->company_id === $request->user()->company_id, 403);

        $data = $request->validate([
            'shipping_method' => ['required', Rule::in(Warehouse::SHIPPING_METHODS)],
        ]);

        $warehouse->update(['shipping_method' => $data['shipping_method']]);

        return back()->with('success', __('Warehouse cargo mode updated.'));
    }

    public function toggleWarehouse(Request $request, Warehouse $warehouse): RedirectResponse
    {
        abort_unless($warehouse->company_id === $request->user()->company_id, 403);

        $warehouse->update(['is_active' => ! $warehouse->is_active]);

        return back()->with('success', $warehouse->is_active ? 'Warehouse activated.' : 'Warehouse deactivated.');
    }
}
