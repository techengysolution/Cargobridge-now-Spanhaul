<?php

namespace App\Services;

use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\ImporterPayment;
use Illuminate\Support\Carbon;

/**
 * One importer's running account with one shipping company.
 *
 * The ledger is assembled from the two places money actually lives in this
 * system, which are deliberately different things:
 *
 *   • a **bill** is a confirmed consolidation, and it is the charge;
 *   • **payments** taken online exist as `importer_payments` rows, each with a
 *     date, a gateway reference and a receipt;
 *   • **payments taken by hand** at the counter are recorded as a new
 *     `amount_paid` on the bill, with the office's note. There is no per-payment
 *     row for them, by design — the bill is the record.
 *
 * So the ledger shows a row per bill, a row per online payment, a row per
 * refund, and — where the office has recorded money that no online payment
 * accounts for — one row for that, dated when the bill's balance last changed.
 * The arithmetic closes: billed, less money in, plus refunds, equals the
 * outstanding figure the rest of the system reports. A test asserts exactly
 * that, including part payments made by hand and online refunds.
 *
 * This is a statement, not a payment processor: nothing here writes money.
 */
class ImporterLedgerService
{
    /** Online payment states that represent money that moved. */
    private const SETTLED = ['success', 'part_refunded', 'refunded'];

