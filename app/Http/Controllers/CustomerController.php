<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $company = $request->user()->company;
        $search = $request->string('search')->trim()->toString();
        $markSearch = $search;
        foreach ([$company->warehouse_receiver_prefix, ...$company->warehouseReceiverPrefixAliases()] as $prefix) {
            if ($prefix !== '' && str_starts_with(strtoupper($search), strtoupper($prefix).'(')) {
                $markSearch = substr($search, strlen($prefix));
                break;
            }
        }

        $markNumber = Customer::shippingMarkSuffix($search) !== null
            ? Customer::shippingMarkUniqueNumber($search)
            : null;
        $customers = Customer::withCount('packages')
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('location', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('customer_code', 'like', "%{$search}%")
                ->orWhere('shipping_mark', 'like', "%{$search}%")
                ->when($markSearch !== $search, fn ($q) => $q->orWhere('shipping_mark', 'like', "%{$markSearch}%"))
                ->when($markNumber !== null, fn ($q) => $q
                    ->orWhere('shipping_mark', 'like', '%-'.$markNumber)
                    ->orWhere('id', (int) $markNumber))))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(function (Customer $customer) use ($company): Customer {
                // The database keeps a stable identity; staff always receive
                // the operational mark with the company's current prefix.
                $customer->setAttribute('shipping_mark', $customer->currentShippingMark($company));

                return $customer;
            });

        return Inertia::render('Customers/Index', ['customers' => $customers, 'filters' => $request->only('search')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:40'],
            'whatsapp_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'preferred_channels' => ['required', 'array', 'min:1'],
            'preferred_channels.*' => [Rule::in(['sms', 'whatsapp', 'email'])],
            'communication_consent' => ['accepted'],
        ]);

        $next = (int) Customer::where('company_id', $companyId)->max('id') + 1;
        $data += ['company_id' => $companyId, 'customer_code' => 'C-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT), 'consent_recorded_at' => now()];
        Customer::create($data);

        return back()->with('success', __('Customer created successfully.'));
    }

    /**
     * A shipping company manages its own importers: correct a phone number,
     * change how they are contacted, or withdraw their consent.
     */
    public function update(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->company_id === $request->user()->company_id, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:40'],
            'whatsapp_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'preferred_channels' => ['required', 'array', 'min:1'],
            'preferred_channels.*' => [Rule::in(['sms', 'whatsapp', 'email'])],
            'communication_consent' => ['boolean'],
        ]);

        // Consent withdrawn means updates stop immediately, so record when it
        // was given again rather than leaving a stale timestamp behind.
        if (! empty($data['communication_consent']) && ! $customer->communication_consent) {
            $data['consent_recorded_at'] = now();
        }

        $customer->update($data);

        return back()->with('success', __('Customer updated.'));
    }

    /**
     * Deactivating an importer keeps their shipment history intact but stops
     * portal access and notifications. Used when a customer leaves.
     */
    /**
     * An importer who forgets their PIN asks their shipping company, the way
     * they would in person. Staff set a temporary one; the importer is asked
     * nothing else — the PIN simply works.
     */
    public function resetPin(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['pin' => ['required', 'digits_between:4,8']]);

        $customer->update(['pin_hash' => Hash::make($data['pin'])]);

        return back()->with('success', __('New PIN saved for :name. Tell them securely — it signs them in.', ['name' => $customer->name]));
    }

    public function toggle(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->company_id === $request->user()->company_id, 403);

        $customer->update(['is_active' => ! $customer->is_active]);

        return back()->with('success', $customer->is_active
            ? 'Customer reactivated.'
            : 'Customer deactivated. They can no longer sign in and will receive no further updates.');
    }
}
