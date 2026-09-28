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
        $sms = $this->smsBilling($company, $start, $end);

        return [
            'shipments' => $units['total'],
            'packages' => $units['packages'],
            'consolidations' => $units['consolidations'],
            // Only messages the company actually paid for are billable: the
            // free pilot allowance the platform promised is subtracted here, or
            // "free" on the brochure and "free" on the invoice stop agreeing.
            'sms' => $sms['billable'],
            'sms_free' => $sms['free'],
            'sms_sent' => $sms['sent'],
            'whatsapp' => Notification::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('channel', 'whatsapp')
                ->reached()
                ->whereBetween('created_at', [$start, $end])->count(),
        ];
    }

    /**
     * The free business-update SMS the platform promised a company.
     *
     * Raised from 50 to 100 by the owner on 28 September 2026. Upgrading a
     * company removes the CAP on messages, not the promise: the first hundred
     * business updates stay free either way, which is why this does not drop to
     * zero on a paid plan. Login codes are never part of the allowance — they
     * are counted and billed separately, because a person asking for a sign-in
     * code must never be blocked by a marketing allowance.
     */
    public function pilotFreeAllowance(Company $company): int
    {
        return (int) config('billing.pilot.free_sms', 100);
    }

    /**
     * Business-update SMS that went out before a moment (login codes excluded).
     *
     * "Went out" is the same test billing uses — the gateway took it — so the
     * free allowance cannot be spent on messages that never left the platform.
     */
    /**
     * A message the importer asked us for, not a business update we sent.
     *
     * One list, read by every meter: a sign-in code is free and spends nothing
     * of the allowance. Adding a second such event later is a one-line change
     * here, on purpose.
     */
    public const SERVICE_EVENTS = ['customer_login_code'];

    public static function isServiceEvent(?string $eventType): bool
    {
        return in_array((string) $eventType, self::SERVICE_EVENTS, true);
    }

    public function businessSmsBefore(Company $company, Carbon $before): int
    {
        return Notification::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('channel', 'sms')
            ->whereNotIn('event_type', self::SERVICE_EVENTS)
            ->where('created_at', '<', $before)
            ->reached()
            ->count();
    }

    /**
     * Messages inside a period, split into what is free and what is billable.
     *
     * The allowance is spent in the order messages went out, so a period that
     * contains the last of it bills only the rest. Both the statement and every
     * importer bill use this arithmetic, so the two documents can never
     * disagree about whether a given message was free.
     *
     * ── A sign-in code is free (owner, 28 September 2026) ───────────────────
     *
     * "Sign codes should not be charged for." He asked for it twice, and the
     * reason he gave is the rule: "A login code must never be blocked by a
     * marketing allowance running out – that's a safety rule, not a billing
     * choice." So a sign-in code is free AND it does not spend the free
     * hundred: a company that signs its importers in all month has lost nothing
     * of its promised business-update allowance.
     *
     * @return array{sent: int, free: int, billable: int, service: int}
     */
    public function smsBilling(Company $company, Carbon $start, Carbon $end): array
    {
        $rows = Notification::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('channel', 'sms')
            ->reached()
            ->whereBetween('created_at', [$start, $end])
            ->get(['id', 'event_type']);

        $business = $rows->reject(fn ($row) => self::isServiceEvent($row->event_type))->count();
        $service = $rows->count() - $business;

        /* Business messages are counted before this period to find how much of
           the hundred is left. Sign-in codes are deliberately not counted there
           either — they never spend it. */
        $freeRemaining = max(0, $this->pilotFreeAllowance($company) - $this->businessSmsBefore($company, $start));
        $included = min($business, $freeRemaining);

        return [
            'sent' => $rows->count(),
            'free' => $included + $service,
            'billable' => $business - $included,
            'service' => $service,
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
            'sms_free_count' => $usage['sms_free'],
            'sms_sent_count' => $usage['sms_sent'],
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
     * Is this company's prepaid credit about to run out?
     *
     * Only a company that prepays can run out of credit. A company with no
     * top-ups is on the pilot/statement path — it is billed after the fact and
     * has nothing to run out of — so it is never flagged here. That keeps the
     * warning worth reading instead of firing at every new account.
     *
     * "Low" compares what is left against what this month is on track to cost
     * (month-to-date run rate projected to the end of the month). Comparing
     * against the month-to-date figure alone would call a company safe on the
     * 2nd of the month and broke on the 28th.
     */
    public function creditHealth(Company $company): array
    {
        $balance = $this->creditBalance($company);
        $prepaid = (float) $company->creditTopups()->sum('amount') > 0;

        $periodStart = now()->startOfMonth();
        $monthToDate = (float) $this->estimate($company, $periodStart, now())['total'];
        $daysElapsed = max(1, (int) $periodStart->diffInDays(now()) + 1);
        $projected = round($monthToDate / $daysElapsed * (int) $periodStart->daysInMonth, 2);

        $state = 'ok';
        if ($prepaid) {
            if ($balance <= 0) {
                $state = 'exhausted';
            } elseif ($balance < $projected) {
                $state = 'low';
            }
        }

        return [
            'state' => $state,
            'prepaid' => $prepaid,
            'balance' => $balance,
            'month_to_date' => $monthToDate,
            'projected_month' => $projected,
            'shortfall' => max(0, round($projected - $balance, 2)),
            'currency' => $this->currency(),
        ];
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
        // sms_sent_count is for the reader, not the ledger: the statement
        // stores what was billed and what was free, which is what it can defend.
        unset($estimate['currency'], $estimate['rebate_tiers'], $estimate['sms_sent_count']);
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
