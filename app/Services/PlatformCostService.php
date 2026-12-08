<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What the platform costs, per package and per shipment.
 *
 * The owner's ask of 28 September 2026: "add the cost of the sms to every
 * package and the volume rebate to every package in a batch". The pricing
 * document behind it (PRICING-STRUCTURE-2026-09-04.md v2, in the owner's Drive
 * folder) is the source of every number here: GHS 1.00 per shipment unit,
 * GHS 0.05 per SMS (owner decision 2026-12-07; was 0.10), GHS 0.20 per
 * WhatsApp, with the shipment unit rebated to
 * 0.75 above 2,000 shipments in a month and 0.50 above 5,000.
 *
 * TWO QUESTIONS, TWO ANSWERS — this matters, so it is written down rather than
 * left to whoever reads the code next:
 *
 *   "What did this package cost?" (internal — company admin and the owner)
 *       Every message carries ONE charge between the packages it covered:
 *       a message about three cartons gives each of them a third. Shares add
 *       up, across every package, to exactly the messages the company was
 *       billed for. Messages that name no package — a login code, a
 *       company-wide announcement — are not invented onto a parcel; they are
 *       reported as company-level.
 *
 *   "What does this importer pay for their messages?" (the bill)
 *       Whole messages, charged once: a message goes on the importer's first
 *       bill dated on or after the day it was sent. No fractions on a
 *       customer's paperwork, and no message charged twice across two bills.
 *
 * Both are honest, they answer different questions, and neither ever charges a
 * customer more than the company was billed.
 */
class PlatformCostService
{
    public function __construct(private UsageBillingService $usage) {}

    public function smsUnit(): float
    {
        return (float) config('billing.units.sms', 0.05);
    }

    public function whatsappUnit(): float
    {
        return (float) config('billing.units.whatsapp', 0.20);
    }

    /**
     * The per-unit price in force right now, with the volume rebate the company
     * has earned so far this month.
     *
     * The rebate is earned on MONTHLY volume (the pricing document's rule), so
     * mid-month the tier is not settled: `provisional` says so, and the portal
     * shows the month-to-date count beside the rate rather than pretending the
     * rate is final. The closed month's statement is the figure of record.
     */
    public function effectiveRate(Company $company, ?CarbonInterface $at = null): array
    {
        $at = $at ?: now();
        $monthStart = $at->copy()->startOfMonth();
        $units = $this->usage->billableUnits($company, $monthStart, $at);
        $pricing = $this->usage->shipmentPricing($units['total']);

        return [
            'rate' => (float) $pricing['rate'],
            'list_rate' => (float) config('billing.units.shipment', 1.0),
            'rebate_percent' => (int) $pricing['rebate_percent'],
            'shipments_this_month' => (int) $units['total'],
            'tiers' => config('billing.shipment_rebates', []),
            'month' => $monthStart->format('F Y'),
            'provisional' => $at->lessThan($monthStart->copy()->endOfMonth()),
        ];
    }

    /**
     * The share of ONE message that a given set of packages carries.
     *
     * Any message divides equally among the packages it covered — one message
     * about five cartons is a fifth each — and the set's share is the sum of
     * its members' shares, which is why the same number answers both "what did
     * this package cost" and "what did this batch cost".
     */
    public function messageShare(array $coverage, array $packageIds): float
    {
        if ($coverage === [] || $packageIds === []) {
            return 0.0;
        }

        $in = count(array_intersect($coverage, $packageIds));

        return $in > 0 ? $in / count($coverage) : 0.0;
    }

