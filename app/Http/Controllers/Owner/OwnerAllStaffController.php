<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every staff account across every shipping company.
 *
 * The owner has no company_id, so the BelongsToCompany global scope on other
 * models does not restrict anything here — but User has no such scope either,
 * so the platform owner is excluded explicitly.
 */
class OwnerAllStaffController extends Controller
{
    public const ROLES = ['company_admin', 'china_warehouse', 'ghana_operations'];

    public function __invoke(Request $request): Response
    {
        $search = trim((string) $request->query('search'));
        $role = (string) $request->query('role');
        $status = (string) $request->query('status');

        $staff = User::query()
            ->whereNotNull('company_id')
            ->with('company:id,name,slug,status')
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->when(in_array($role, self::ROLES, true), fn ($query) => $query->where('role', $role))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'disabled', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Owner/Staff/Index', [
            'staff' => $staff,
            'filters' => ['search' => $search, 'role' => $role, 'status' => $status],
            'totals' => [
                'all' => User::whereNotNull('company_id')->count(),
                'active' => User::whereNotNull('company_id')->where('is_active', true)->count(),
                'disabled' => User::whereNotNull('company_id')->where('is_active', false)->count(),
                'by_role' => User::whereNotNull('company_id')
                    ->selectRaw('role, count(*) as total')
                    ->groupBy('role')
                    ->pluck('total', 'role'),
            ],
        ]);
    }
}
