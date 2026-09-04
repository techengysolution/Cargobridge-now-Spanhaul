<?php

namespace App\Http\Controllers;

use App\Services\UsageBillingService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The shipping company's own view of platform usage and billing: live counts,
 * the running estimate at the published unit prices, issued statements and
 * prepaid credit. Read-only — issuing statements and recording top-ups stays
 * with the platform operator in the control portal.
 */
class UsageBillingController extends Controller
{
    public function __construct(private readonly UsageBillingService $billing) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Usage/Index', [
            'company' => $request->user()->company->only(['id', 'name']),
            'usage' => $this->billing->portalPayload($request->user()->company),
        ]);
    }
}
