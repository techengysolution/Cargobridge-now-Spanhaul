<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class OwnerStaffController extends Controller
{
    public function store(Request $request, Company $company): RedirectResponse
    {
        abort_if($company->users()->count() >= $company->staff_limit, 422, 'This company has reached its staff limit.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::in(['company_admin', 'china_warehouse', 'ghana_operations'])],
            'password' => ['required', 'string', 'min:12'],
        ]);
        User::create([...$data, 'company_id' => $company->id, 'password' => Hash::make($data['password']), 'email_verified_at' => now(), 'is_active' => true]);
        return back()->with('success', 'Staff account created.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        abort_if($user->isPlatformOwner(), 403);
        $data = $request->validate(['password' => ['required', 'string', 'min:8']]);
        $user->update(['password' => Hash::make($data['password'])]);
        return back()->with('success', $user->name."'s password was reset.");
    }

    public function toggle(User $user): RedirectResponse
    {
        abort_if($user->isPlatformOwner(), 403);
        $user->update(['is_active' => ! $user->is_active]);
        return back()->with('success', $user->is_active ? 'Staff account enabled.' : 'Staff account disabled.');
    }
}
