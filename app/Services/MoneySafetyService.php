<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;

/**
 * The two ways money quietly stops things working, in one place.
 *
 * 1. The SMS account runs out. Customer updates then fail silently from the
 *    importer's side — the cargo keeps moving but nobody is told, and the
 *    phone calls start.
 * 2. A company's prepaid credit runs out and nobody noticed until the invoice.
 *
 * Both are cheap to check and expensive to discover late. They are reported as
 * plain sentences with the figures that produced them, because the reader is
 * running a freight office, not a dashboard.
 *
 * No network calls happen here: the SMS balance is whatever was last recorded,
 * so rendering a dashboard can never hang on a provider.
 */
class MoneySafetyService
{
    public function __construct(
        private readonly SmsGatewayService $sms,
        private readonly UsageBillingService $billing,
    ) {}

    /**
     * Warnings for a company's administrators, most urgent first.
     *
     * @return array<int, array{key: string, level: string, title: string, detail: string, href: ?string}>
     */
    public function warnings(Company $company): array
    {
        return array_values(array_filter([
            $this->smsBalanceWarning(),
            $this->creditWarning($company),
        ]));
    }

    /** How many customer updates the account can still send. */
    public function smsBalanceWarning(): ?array
    {
        $status = $this->sms->balanceStatus();

        if (! in_array($status['state'], ['low', 'critical'], true)) {
            return null;
        }

        $balance = (int) $status['balance'];
        $critical = $status['state'] === 'critical';

        return [
            'key' => 'sms_balance',
            'level' => $critical ? 'critical' : 'warning',
            'title' => $critical
                ? 'Customer text updates may stop today'
                : 'Customer text updates are running low',
            'detail' => $critical
                ? "The messaging account has {$balance} message credits left, below the {$status['critical_at']} line. "
                    .'Updates to importers will start failing when it reaches zero. TechEngy has been alerted.'
                : "The messaging account has {$balance} message credits left, below the {$status['warning_at']} line. "
                    .'TechEngy has been alerted and will top it up — no action needed from you.',
            'href' => null,
        ];
    }

    /** Prepaid platform credit against what this month is on track to cost. */
    public function creditWarning(Company $company): ?array
    {
        $health = $this->billing->creditHealth($company);

        if (! in_array($health['state'], ['low', 'exhausted'], true)) {
            return null;
        }

        $currency = $health['currency'];
        $balance = number_format($health['balance'], 2);
        $projected = number_format($health['projected_month'], 2);
        $shortfall = number_format($health['shortfall'], 2);

        return [
            'key' => 'usage_credit',
            'level' => $health['state'] === 'exhausted' ? 'critical' : 'warning',
            'title' => $health['state'] === 'exhausted'
                ? 'Prepaid usage credit is used up'
                : 'Prepaid usage credit will not cover this month',
            'detail' => $health['state'] === 'exhausted'
                ? "Credit balance is {$currency} {$balance} against a month on track to cost {$currency} {$projected}. "
                    .'Top up to keep SMS updates running and avoid a separate invoice.'
                : "Credit balance is {$currency} {$balance} against a month on track to cost {$currency} {$projected} — "
                    ."about {$currency} {$shortfall} short. Top up from the usage page.",
            'href' => null,
        ];
    }
}