    /**
     * Messages that concern a set of packages, each split equally across the
     * packages it covered, with the free pilot allowance already applied.
     *
     * @param  Collection<int, int>  $packageIds
     * @return array{messages: list<array{id: int, channel: string, share: float, free: bool, coverage: list<int>, sent_at: ?string}>, sms: float, whatsapp: float, free_messages: float, sms_amount: float, whatsapp_amount: float, total: float}
     */
    public function attributedMessages(Company $company, Collection $packageIds, CarbonInterface $since, ?CarbonInterface $until = null): array
    {
        $ids = $packageIds->map(fn ($id) => (int) $id)->unique()->values()->all();
        $rows = $this->candidateMessages($company, $since, $until);
        $maps = $this->coverageMaps($company, $rows);
        $freeIds = $this->freeMessageIds($company, $rows, $since);

        $sms = 0.0;
        $whatsapp = 0.0;
        $freeMessages = 0.0;
        $lines = [];

        foreach ($rows as $row) {
            /* A message the importer asked us for — a sign-in code — is not a
               cost of any carton. It is free, and it belongs to the company, so
               it never lands on a parcel's cost even if a caller ties the row to
               one. (Found by a test that did exactly that.) */
            if ($this->isServiceMessage($row)) {
                continue;
            }

            $coverage = $this->resolveCoverage($row, $maps);
            $share = $this->messageShare($coverage, $ids);
            if ($share <= 0.0) {
                continue;
            }

            $isFree = in_array((int) $row->id, $freeIds, true);
            if ($row->channel === 'sms') {
                $isFree ? $freeMessages += $share : $sms += $share;
            } elseif (! $isFree) {
                $whatsapp += $share;
            }

            $lines[] = [
                'id' => (int) $row->id,
                'channel' => (string) $row->channel,
                'share' => round($share, 4),
                'free' => $isFree,
                'coverage' => $coverage,
                'sent_at' => $row->created_at?->toIso8601String(),
            ];
        }

        return [
            'messages' => $lines,
            'sms' => round($sms, 2),
            'whatsapp' => round($whatsapp, 2),
            'free_messages' => round($freeMessages, 2),
            'sms_amount' => round($sms * $this->smsUnit(), 2),
            'whatsapp_amount' => round($whatsapp * $this->whatsappUnit(), 2),
            'total' => round($sms * $this->smsUnit() + $whatsapp * $this->whatsappUnit(), 2),
        ];
    }

    /**
     * A company-level read on what the platform has cost this month: the rate
     * in force, what its packages carry, the average per package, and the
     * messages that belong to no parcel at all.
     *
     * That last figure is the honest one. A login code and a company-wide
     * announcement are real SMS the company pays for, and no amount of
     * arithmetic makes them a package's cost — so they are reported as what
     * they are instead of being spread over cargo that did not incur them.
     */
    public function companySummary(Company $company, ?CarbonInterface $at = null): array
    {
        $at = $at ?: now();
        $monthStart = $at->copy()->startOfMonth();
        $rate = $this->effectiveRate($company, $at);

        $packages = Package::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereBetween('created_at', [$monthStart, $at])
            ->with('consolidation:id,status')
            ->get(['id', 'company_id', 'consolidation_id', 'created_at']);

        $rows = $this->candidateMessages($company, $monthStart, $at);
        $maps = $this->coverageMaps($company, $rows);
        $freeIds = $this->freeMessageIds($company, $rows, $monthStart, $at);
        $packageIds = $packages->pluck('id')->map(fn ($id) => (int) $id)->all();

        $unitShares = $this->shipmentUnitsFor($packages, $company, $at);

        $sms = 0.0;
        $free = 0.0;
        $unattached = 0;
        $unattachedAmount = 0.0;
        $service = 0;
        foreach ($rows as $row) {
            /* Sign-in codes are company-level by nature: free, and never on a
               parcel. Counted here as what they are — messages the importer
               asked for — and counted separately from the other messages that
               name no parcel, because those two are different things: one is
               free for ever (owner, 30 September 2026: "Do not bill sign in
               codes"), the other is an announcement the company carries. A
               screen that adds them together cannot say either plainly. */
            if ($this->isServiceMessage($row)) {
                $unattached++;
                $service++;
                continue;
            }

            $coverage = $this->resolveCoverage($row, $maps);
            if ($coverage === []) {
                $unattached++;
                if (! in_array((int) $row->id, $freeIds, true) && $row->channel === 'sms') {
                    $unattachedAmount += $this->smsUnit();
                }
                continue;
            }
            if (in_array((int) $row->id, $freeIds, true)) {
                $free += $this->messageShare($coverage, $packageIds) * ($row->channel === 'sms' ? 1 : 0);
                continue;
            }
            if ($row->channel === 'sms') {
                $sms += $this->messageShare($coverage, $packageIds);
            }
        }

        $packageCount = $packages->count();
        $smsAmount = round($sms * $this->smsUnit(), 2);
        $total = round($unitShares['amount'] + $smsAmount, 2);

        return [
            'rate' => $rate,
            'packages_this_month' => $packageCount,
            'unit_amount' => $unitShares['amount'],
            'unit_list_amount' => $unitShares['list_amount'],
            'saved_by_rebate' => $unitShares['saved_by_rebate'],
            'saved_by_shipment' => $unitShares['saved_by_shipment'],
            'sms_messages' => round($sms, 2),
            'sms_free_messages' => round($free, 2),
            'sms_amount' => $smsAmount,
            'total' => $total,
            'average_per_package' => $packageCount > 0 ? round($total / $packageCount, 2) : 0.0,
            'unattached_messages' => $unattached,
            'unattached_amount' => round($unattachedAmount, 2),
            'service_messages' => $service,
        ];
    }

