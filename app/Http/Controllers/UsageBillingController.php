<?php

namespace App\Http\Controllers;

use App\Services\MoneySafetyService;
use App\Services\SmsGatewayService;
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
    public function __construct(
        private readonly UsageBillingService $billing,
        private readonly MoneySafetyService $moneySafety,
        private readonly SmsGatewayService $sms,
    ) {}

    public function index(Request $request): Response
    {
        $company = $request->user()->company;

        return Inertia::render('Usage/Index', [
            'company' => $company->only(['id', 'name']),
            'usage' => $this->billing->portalPayload($company),
            // What the platform has cost this company this month: the rate in
            // force, the average per package, and the messages that belong to
            // no parcel. Company admin only — this page already is.
            'platform' => app(\App\Services\PlatformCostService::class)->companySummary($company),
            'warnings' => $this->moneySafety->warnings($company),
            // What the platform last read from the messaging account. Shown
            // read-only: the shipping company does not own that account, it
            // only needs to know whether its customers are still being reached.
            'smsAccount' => $this->sms->balanceStatus(),
        ]);
    }
}