    /**
     * Build the statement for one importer with one company.
     *
     * `$from`/`$to` are the importer's own date range (owner's item D, 26
     * September 2026: *"Statement and receipts as downloads, with a date range,
     * so an importer can keep their own records without asking your office"*).
     * A ranged statement is a real statement, not a filtered list: it carries an
     * **opening balance** — the account as it stood the moment before the range
     * starts, computed from every earlier row — so the arithmetic still closes
     * (opening + billed − paid + refunded = closing) and a bank can follow it.
     * Each row's running `balance` stays the true account balance for the same
     * reason.
     *
     * @return array<string, mixed>
     */
    public function forCustomer(Customer $customer, int $recentLimit = 200, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $bills = Consolidation::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('status', 'confirmed')
            ->orderBy('confirmed_at')
            ->orderBy('id')
            ->get();

        $payments = ImporterPayment::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->whereIn('status', self::SETTLED)
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get()
            ->groupBy('consolidation_id');

        $rows = [];

        foreach ($bills as $bill) {
            $charge = $bill->finalCharge();
            $currency = strtoupper((string) ($bill->currency ?: 'GHS'));

            if ($charge !== null) {
                $rows[] = [
                    'at' => $bill->confirmed_at ?? $bill->created_at,
                    'kind' => 'bill',
                    'reference' => (string) $bill->reference,
                    'description' => 'Shipping bill '.$bill->reference,
                    // A bill quoted in dollars carries its arithmetic with it,
                    // exactly as the bill itself does.
                    'note' => $bill->quotedInDollars() && ($breakdown = $bill->chargeBreakdown())
                        ? sprintf(
                            '%s CBM × USD %s = USD %s, at %s per USD 1.00',
                            $breakdown['cbm'] ?? '—',
                            $breakdown['rate'] ?? '—',
                            $breakdown['quoted_total'] ?? '—',
                            $breakdown['fx_rate'] ?? '—',
                        )
                        : null,
                    'debit' => round((float) $charge, 2),
                    'credit' => null,
                    'currency' => $currency,
                    'link' => null,
                ];
            }

            $online = 0.0;
            $refunded = 0.0;

            foreach ($payments->get($bill->id, collect()) as $payment) {
                $paidAt = $payment->paid_at ?? $payment->created_at;

                $rows[] = [
                    'at' => $paidAt,
                    'kind' => 'payment',
                    'reference' => (string) $payment->reference,
                    'description' => 'Payment received — '.$this->channelLabel($payment),
                    'note' => $payment->provider_reference ? 'Gateway reference '.$payment->provider_reference : null,
                    'debit' => null,
                    'credit' => round((float) $payment->amount, 2),
                    'currency' => strtoupper((string) ($payment->currency ?: $currency)),
                    'link' => route('customer.documents.receipt', $payment->id, false),
                ];
                $online += (float) $payment->amount;

                if ((float) $payment->refunded_amount > 0) {
                    $rows[] = [
                        'at' => $payment->refunded_at ?? $paidAt,
                        'kind' => 'refund',
                        'reference' => (string) ($payment->refund_reference ?: $payment->reference),
                        'description' => 'Refund of payment '.$payment->reference,
                        'note' => null,
                        'debit' => round((float) $payment->refunded_amount, 2),
                        'credit' => null,
                        'currency' => strtoupper((string) ($payment->currency ?: $currency)),
                        'link' => null,
                    ];
                    $refunded += (float) $payment->refunded_amount;
                }
            }

            // Money the office recorded by hand: whatever the bill shows as paid
            // that no online payment (or refund) accounts for. One row, dated
            // when the balance last moved, because that is the truth the data
            // can support — inventing a row per counter visit would be fiction.
            $byHand = round((float) $bill->amount_paid - ($online - $refunded), 2);

            if ($byHand > 0.009) {
                $rows[] = [
                    'at' => $bill->last_payment_at ?? $bill->updated_at ?? $bill->confirmed_at,
                    'kind' => 'counter_payment',
                    'reference' => (string) $bill->reference,
                    'description' => 'Payment recorded by the office'.($this->officeNote($bill) ? ' — '.$this->officeNote($bill) : ''),
                    'note' => 'Received at the office and entered on bill '.$bill->reference.'.',
                    'debit' => null,
                    'credit' => $byHand,
                    'currency' => $currency,
                    'link' => null,
                ];
            }
        }

        // Oldest first, and on the same day a bill comes before the money paid
        // against it — the order the story happened in.
        usort($rows, function (array $a, array $b): int {
            $order = ['bill' => 0, 'payment' => 1, 'counter_payment' => 1, 'refund' => 2];

            $at = $a['at'] instanceof Carbon ? $a['at']->getTimestamp() : strtotime((string) $a['at']);
            $bt = $b['at'] instanceof Carbon ? $b['at']->getTimestamp() : strtotime((string) $b['at']);

            return [$at, $order[$a['kind']] ?? 9, $a['reference']] <=> [$bt, $order[$b['kind']] ?? 9, $b['reference']];
        });

        // A running balance per currency: a company that bills in cedis and
        // quotes in dollars must never see the two added together.
        $balances = [];
        $totals = [];
        foreach ($rows as $index => $row) {
            $currency = $row['currency'];
            $totals[$currency] ??= ['billed' => 0.0, 'paid' => 0.0, 'refunded' => 0.0, 'outstanding' => 0.0];
            $balances[$currency] ??= 0.0;

            $balances[$currency] = round($balances[$currency] + (float) ($row['debit'] ?? 0) - (float) ($row['credit'] ?? 0), 2);
            $rows[$index]['balance'] = $balances[$currency];

            if ($row['kind'] === 'bill') {
                $totals[$currency]['billed'] = round($totals[$currency]['billed'] + (float) $row['debit'], 2);
            } elseif ($row['kind'] === 'refund') {
                $totals[$currency]['refunded'] = round($totals[$currency]['refunded'] + (float) $row['debit'], 2);
            } else {
                $totals[$currency]['paid'] = round($totals[$currency]['paid'] + (float) $row['credit'], 2);
            }
        }

        // The period the importer asked for, before the totals are read back:
        // rows outside the range are removed from the visible list, the money
        // that moved before it becomes the opening balance, and the totals
        // become the period's own. With no range this block does nothing at all,
        // so every existing caller behaves exactly as before.
        $opening = [];
        $period = null;

        if ($from !== null || $to !== null) {
            $startsAt = $from?->copy()->startOfDay();
            $endsAt = $to?->copy()->endOfDay();

            $inPeriod = [];
            foreach ($rows as $row) {
                $at = $row['at'] instanceof Carbon ? $row['at'] : Carbon::parse((string) $row['at']);
                $before = $startsAt !== null && $at->lt($startsAt);
                $after = $endsAt !== null && $at->gt($endsAt);

                if ($before) {
                    $opening[$row['currency']] = round(($opening[$row['currency']] ?? 0) + (float) ($row['debit'] ?? 0) - (float) ($row['credit'] ?? 0), 2);
                } elseif (! $after) {
                    $inPeriod[] = $row;
                }
            }

            $rows = $inPeriod;
            $totals = [];
            foreach ($rows as $row) {
                $currency = $row['currency'];
                $totals[$currency] ??= ['billed' => 0.0, 'paid' => 0.0, 'refunded' => 0.0, 'outstanding' => 0.0];
                if ($row['kind'] === 'bill') {
                    $totals[$currency]['billed'] = round($totals[$currency]['billed'] + (float) $row['debit'], 2);
                } elseif ($row['kind'] === 'refund') {
                    $totals[$currency]['refunded'] = round($totals[$currency]['refunded'] + (float) $row['debit'], 2);
                } else {
                    $totals[$currency]['paid'] = round($totals[$currency]['paid'] + (float) $row['credit'], 2);
                }
            }

            foreach ($totals as $currency => $figures) {
                $totals[$currency]['outstanding'] = round($figures['billed'] - $figures['paid'] + $figures['refunded'], 2);
            }

            foreach ($opening as $currency => $amount) {
                // A currency with an opening balance but no movement inside the
                // range still has to appear, or the closing balance would lose it.
                $totals[$currency] ??= ['billed' => 0.0, 'paid' => 0.0, 'refunded' => 0.0, 'outstanding' => 0.0];
            }

            $period = [
                'from' => $startsAt,
                'to' => $endsAt,
                'opening' => $opening,
            ];
        }

        foreach ($totals as $currency => $figures) {
            // Outstanding is what the last line of the statement says: what was
            // billed, less what came in, plus what was handed back. A refund
            // increases what is owed — it is money leaving the account again —
            // so subtracting it here would understate the balance by exactly
            // the refunded amount. (Found by the reconciliation test.)
            $totals[$currency]['outstanding'] = round($figures['billed'] - $figures['paid'] + $figures['refunded'], 2);

            if ($period !== null) {
                $totals[$currency]['opening'] = round((float) ($period['opening'][$currency] ?? 0), 2);
                $totals[$currency]['closing'] = round($totals[$currency]['opening'] + $totals[$currency]['outstanding'], 2);
            }
        }

        $currencies = array_keys($totals);
        sort($currencies);

        return [
            'company' => [
                'id' => $customer->company_id,
                'name' => $customer->company?->name,
                'support_phone' => $customer->company?->support_phone,
                'support_email' => $customer->company?->support_email,
                'brand_color' => $customer->company?->brand_color ?: '#16324F',
                'logo_data' => $customer->company?->logo_data,
            ],
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'customer_code' => $customer->customer_code,
                'phone' => $customer->phone,
            ],
            'currency' => count($currencies) === 1 ? $currencies[0] : null,
            'currencies' => $currencies,
            'rows' => $recentLimit > 0 ? array_slice($rows, -$recentLimit) : [],
            'row_count' => count($rows),
            'totals' => $totals,
            'period' => $period,
            'generated_at' => now(),
        ];
    }

    /**
     * The short version for the importer's own screen: the last few movements
     * and the figures, without asking them to open the statement to see whether
     * anything is owed.
     *
     * @return array<string, mixed>
     */
    public function summary(Customer $customer, int $limit = 6): array
    {
        $statement = $this->forCustomer($customer, $limit);
        $statement['rows'] = array_reverse($statement['rows']);

        return $statement;
    }

    /** How the money arrived, in words an importer recognises. */
    private function channelLabel(ImporterPayment $payment): string
    {
        $channel = strtolower((string) ($payment->channel ?: $payment->gateway ?: 'online'));

        return match (true) {
            str_contains($channel, 'card') => 'card',
            str_contains($channel, 'momo') || str_contains($channel, 'mobile') => 'mobile money',
            str_contains($channel, 'bank') => 'bank transfer',
            str_contains($channel, 'paystack') => 'Paystack',
            default => str_replace('_', ' ', $channel),
        };
    }

    /**
     * The office's own words from the bill's payment note, with the lines the
     * gateway wrote itself filtered out. Returns null when the note holds
     * nothing a person typed.
     */
    private function officeNote(Consolidation $bill): ?string
    {
        $lines = preg_split('/\R/', (string) $bill->payment_note) ?: [];
        $human = collect($lines)
            ->map(fn ($line) => trim((string) $line))
            ->reject(fn (string $line) => $line === '' || str_starts_with($line, 'Paystack '))
            ->values();

        return $human->isEmpty() ? null : $human->take(2)->implode(' · ');
    }

    /**
     * The statement rows as CSV. Written by hand rather than through a package:
     * the shape is fixed, and a document a bank might read should not depend on
     * a spreadsheet library being installed.
     *
     * The call below passes the separator and the escape explicitly. PHP 8.4
     * deprecates leaving the escape out (its default is changing), and an empty
     * escape is also the right choice for a file other systems read: fields are
     * quoted and doubled, never backslash-escaped.
     */
    public function csv(array $statement): string
    {
        $out = fopen('php://temp', 'r+');
        $csv = fn (array $fields) => fputcsv($out, $fields, ',', '"', '');

        $csv(['Statement', $statement['company']['name'] ?? '', $statement['customer']['name'] ?? '']);
        $csv(['Importer code', $statement['customer']['customer_code'] ?? '', 'Generated', $statement['generated_at']->toDateTimeString()]);

        $period = $statement['period'] ?? null;
        if ($period !== null) {
            $csv(['Period', $period['from']?->format('Y-m-d') ?? 'the beginning', 'to', $period['to']?->format('Y-m-d') ?? 'today']);
        }

        $csv([]);
        $csv(['Date', 'Reference', 'Description', 'Charged', 'Paid', 'Balance', 'Currency']);

        // Money that moved before the range, when the importer asked for one:
        // without it the closing balance would not add up from the rows below.
        foreach (($period['opening'] ?? []) as $currency => $amount) {
            $csv(['', '', 'Balance brought forward', '', '', number_format((float) $amount, 2, '.', ''), $currency]);
        }

        foreach ($statement['rows'] as $row) {
            $csv([
                $row['at'] instanceof Carbon ? $row['at']->format('Y-m-d H:i') : (string) $row['at'],
                $row['reference'],
                $row['description'],
                $row['debit'] !== null ? number_format((float) $row['debit'], 2, '.', '') : '',
                $row['credit'] !== null ? number_format((float) $row['credit'], 2, '.', '') : '',
                number_format((float) $row['balance'], 2, '.', ''),
                $row['currency'],
            ]);
        }

        $csv([]);
        foreach ($statement['totals'] as $currency => $figures) {
            $csv(['Total billed', $currency, number_format((float) $figures['billed'], 2, '.', '')]);
            $csv(['Total paid', $currency, number_format((float) $figures['paid'], 2, '.', '')]);
            if (($figures['refunded'] ?? 0) > 0) {
                $csv(['Total refunded', $currency, number_format((float) $figures['refunded'], 2, '.', '')]);
            }
            $csv(['Outstanding', $currency, number_format((float) $figures['outstanding'], 2, '.', '')]);
            if (isset($figures['closing'])) {
                $csv(['Closing balance', $currency, number_format((float) $figures['closing'], 2, '.', '')]);
            }
        }

        rewind($out);
        $csvText = (string) stream_get_contents($out);
        fclose($out);

        return $csvText;
    }
}