    /**
     * The platform's own charge for a set of packages, before any messages:
     * one unit per confirmed consolidation, one per loose package — the same
     * rule the statement meters, so a company passing this on to its importer
     * passes on exactly what it was charged, never more.
     *
     * @param  Collection<int, Package>  $packages
     * @return array{units: float, rate: float, list_rate: float, rebate_percent: int, amount: float, list_amount: float, saved_by_rebate: float, shares: array<int, float>, rate_meta: array}
     */
    public function shipmentUnitsFor(Collection $packages, Company $company, ?CarbonInterface $at = null): array
    {
        $rate = $this->effectiveRate($company, $at);
        $shares = [];
        $groups = [];

        foreach ($packages as $package) {
            $consolidation = $package->consolidation;
            if ($consolidation && $consolidation->status === 'confirmed') {
                $groups[$consolidation->id] ??= max(1, $consolidation->packages()->count());
                $shares[$package->id] = round($rate['rate'] / $groups[$consolidation->id], 4);
            } else {
                $shares[$package->id] = round($rate['rate'], 4);
            }
        }

        return array_merge([
            'rate' => $rate['rate'],
            'list_rate' => $rate['list_rate'],
            'rebate_percent' => $rate['rebate_percent'],
            'amount' => round(array_sum($shares), 2),
            'shares' => $shares,
            'rate_meta' => $rate,
        ], $this->savings(array_sum($shares), $packages->count(), $rate));
    }

    /**
     * The two discounts, kept apart.
     *
     * A company's platform cost has two separate causes of being lower than a
     * naive per-parcel multiplication, and until now they came out of here as
     * one figure called "saved by rebate" — which on 28 September 2026 read
     * "rebate saved GHS 2.00" for a company on the list rate with a 0% rebate,
     * because what it was really showing was the consolidation. Two honest
     * lines instead of one misleading one:
     *
     *   saved_by_rebate    the monthly volume rebate — the same shipment units
     *                      at the list rate minus what they were charged
     *   saved_by_shipment  the consolidation — parcels sharing one shipment
     *                      unit instead of each paying for its own
     */
    private function savings(float $charged, int $parcels, array $rate): array
    {
        $rateNow = (float) ($rate['rate'] ?? 0);
        if ($rateNow <= 0) {
            return ['units' => 0.0, 'list_amount' => 0.0, 'saved_by_rebate' => 0.0, 'saved_by_shipment' => 0.0];
        }

        $units = $charged / $rateNow;

        return [
            'units' => round($units, 3),
            'list_amount' => round($units * (float) $rate['list_rate'], 2),
            'saved_by_rebate' => round(max(0.0, $units * ((float) $rate['list_rate'] - $rateNow)), 2),
            'saved_by_shipment' => round(max(0.0, $parcels * $rateNow - $charged), 2),
        ];
    }

