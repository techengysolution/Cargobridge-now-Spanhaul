<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CreditTopup;
use App\Models\Notification;
use App\Models\UsageStatement;
use Illuminate\Support\Carbon;

/**
 * Usage-based platform billing (v2 pricing): GHS per shipment, per SMS and per
 * WhatsApp message, with volume rebates and prepaid credit. Every number is
 * derived from live records (packages + delivered notifications), so the
 * statement the company sees is the same math Techengy bills on.
 */
class UsageBillingService
{
    public function currency(): string
    {
        return config('billing.currency', 'GHS');
    }

    /** Billable units for a company inside a period. */
    public function usage(Company $company, Carbon $start, Carbon $end): array
    {
        return [
            'shipments' => $company->packages()->whereBetween('created_at', [$start, $end])->count(),
            'sms' => Notification::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('channel', 'sms')
                ->whereIn('delivery_status', ['sent', 'delivered'])
                ->whereBetween('created_at', [$start, $end])->count(),
            'whatsapp' => Notification::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('channel', 'whatsapp')
                ->whereIn('delivery_status', ['sent', 'delivered'])
                ->whereBetween('created_at', [$start, $end])->count(),
        ];
    }

    /** Per-shipment unit price + rebate percent for a monthly volume. */
    public function shipmentPricing(int $shipments): array
    {
        $rate = (float) config('billing.units.shipment', 1.0);
        $rebate = 0;
        foreach (config('billing.shipment_rebates', []) as $threshold => $discounted) {
            if ($shipments >= (int) $threshold) {
                $rate = (float) $discounted;
                $rebate = (int) round((1 - $discounted / (float) config('billing.units.shipment', 1.0)) * 100);
            }
        }

        return ['rate' => $rate, 'rebate_percent' => $rebate];
    }

    /** Full priced breakdown for a period (live estimate or statement input). */
    public function estimate(Company $company, Carbon $start, Carbon $end): array
    {
        $usage = $this->usage($company, $start, $end);
        $pricing = $this->shipmentPricing($usage['shipments']);

        $shipmentsAmount = round($usage['shipments'] * $pricing['rate'], 2);
        $smsAmount = round($usage['sms'] * (float) config('billing.units.sms', 0.10), 2);
        $whatsappAmount = round($usage['whatsapp'] * (float) config('billing.units.whatsapp', 0.20), 2);

        return [
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'currency' => $this->currency(),
            'shipments' => $usage['shipments'],
            'sms_count' => $usage['sms'],
            'whatsapp_count' => $usage['whatsapp'],
            'shipment_rate' => $pricing['rate'],
            'sms_rate' => (float) config('billing.units.sms', 0.10),
            'whatsapp_rate' => (float) config('billing.units.whatsapp', 0.20),
            'rebate_percent' => $pricing['rebate_percent'],
            'shipments_amount' => $shipmentsAmount,
            'sms_amount' => $smsAmount,
            'whatsapp_amount' => $whatsappAmount,
            'total' => round($shipmentsAmount + $smsAmount + $whatsappAmount, 2),
            'rebate_tiers' => config('billing.shipment_rebates', []),
        ];
    }

    /** Everything a portal page needs: live estimate, statements, credit, price card. */
    public function portalPayload(Company $company): array
    {
        $period = now()->startOfMonth();

        return [
            'pricing' => [
                'currency' => $this->currency(),
                'units' => config('billing.units', []),
                'rebates' => config('billing.shipment_rebates', []),
                'topup_bonus' => config('billing.topup_bonus', 0.10),
            ],
            'current' => $this->estimate($company, $period, now()),
            'creditBalance' => $this->creditBalance($company),
            'statements' => $company->usageStatements()->latest('period_start')->limit(12)->get(),
            'topups' => $company->creditTopups()->latest()->limit(12)->get(),
        ];
    }

    /** Prepaid credit still available (top-ups + bonus minus applied credits). */
    public function creditBalance(Company $company): float
    {
        $in = (float) $company->creditTopups()->sum('amount')
            + (float) $company->creditTopups()->sum('bonus');
        $out = (float) $company->usageStatements()->sum('credits_applied');

        return round(max(0, $in - $out), 2);
    }

    public function recordTopup(Company $company, float $amount, ?string $reference, ?int $userId): CreditTopup
    {
        return $company->creditTopups()->create([
            'amount' => $amount,
            'bonus' => round($amount * (float) config('billing.topup_bonus', 0.10), 2),
            'reference' => $reference,
            'recorded_by' => $userId,
        ]);
    }

    /**
     * Issue the statement for a monthly period. Idempotent: an existing
     * statement for the period is returned untouched. Credits are applied at
     * issue time; whatever they cover marks the statement paid.
     */
    public function closePeriod(Company $company, Carbon $periodStart, ?int $userId): UsageStatement
    {
        $periodStart = $periodStart->copy()->startOfMonth();
        $existing = $company->usageStatements()->where('period_start', $periodStart)->first();
        if ($existing) {
            return $existing;
        }

        $estimate = $this->estimate($company, $periodStart, $periodStart->copy()->endOfMonth());
        unset($estimate['currency'], $estimate['rebate_tiers']);
        $balance = $this->creditBalance($company);
        $credits = round(min($balance, $estimate['total']), 2);

        return $company->usageStatements()->create([
            ...$estimate,
            'credits_applied' => $credits,
            'status' => $credits >= $estimate['total'] ? 'paid' : 'issued',
            'issued_by' => $userId,
        ]);
    }
}
