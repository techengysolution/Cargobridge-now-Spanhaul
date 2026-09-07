<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\CreditTopup;
use App\Models\Notification;
use App\Models\UsageStatement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

    /**
     * Billable shipment units inside a period.
     *
     * Each confirmed consolidation — several of one importer's packages shipped
     * as a single chargeable CBM unit — counts as ONE shipment. Packages that
     * have not joined a confirmed consolidation each count as one. This is the
     * "consolidate and pay for one, not a hundred" discount on the per-unit
     * platform fee. A policy on "reduces the usage cost" from Techengy: because
     * a 100-package group becomes one full package, it is metered as one unit
     * and sends the importer one update instead of a hundred.
     */
    public function billableUnits(Company $company, Carbon $start, Carbon $end): array
    {
        // One unit per confirmed consolidation, attributed to the period it was
        // confirmed (or, failing that, created) within.
        $consolidations = Consolidation::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('status', 'confirmed')
            ->where(function ($q) use ($start, $end) {
                $q->whereNotNull('confirmed_at')->whereBetween('confirmed_at', [$start, $end])
                    ->orWhere(function ($q2) use ($start, $end) {
                        $q2->whereNull('confirmed_at')->whereBetween('created_at', [$start, $end]);
                    });
            })
            ->count();

        // Individual packages stay billable unless a confirmed consolidation
        // already accounts for them (that group is counted once above).
        $packages = $company->packages()
            ->where(function ($q) {
                $q->whereNull('consolidation_id')
                    ->orWhereHas('consolidation', fn ($c) => $c->where('status', '!=', 'confirmed'));
            })
            ->whereBetween('created_at', [$start, $end])
            ->count();

        return [
            'packages' => $packages,
            'consolidations' => $consolidations,
            'total' => $packages + $consolidations,
        ];
    }

    /** Billable units for a company inside a period. */
    public function usage(Company $company, Carbon $start, Carbon $end): array
    {
        $units = $this->billableUnits($company, $start, $end);

        return [
            'shipments' => $units['total'],
            'packages' => $units['packages'],
            'consolidations' => $units['consolidations'],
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
            'packages_count' => $usage['packages'],
            'consolidations_count' => $usage['consolidations'],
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
            'pilot' => app(SmsMessagingGate::class)->pilotInfo($company),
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

    /**
     * Record prepaid usage credit.
     *
     * The "Prepay Bonus" applies only to a full-year prepay: choose the annual
     * option and we add the configured +% extra credit for free. A regular
     * one-off top-up earns no bonus.
     */
    public function recordTopup(Company $company, float $amount, ?string $reference, ?int $userId, bool $annual = false): CreditTopup
    {
        return $company->creditTopups()->create([
            'amount' => $amount,
            'bonus' => $annual ? round($amount * (float) config('billing.topup_bonus', 0.10), 2) : 0.0,
            'is_annual' => $annual,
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

    /**
     * Backfill the new billing columns on rows created before the feature.
     *
     * Idempotent and non-destructive: it never changes a statement's billable
     * total, amounts, credits or status. Legacy statements were metered with
     * every package counted individually (consolidation collapse had not been
     * introduced), so their shipment count is the packages component and the
     * consolidation component is zero — a truthful split of the same total.
     * Top-ups predating the annual-only bonus are flagged annual whenever they
     * carry a recorded bonus, keeping the bonus and the flag in step; the bonus
     * figure itself is left untouched.
     *
     * Returns how many statements and top-ups were updated.
     */
    public function backfillLegacyHistory(): array
    {
        // Any statement whose breakdown is still 0/0 was created before the
        // consolidation columns existed. Its shipment total is the legacy
        // per-package count, so record that as the packages component.
        $statements = 0;
        if (Schema::hasColumn('usage_statements', 'packages_count')) {
            $statements = UsageStatement::query()
                ->where('packages_count', 0)
                ->where('consolidations_count', 0)
                ->update([
                    'packages_count' => DB::raw('shipments'),
                    'consolidations_count' => 0,
                ]);
        }

        $topups = 0;
        if (Schema::hasColumn('credit_topups', 'is_annual')) {
            $topups = CreditTopup::query()
                ->where('is_annual', false)
                ->where('bonus', '>', 0)
                ->update(['is_annual' => true]);
        }

        return ['statements' => $statements, 'topups' => $topups];
    }
}