    /**
     * What one package costs the company: its share of the shipment unit plus
     * the messages sent about it.
     *
     * The unit is charged per SHIPMENT, not per parcel: a confirmed
     * consolidation of a hundred packages is one unit however many cartons it
     * holds, so each of its packages carries a hundredth of it. That is the
     * "consolidate and pay for one, not a hundred" discount the owner's policy
     * grants, made visible at package level instead of staying a line on the
     * statement.
     */
    public function packageCost(Package $package, ?CarbonInterface $at = null): array
    {
        $company = $package->company ?: Company::find($package->company_id);
        $rate = $this->effectiveRate($company, $at);

        $package->loadMissing('consolidation:id,status');
        $consolidation = $package->consolidation;
        $sharers = $consolidation && $consolidation->status === 'confirmed'
            ? max(1, $consolidation->packages()->count())
            : 1;
        $unitShare = round($rate['rate'] / $sharers, 4);

        $attributed = $this->attributedMessages(
            $company,
            collect([$package->id]),
            $package->created_at ?: now()->subYear(),
            $at,
        );

        return [
            'package_id' => $package->id,
            'internal_package_id' => $package->internal_package_id,
            'unit_share' => $unitShare,
            'unit_rate' => $rate['rate'],
            'consolidation_packages' => $sharers,
            'sms_messages' => $attributed['sms'],
            'sms_unit' => $this->smsUnit(),
            'sms_amount' => $attributed['sms_amount'],
            'whatsapp_messages' => $attributed['whatsapp'],
            'whatsapp_amount' => $attributed['whatsapp_amount'],
            'free_messages' => $attributed['free_messages'],
            'total' => round($unitShare + $attributed['total'], 2),
            'rate' => $rate,
        ];
    }

    /**
     * What a shipment batch costs, per package and in total, with the rebate
     * stated as its own line so "every package in a batch" is checkable.
     */
    public function batchCost(ShipmentBatch $batch, ?Company $company = null, ?CarbonInterface $at = null): array
    {
        $company = $company ?: $batch->company;
        $packages = $this->batchPackages($company, [$batch->id])->get($batch->id, collect());

        return $this->computeBatch($batch, $packages, $company, $at);
    }

    /**
     * The same figure for a whole page of batches, in one pass over the
     * messages: a list of twenty shipments should not mean twenty sweeps
     * through the message log.
     *
     * @param  Collection<int, ShipmentBatch>  $batches
     * @return array<int, array>
     */
    public function batchCostsBulk(Company $company, Collection $batches, ?CarbonInterface $at = null): array
    {
        if ($batches->isEmpty()) {
            return [];
        }

        $grouped = $this->batchPackages($company, $batches->pluck('id')->all());
        $all = $grouped->flatten(1);
        $since = $all->min('created_at') ?: now()->subYear();
        $rows = $this->candidateMessages($company, $since, $at);
        $maps = $this->coverageMaps($company, $rows);
        $freeIds = $this->freeMessageIds($company, $rows, $since, $at);
        $rate = $this->effectiveRate($company, $at);

        $out = [];
        foreach ($batches as $batch) {
            $packages = $grouped->get($batch->id, collect());
            $out[(int) $batch->id] = $this->computeBatch($batch, $packages, $company, $at, $rate, $rows, $maps, $freeIds);
        }

        return $out;
    }

    /**
     * @param  array<int>  $batchIds
     * @return Collection<int, Collection<int, Package>>
     */
    private function batchPackages(Company $company, array $batchIds): Collection
    {
        return Package::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereIn('shipment_batch_id', $batchIds)
            ->with('consolidation:id,status')
            ->orderBy('internal_package_id')
            ->get([
                'id', 'company_id', 'customer_id', 'consolidation_id', 'shipment_batch_id',
                'internal_package_id', 'courier_tracking_number', 'shipping_mark', 'created_at',
            ])
            ->groupBy('shipment_batch_id');
    }

