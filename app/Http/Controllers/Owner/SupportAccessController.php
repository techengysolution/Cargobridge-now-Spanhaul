<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class SupportAccessController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function staff(Request $request, User $user): Response
    {
        abort_if($user->isPlatformOwner() || ! $user->company_id || ! $user->is_active, 422, 'Choose an active company staff account.');
        $request->session()->put([
            'support_owner_id' => $request->user()->id,
            'support_company_id' => $user->company_id,
            'support_staff_name' => $user->name,
        ]);
        $this->activity->record('support.previewed_staff', $user,
            "Previewed the staff interface as {$user->name} (".$user->company?->name.').');

        Auth::login($user);
        $request->session()->regenerate();

        return Inertia::location(route('dashboard'));
    }

    public function returnToOwner(Request $request): Response
    {
        $ownerId = $request->session()->get('support_owner_id');
        $owner = $ownerId ? User::where('role', 'system_admin')->find($ownerId) : null;
        abort_unless($owner, 403);
        $companyId = $request->session()->pull('support_company_id');
        $request->session()->forget(['support_owner_id', 'support_staff_name']);
        Auth::login($owner);
        $request->session()->regenerate();

        return Inertia::location($companyId ? route('owner.companies.show', $companyId) : route('owner.dashboard'));
    }

    public function customer(Request $request, Customer $customer): Response
    {
        $phone = preg_replace('/\D+/', '', $customer->whatsapp_number ?: $customer->phone);
        abort_if(! $phone, 422, 'The customer does not have a valid phone number.');
        $request->session()->put([
            'customer_phone_digits' => $phone,
            'customer_preview_owner_id' => $request->user()->id,
            'customer_preview_company_id' => $customer->company_id,
        ]);
        $this->activity->record('support.previewed_customer', $customer,
            "Previewed the customer portal as {$customer->name} (".$customer->company?->name.').');

        return Inertia::location(route('customer.dashboard'));
    }

    public function exitCustomer(Request $request): Response
    {
        $ownerId = $request->session()->get('customer_preview_owner_id');
        abort_unless($request->user()?->id === $ownerId && $request->user()->isPlatformOwner(), 403);
        $companyId = $request->session()->pull('customer_preview_company_id');
        $request->session()->forget(['customer_phone_digits', 'customer_preview_owner_id']);

        return Inertia::location($companyId ? route('owner.companies.show', $companyId) : route('owner.dashboard'));
    }

    // Staff (company_admin) previewing an importer under same company - for training
    // Works also when owner is already previewing as staff (chained preview)
    public function customerAsStaff(Request $request, Customer $customer): Response
    {
        $user = $request->user();
        abort_unless($user && $user->company_id === $customer->company_id, 403, 'Customer belongs to different company.');
        abort_unless($user->isCompanyAdmin() || $user->role === 'company_admin', 403, 'Only company admin can preview importer portal.');
        $phone = preg_replace('/\D+/', '', $customer->whatsapp_number ?: $customer->phone);
        abort_if(! $phone, 422, 'The customer does not have a valid phone number.');

        $request->session()->put([
            'customer_phone_digits' => $phone,
            'customer_preview_staff_id' => $user->id,
            'customer_preview_company_id' => $customer->company_id,
            'customer_preview_staff_name' => $user->name,
        ]);
        $this->activity->record('support.previewed_customer_as_staff', $customer,
            "Staff {$user->name} previewed customer portal as {$customer->name} (".$customer->company?->name.').');

        return Inertia::location(route('customer.dashboard'));
    }

    public function exitCustomerToStaff(Request $request): Response
    {
        $staffId = $request->session()->get('customer_preview_staff_id');
        $companyId = $request->session()->pull('customer_preview_company_id');
        $request->session()->forget(['customer_phone_digits', 'customer_preview_staff_id', 'customer_preview_staff_name']);

        if ($staffId) {
            $staff = User::find($staffId);
            if ($staff) {
                Auth::login($staff);
                $request->session()->regenerate();
                // Preserve owner preview if it exists (owner -> staff -> customer chain)
                return Inertia::location(route('customers.index'));
            }
        }
        return Inertia::location(route('dashboard'));
    }
}
