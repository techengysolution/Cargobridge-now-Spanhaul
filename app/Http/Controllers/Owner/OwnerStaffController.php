<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class OwnerStaffController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function store(Request $request, Company $company): RedirectResponse
    {
        abort_if($company->users()->count() >= $company->staff_limit, 422, 'This company has reached its staff limit.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::in(['company_admin', 'china_warehouse', 'ghana_operations'])],
            'password' => User::PASSWORD_RULES,
        ]);

        $user = User::create([
            ...$data,
            'company_id' => $company->id,
            'password' => Hash::make($data['password']),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $this->activity->record('staff.created', $user,
            "Created {$user->name} (".str_replace('_', ' ', $user->role).") at {$company->name}.");

        return back()->with('success', __('Staff account created.'));
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->assertManageable($user);

        $data = $request->validate(['password' => User::PASSWORD_RULES]);
        $user->update(['password' => Hash::make($data['password'])]);

        $this->activity->record('staff.password_reset', $user,
            "Reset the password for {$user->name}.");

        return back()->with('success', $user->name."'s password was reset.");
    }

    public function toggle(User $user): RedirectResponse
    {
        $this->assertManageable($user);
        abort_if($user->is_active && $user->isCompanyAdmin()
            && User::query()
                ->where('company_id', $user->company_id)
                ->where('role', 'company_admin')
                ->where('is_active', true)
                ->count() <= 1,
            422,
            'Add another active company administrator before disabling this account.'
        );

        $user->update(['is_active' => ! $user->is_active]);

        $this->activity->record($user->is_active ? 'staff.enabled' : 'staff.disabled', $user,
            ($user->is_active ? 'Enabled ' : 'Disabled ').$user->name.'.');

        return back()->with('success', $user->is_active ? 'Staff account enabled.' : 'Staff account disabled.');
    }

    /**
     * The owner must never disable or reset the platform owner account, and
     * these routes only ever apply to company staff — not to importers, who
     * have no password at all.
     */
    private function assertManageable(User $user): void
    {
        abort_if($user->isPlatformOwner(), 403, 'The platform owner account cannot be changed here.');
        abort_unless((bool) $user->company_id, 422, 'Only company staff accounts can be managed here.');
    }
}