    /**
     * @param  Collection<int, Package>  $packages
     * @param  array<string, mixed>|null  $rate  Pre-computed rate, when a caller is doing many batches.
     * @param  Collection<int, object>|null  $rows
     * @param  array<string, array>|null  $maps
     * @param  list<int>|null  $freeIds
     */
    private function computeBatch(
        ShipmentBatch $batch,
        Collection $packages,
        Company $company,
        ?CarbonInterface $at = null,
        ?array $rate = null,
        ?Collection $rows = null,
        ?array $maps = null,
        ?array $freeIds = null,
    ): array {
        $rate ??= $this->effectiveRate($company, $at);

        if ($rows === null) {
            $since = $packages->min('created_at') ?: now()->subYear();
            $rows = $this->candidateMessages($company, $since, $at);
            $maps = $this->coverageMaps($company, $rows);
            $freeIds = $this->freeMessageIds($company, $rows, $since, $at);
        }

        // One unit per confirmed consolidation, one per loose package — the same
        // rule the statement meters, so the batch figure and the invoice agree.
        $unitShares = [];
        $consolidationSizes = [];
        foreach ($packages as $package) {
            $consolidation = $package->consolidation;
            if ($consolidation && $consolidation->status === 'confirmed') {
                $consolidationSizes[$consolidation->id] ??= max(1, $consolidation->packages()->count());
                $unitShares[$package->id] = round($rate['rate'] / $consolidationSizes[$consolidation->id], 4);
            } else {
                $unitShares[$package->id] = round($rate['rate'], 4);
            }
        }

        $packageIds = $packages->pluck('id')->map(fn ($id) => (int) $id)->all();
        $buckets = [];
        $sms = 0.0;
        $whatsapp = 0.0;
        $free = 0.0;

        foreach ($rows as $row) {
            $coverage = $this->resolveCoverage($row, $maps ?? []);
            if ($coverage === []) {
                continue;
            }
            $inBatch = array_values(array_intersect($coverage, $packageIds));
            if ($inBatch === []) {
                continue;
            }

            $each = 1 / count($coverage);
            $isFree = in_array((int) $row->id, $freeIds ?? [], true);
            foreach ($inBatch as $packageId) {
                $buckets[$packageId] ??= ['sms' => 0.0, 'whatsapp' => 0.0, 'free' => 0.0];
                if ($isFree) {
                    $buckets[$packageId]['free'] += $each;
                    $free += $each;
                } elseif ($row->channel === 'sms') {
                    $buckets[$packageId]['sms'] += $each;
                    $sms += $each;
                } else {
                    $buckets[$packageId]['whatsapp'] += $each;
                    $whatsapp += $each;
                }
            }
        }

        $lines = [];
        $unitTotal = 0.0;
        $smsTotal = 0.0;
        foreach ($packages as $package) {
            $bucket = $buckets[$package->id] ?? ['sms' => 0.0, 'whatsapp' => 0.0, 'free' => 0.0];
            $unit = $unitShares[$package->id];
            $smsAmount = round($bucket['sms'] * $this->smsUnit(), 2);
            $whatsappAmount = round($bucket['whatsapp'] * $this->whatsappUnit(), 2);
            $unitTotal += $unit;
            $smsTotal += $smsAmount;

            $lines[] = [
                'package_id' => (int) $package->id,
                'internal_package_id' => $package->internal_package_id,
                'tracking_number' => $package->courier_tracking_number,
                'shipping_mark' => $package->shipping_mark,
                'unit_share' => $unit,
                'sms_messages' => round($bucket['sms'], 2),
                'sms_amount' => $smsAmount,
                'whatsapp_amount' => $whatsappAmount,
                'free_messages' => round($bucket['free'], 2),
                'total' => round($unit + $smsAmount + $whatsappAmount, 2),
            ];
        }

        return array_merge([
            'batch_id' => (int) $batch->id,
            'reference' => $batch->reference,
            'packages' => $packages->count(),
            'rate' => $rate,
            'lines' => $lines,
            'unit_amount' => round($unitTotal, 2),
            'sms_messages' => round($sms, 2),
            'sms_amount' => round($smsTotal, 2),
            'whatsapp_amount' => round($whatsapp * $this->whatsappUnit(), 2),
            'free_messages' => round($free, 2),
            'total' => round($unitTotal + $smsTotal + $whatsapp * $this->whatsappUnit(), 2),
            'average_per_package' => $packages->count() > 0
                ? round(($unitTotal + $smsTotal + $whatsapp * $this->whatsappUnit()) / $packages->count(), 2)
                : 0.0,
        ], $this->savings($unitTotal, $packages->count(), $rate));
    }

