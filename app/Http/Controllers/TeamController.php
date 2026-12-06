<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\StaffPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A shipping company manages its own team.
 *
 * The company administrator creates staff accounts (China warehouse, Ghana
 * operations, further admins), each with its own login, assigns what each can
 * do via the role, and can suspend or reactivate them. Everything is scoped to
 * the acting admin's own company — never another company, never the owner.
 */
class TeamController extends Controller
{
    /**
     * The roles a company can create. 'clearing_agent' is deliberately in this
     * list: the agent who clears the cargo at the port is not the company's
     * staff, but they do need a login of their own — and that login is confined
     * to the customs worklist (see ConfineClearingAgent).
     */
    private const ROLES = ['company_admin', 'china_warehouse', 'ghana_operations', 'finance', 'clearing_agent'];

    public function index(Request $request): Response
    {
        $company = $request->user()->company;

        return Inertia::render('Team/Index', [
            'team' => $company->users()->orderBy('name')->get(['id', 'name', 'email', 'phone', 'role', 'is_active']),
            'staffLimit' => $company->staff_limit,
            'ownId' => $request->user()->id,
            'capabilities' => StaffPermissions::CAPABILITIES,
            'permissionMatrix' => app(StaffPermissions::class)->matrix((int) $company->id),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $request->user()->company;

        abort_if($company->users()->count() >= $company->staff_limit, 422, 'This company has reached its staff limit. Ask the platform owner to raise it.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::in(self::ROLES)],
            'password' => User::PASSWORD_RULES,
        ]);

        User::create([
            ...$data,
            'company_id' => $company->id,
            'password' => Hash::make($data['password']),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        return back()->with('success', $data['name'].' can now sign in as '.str_replace('_', ' ', $data['role']).'.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->assertOwnStaff($request, $user);
        abort_if($user->id === $request->user()->id, 422, 'You cannot change your own role. Ask another company administrator to change it.');

        $data = $request->validate(['role' => ['required', Rule::in(self::ROLES)]]);

        $user->update(['role' => $data['role']]);

        return back()->with('success', $user->name.' is now '.str_replace('_', ' ', $data['role']).'.');
    }

    public function toggle(Request $request, User $user): RedirectResponse
    {
        $this->assertOwnStaff($request, $user);
        abort_if($user->id === $request->user()->id, 422, 'You cannot suspend your own account.');

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', $user->is_active ? $user->name.' reactivated.' : $user->name.' suspended — they can no longer sign in.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->assertOwnStaff($request, $user);
        abort_if($user->id === $request->user()->id, 422, 'Use My Account to change your own password.');

        $data = $request->validate(['password' => User::PASSWORD_RULES]);
        $user->update(['password' => Hash::make($data['password'])]);

        return back()->with('success', $user->name."'s password was reset. Share it with them securely.");
    }

    /** Turn one area off (or back on) for one role in this company. */
    public function updatePermission(Request $request): RedirectResponse
    {
        $company = $request->user()->company;

        $data = $request->validate([
            'role' => ['required', Rule::in(self::ROLES)],
            'capability' => ['required', Rule::in(array_keys(StaffPermissions::CAPABILITIES))],
            'allowed' => ['required', 'boolean'],
        ]);

        app(StaffPermissions::class)->set(
            (int) $company->id,
            $data['role'],
            $data['capability'],
            (bool) $data['allowed'],
        );

        $what = str_replace('_', ' ', $data['capability']);
        $who = str_replace('_', ' ', $data['role']);

        return back()->with('success', $data['allowed'] ? "{$what} reopened for {$who}." : "{$what} turned off for {$who}.");
    }

    private function assertOwnStaff(Request $request, User $user): void
    {
        abort_unless($user->company_id === $request->user()->company_id && ! $user->isPlatformOwner(), 403);
    }
}
