<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SupportAccessController extends Controller
{
    public function staff(Request $request, User $user): RedirectResponse
    {
        abort_if($user->isPlatformOwner() || ! $user->company_id || ! $user->is_active, 422, 'Choose an active company staff account.');
        $request->session()->put([
            'support_owner_id' => $request->user()->id,
            'support_company_id' => $user->company_id,
            'support_staff_name' => $user->name,
        ]);
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->route('dashboard');
    }

    public function returnToOwner(Request $request): RedirectResponse
    {
        $ownerId = $request->session()->get('support_owner_id');
        $owner = $ownerId ? User::where('role', 'system_admin')->find($ownerId) : null;
        abort_unless($owner, 403);
        $companyId = $request->session()->pull('support_company_id');
        $request->session()->forget(['support_owner_id', 'support_staff_name']);
        Auth::login($owner);
        $request->session()->regenerate();
        return $companyId ? redirect()->route('owner.companies.show', $companyId) : redirect()->route('owner.dashboard');
    }

    public function customer(Request $request, Customer $customer): RedirectResponse
    {
        $phone = preg_replace('/\D+/', '', $customer->whatsapp_number ?: $customer->phone);
        abort_if(! $phone, 422, 'The customer does not have a valid phone number.');
        $request->session()->put([
            'customer_phone_digits' => $phone,
            'customer_preview_owner_id' => $request->user()->id,
            'customer_preview_company_id' => $customer->company_id,
        ]);
        return redirect()->route('customer.dashboard');
    }

    public function exitCustomer(Request $request): RedirectResponse
    {
        $ownerId = $request->session()->get('customer_preview_owner_id');
        abort_unless($request->user()?->id === $ownerId && $request->user()->isPlatformOwner(), 403);
        $companyId = $request->session()->pull('customer_preview_company_id');
        $request->session()->forget(['customer_phone_digits', 'customer_preview_owner_id']);
        return $companyId ? redirect()->route('owner.companies.show', $companyId) : redirect()->route('owner.dashboard');
    }
}
