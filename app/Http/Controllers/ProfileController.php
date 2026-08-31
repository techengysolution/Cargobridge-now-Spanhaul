<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $isLastActiveAdmin = $user->company_id && $user->isCompanyAdmin()
            && User::query()
                ->where('company_id', $user->company_id)
                ->where('role', 'company_admin')
                ->where('is_active', true)
                ->count() <= 1;

        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => session('status'),
            // Protected accounts must never be offered a destructive control
            // that can only end in an error or lock a tenant out of admin tools.
            'canDeleteAccount' => ! $user->isPlatformOwner() && ! $isLastActiveAdmin,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        abort_if($user->isPlatformOwner(), 403, 'The platform-owner account cannot be deleted from the profile page.');
        if ($user->company_id && $user->isCompanyAdmin()
            && User::query()
                ->where('company_id', $user->company_id)
                ->where('role', 'company_admin')
                ->where('is_active', true)
                ->count() <= 1) {
            throw ValidationException::withMessages([
                'password' => 'Add another active company administrator before deleting this account.',
            ]);
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
