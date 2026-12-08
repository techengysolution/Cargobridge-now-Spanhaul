<?php

return [
    // Usage-based platform billing (v2 pricing): companies pay for what moves.
    'currency' => env('BILLING_CURRENCY', 'GHS'),

    'units' => [
        'shipment' => (float) env('BILLING_SHIPMENT_UNIT', 1.00),
        // Owner decision 2026-12-07: the SMS unit is GHS 0.05, half the
        // previous 0.10, so a company's per-package cost stays low enough to
        // pass through to importers as a small digital line. Every fallback
        // default in PlatformCostService and UsageBillingService must match
        // this number, or a missing env var silently re-bills at 0.10.
        'sms' => (float) env('BILLING_SMS_UNIT', 0.05),
        'whatsapp' => (float) env('BILLING_WHATSAPP_UNIT', 0.20),
    ],

    // Monthly shipment volume => discounted per-shipment unit price.
    'shipment_rebates' => [
        2000 => 0.75,
        5000 => 0.50,
    ],

    // Annual/top-up credit bonus.
    'topup_bonus' => (float) env('BILLING_TOPUP_BONUS', 0.10),

    // Free pilot allowance: every company starts here and messaging is
    // automatic. Once the free SMS is used up (or the pilot month ends) and the
    // company is not yet on a paid plan, SMS is switched off and updates are
    // delivered in-app only, until the account is upgraded.
    'pilot' => [
        // Free SMS a company may send in its pilot month (business updates only;
        // login/OTP codes are never capped, so sign-in keeps working).
        // The owner raised this from 50 to 100 on 28 September 2026. The
        // statement must never charge for a message inside this allowance —
        // "free" on a brochure and "free" on the invoice have to agree.
        'free_sms' => (int) env('PILOT_FREE_SMS', 100),
        // Length of the pilot month in days.
        'period_days' => (int) env('PILOT_PERIOD_DAYS', 30),
        // Plan names that count as "paid/upgraded" (messaging uncapped). Any
        // other plan — or no plan — is the free pilot. Defaults to none, so a
        // company is upgraded only once it has an active subscription.
        'paid_plans' => array_values(array_filter(array_map('trim', explode(',', env('PILOT_PAID_PLANS', ''))))),
    ],
];
