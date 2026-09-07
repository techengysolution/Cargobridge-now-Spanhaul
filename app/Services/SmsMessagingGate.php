<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Notification;
use Illuminate\Support\Carbon;

/**
 * Decides whether a company may still send business-update SMS.
 *
 * Every company starts on the free pilot: a one-month window with a free SMS
 * allowance. Once the allowance is used up (or the month ends) and the company
 * is not on a paid plan, SMS is switched off and updates are delivered in-app
 * instead — automatically, until the account is upgraded. Login/OTP codes are
 * never counted or capped, so sign-in keeps working regardless.
 */
class SmsMessagingGate
{
    /** @var array<int, bool> Memoized per company for one request. */
    private array $allowed = [];

    public function allowed(Company $company): bool
    {
        if (! $company->exists) {
            return false;
        }

        return $this->allowed[$company->id] ??= $this->resolve($company);
    }

    /** A snapshot for the company's usage page. */
    public function pilotInfo(Company $company): array
    {
        $free = (int) config('billing.pilot.free_sms', 50);
        $used = $this->smsUsedInPilot($company);

        return [
            'active' => ! $this->isUpgraded($company),
            'upgraded' => $this->isUpgraded($company),
            'free_limit' => $free,
            'used' => $used,
            'remaining' => max(0, $free - $used),
            'app_only' => ! $this->allowed($company),
            'window_ends' => $this->pilotEnd($company)->toDateString(),
        ];
    }

    private function resolve(Company $company): bool
    {
        if ($this->isUpgraded($company)) {
            return true;
        }

        // Still within the pilot window AND under the free SMS count.
        if (now()->greaterThan($this->pilotEnd($company))) {
            return false;
        }

        return $this->smsUsedInPilot($company) < (int) config('billing.pilot.free_sms', 50);
    }

    /** Paid/upgraded = has an active subscription, or is on a configured paid plan. */
    private function isUpgraded(Company $company): bool
    {
        if ($company->subscription?->is_active) {
            return true;
        }

        $plan = strtolower((string) $company->plan);
        $paid = array_map('strtolower', config('billing.pilot.paid_plans', []));

        return in_array($plan, $paid, true);
    }

    private function pilotStart(Company $company): Carbon
    {
        return ($company->activated_at ?? $company->created_at)->copy();
    }

    private function pilotEnd(Company $company): Carbon
    {
        return $this->pilotStart($company)->addDays((int) config('billing.pilot.period_days', 30));
    }

    /** Business-update SMS sent in the pilot window (login/OTP codes excluded). */
    private function smsUsedInPilot(Company $company): int
    {
        return Notification::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('channel', 'sms')
            ->where('event_type', '!=', 'customer_login_code')
            ->whereBetween('created_at', [$this->pilotStart($company), now()])
            ->count();
    }
}