    /**
     * What one importer's bill carries for messages: whole messages, charged
     * once, on the first bill dated on or after the day each was sent.
     *
     * A message is charged in full or not at all — a customer reading "0.4 of a
     * message" is being handed our bookkeeping. And because each message lands
     * on exactly one bill, the totals across an importer's bills add up to
     * exactly the messages the company paid for, with none counted twice.
     */
    public function importerSmsCharge(Consolidation $bill, ?CarbonInterface $at = null): array
    {
        $company = $bill->company ?: Company::find($bill->company_id);
        $customer = $bill->customer ?: Customer::find($bill->customer_id);
        $at = $at ?: now();
        $unit = $this->smsUnit();

        if (! $company || ! $customer) {
            return ['messages' => 0, 'free_messages' => 0, 'billable' => 0, 'unit' => $unit, 'amount' => 0.0, 'window_start' => null];
        }

        $billDate = $bill->bill_sent_at ?: $bill->created_at;
        $previous = Consolidation::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('customer_id', $customer->id)
            ->where('id', '!=', $bill->id)
            ->get(['id', 'bill_sent_at', 'created_at'])
            ->map(fn (Consolidation $row) => $row->bill_sent_at ?: $row->created_at)
            ->filter(fn ($date) => $date && $date->lessThan($billDate))
            ->max();

        $since = $previous ?: $customer->created_at ?: now()->subYears(5);

        $rows = Notification::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('customer_id', $customer->id)
            ->where('channel', 'sms')
            ->reached()
            ->where('created_at', '>=', $since)
            ->where('created_at', '<=', $billDate)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'event_type', 'created_at']);

        $freeIds = $this->freeMessageIds($company, $rows, $since, $at);
        $freeCount = 0;
        $billable = 0;
        foreach ($rows as $row) {
            in_array((int) $row->id, $freeIds, true) ? $freeCount++ : $billable++;
        }

        return [
            'messages' => $rows->count(),
            'free_messages' => $freeCount,
            'billable' => $billable,
            'unit' => $unit,
            'amount' => round($billable * $unit, 2),
            'window_start' => $since->toDateString(),
            'previous_bill' => $previous?->toDateString(),
        ];
    }

    /**
     * Fix the pass-through figures on a bill at the moment it is issued.
     *
     * Called when a bill is sent, once. Re-sending a reminder does not move the
     * figures, a message sent next week does not join an old bill, and turning
     * the switch on later does not retro-charge a customer who has already seen
     * their bill.
     */
    public function snapshotForBill(Consolidation $bill): Consolidation
    {
        $company = $bill->company ?: Company::find($bill->company_id);

        $sms = ['amount' => 0.0, 'billable' => 0];
        if ($company?->importer_bill_show_sms) {
            $sms = $this->importerSmsCharge($bill);
        }

        $platform = ['amount' => 0.0, 'units' => 0.0];
        if ($company?->importer_bill_show_platform_fee) {
            $bill->loadMissing('packages.consolidation:id,status');
            $units = $this->shipmentUnitsFor($bill->packages, $company);
            $platform = ['amount' => $units['amount'], 'units' => $units['units']];
        }

        $bill->forceFill([
            'passthrough_sms_amount' => $sms['amount'],
            'passthrough_sms_messages' => $sms['billable'],
            'passthrough_platform_amount' => $platform['amount'],
            'passthrough_platform_units' => $platform['units'],
        ])->save();

        return $bill->refresh();
    }

    /**
     * Which messages fall inside the free pilot allowance.
     *
     * The allowance is the company's, spent in the order the messages went out,
     * and it covers business updates only — a login code is never "free chat",
     * it is a service the importer asked for. Once a company is on a paid plan
     * there is no allowance at all. This is the same arithmetic the statement
     * uses, so a message shown as free on a bill is never charged on a
     * statement, and the other way round.
     *
     * @param  Collection<int, Notification|object>  $rows
     * @return list<int>
     */
    public function freeMessageIds(Company $company, Collection $rows, CarbonInterface $since, ?CarbonInterface $at = null): array
    {
        $allowance = $this->usage->pilotFreeAllowance($company);
        if ($allowance <= 0 || $rows->isEmpty()) {
            return [];
        }

        $business = $rows
            ->filter(fn ($row) => $row->channel === 'sms' && ! $this->isServiceMessage($row))
            ->sortBy([['created_at', 'asc'], ['id', 'asc']])
            ->values();

        $spentBefore = $this->usage->businessSmsBefore($company, $since);
        $remaining = max(0, $allowance - $spentBefore);

        return $business->take($remaining)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * A message the importer asked for, not a business update: free in its own
     * right, and never the thing that spends the free hundred. The list lives
     * in UsageBillingService so the statement, the per-package cost and the
     * importer's bill cannot answer this question differently.
     */
    private function isServiceMessage(object $row): bool
    {
        return UsageBillingService::isServiceEvent((string) $row->event_type);
    }

    /**
     * Candidate messages for a window: the platform's outbound SMS/WhatsApp
     * that actually went out. Queued, failed and previewed rows are not counted
     * anywhere — see Notification::scopeReached() for why the test is "the
     * gateway took it" and not a list of delivery states.
     */
    public function candidateMessages(Company $company, CarbonInterface $since, ?CarbonInterface $until = null): Collection
    {
        return Notification::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereIn('channel', ['sms', 'whatsapp'])
            ->reached()
            ->where('created_at', '>=', $since)
            ->when($until, fn ($query) => $query->where('created_at', '<=', $until))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get([
                'id', 'channel', 'event_type', 'customer_id', 'package_id',
                'covered_package_ids', 'consolidation_id', 'shipment_batch_id', 'created_at',
            ]);
    }

    /**
     * Which packages a message covered, resolved from the strongest signal the
     * sender recorded: the one package it named, the packages it listed, the
     * consolidation it belonged to, or the batch it moved with.
     *
     * @param  Collection<int, object>  $rows
     * @return array{consolidations: array<int, list<int>>, batches: array<string, list<int>>}
     */
    private function coverageMaps(Company $company, Collection $rows): array
    {
        $consolidationIds = $rows->pluck('consolidation_id')->filter()->unique()->values();
        $batchIds = $rows->pluck('shipment_batch_id')->filter()->unique()->values();

        $consolidations = [];
        if ($consolidationIds->isNotEmpty()) {
            Package::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->whereIn('consolidation_id', $consolidationIds)
                ->get(['id', 'consolidation_id'])
                ->each(function (Package $package) use (&$consolidations): void {
                    $consolidations[$package->consolidation_id][] = (int) $package->id;
                });
        }

        // Keyed by batch AND customer: a batch carries several importers'
        // cargo, and a batch-status message to one importer covered that
        // importer's cartons in it, not their neighbour's.
        $batches = [];
        if ($batchIds->isNotEmpty()) {
            Package::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->whereIn('shipment_batch_id', $batchIds)
                ->get(['id', 'shipment_batch_id', 'customer_id'])
                ->each(function (Package $package) use (&$batches): void {
                    $batches[$package->shipment_batch_id.'|'.$package->customer_id][] = (int) $package->id;
                });
        }

        return ['consolidations' => $consolidations, 'batches' => $batches];
    }

    /**
     * @param  array{consolidations: array<int, list<int>>, batches: array<string, list<int>>}  $maps
     * @return list<int>
     */
    private function resolveCoverage(object $row, array $maps): array
    {
        if ($row->package_id) {
            return [(int) $row->package_id];
        }

        $covered = $row->covered_package_ids;
        if (is_array($covered) && $covered !== []) {
            return array_values(array_map('intval', $covered));
        }

        if ($row->consolidation_id && isset($maps['consolidations'][$row->consolidation_id])) {
            return $maps['consolidations'][$row->consolidation_id];
        }

        if ($row->shipment_batch_id) {
            $key = $row->shipment_batch_id.'|'.$row->customer_id;
            if (isset($maps['batches'][$key])) {
                return $maps['batches'][$key];
            }
        }

        // A login code, a company-wide announcement, a reply about no cargo in
        // particular: not attributable to a parcel, and not dressed up as if it
        // were.
        return [];
    }
}
