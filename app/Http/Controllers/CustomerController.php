<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $customers = Customer::withCount('packages')
            ->when($request->string('search')->toString(), fn ($q, $search) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")->orWhere('customer_code', 'like', "%{$search}%")))
            ->latest()->paginate(20)->withQueryString();

        return Inertia::render('Customers/Index', ['customers' => $customers, 'filters' => $request->only('search')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'whatsapp_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'preferred_channels' => ['required', 'array', 'min:1'],
            'preferred_channels.*' => [Rule::in(['whatsapp', 'email'])],
            'communication_consent' => ['accepted'],
        ]);

        $next = (int) Customer::where('company_id', $companyId)->max('id') + 1;
        $data += ['company_id' => $companyId, 'customer_code' => 'C-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT), 'consent_recorded_at' => now()];
        Customer::create($data);

        return back()->with('success', 'Customer created successfully.');
    }
}
