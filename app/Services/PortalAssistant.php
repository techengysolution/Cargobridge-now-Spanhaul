<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use Illuminate\Support\Carbon;

/**
 * Answers the importer's questions from their own records.
 *
 * Why this exists: the portal's chat answered real questions only when an
 * external model was switched on (AI_ENABLED + an API key). With the model off —
 * which is how the product ships — every question fell through to keyword
 * matching, so "131147069470 have you received this item" was answered with the
 * same greeting as "hello". The owner's words: "the ai is not able to answer
 * real question only pre generated questions."
 *
 * So the questions that have a *fact* behind them are answered here, from the
 * database, whether or not a model is available:
 *
 *   · "have you received <number>"  → the receipt date and status of that carton
 *   · "where is my package"         → every package with its live status
 *   · "when will it arrive"         → the batch ETA when the office has set one
 *   · "how much do I owe"           → the outstanding figure from the ledger
 *   · "how do I collect"            → the collection facts for their cargo
 *
 * It returns null when the question is advice rather than data (how to register,
 * how to fix a typo, how SMS works) — the portal answers those from its own
 * guidance text, which is translated on the client. Nothing here calls an
 * external service, and nothing here invents a fact: every sentence is assembled
 * from rows.
 *
 * Sentences go through __() so a Chinese reader gets Chinese (lang/zh.json).
 */
class PortalAssistant
{
    /** Words that mean "the carton is at the warehouse, is it there yet?". */
    private const RECEIVED_WORDS = ['received', 'arrived at', 'got my', 'have you got', 'did you get', 'receive', '收到', '到了'];

    private const WHEN_WORDS = ['when', 'eta', 'arrive', 'arrival', '多久', '什么时候', '几时'];

    private const WHERE_WORDS = ['where', 'status', 'track', 'tracking', '在哪', '状态', '查'];

    private const COLLECT_WORDS = ['collect', 'pickup', 'pick up', 'collection', '提货', '取货'];

    private const MONEY_WORDS = ['pay', 'bill', 'owe', 'cost', 'charge', 'amount', 'balance', 'outstanding', '多少钱', '费用', '账单', '欠'];

    private const LIMIT = 4;

    /**
     * @param  array<int, int>  $customerIds  every customer record this phone owns
     *                                        (one person can hold several over time)
     * @param  Customer  $customer  the record whose mark and identity are used
     */
    public function answer(array $customerIds, Customer $customer, Company $company, string $question): ?string
    {
        $q = mb_strtolower(trim($question));
        if ($q === '' || $customerIds === []) {
            return null;
        }

        $packages = Package::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereIn('customer_id', $customerIds)
            ->with('batch:id,reference,estimated_arrival_at,status')
            ->latest('id')
            ->get();

        /* A number in the question is the strongest signal there is: the reader
           is asking about one carton and expects an answer about that carton. */
        $reference = $this->reference($question);
        if ($reference !== null) {
            return $this->answerAboutOne($customer, $company, $q, $reference, $packages);
        }

        if ($this->has($q, self::MONEY_WORDS)) {
            return $this->answerMoney($customer, $company);
        }

        if ($this->has($q, self::WHEN_WORDS)) {
            return $this->answerWhen($packages, $customer, $company);
        }

        if ($this->has($q, self::COLLECT_WORDS)) {
            return $this->answerCollect($packages, $customer, $company);
        }

        if ($this->has($q, self::RECEIVED_WORDS)) {
            return $this->answerSummary($packages, $customer, $company);
        }

        if ($this->has($q, self::WHERE_WORDS) || str_contains($q, 'package') || str_contains($q, 'cargo') || str_contains($q, '包裹')) {
            return $this->answerSummary($packages, $customer, $company);
        }

        // Guidance, not data: the portal's own text answers this, translated.
        return null;
    }

    /**
     * The longest run of digits or the longest registry-looking token. A bare
     * number such as 131147069470 or YT893472501CN is what a supplier prints, so
     * it is what a reader pastes into the chat.
     */
    private function reference(string $question): ?string
    {
        if (preg_match_all('/[A-Za-z]{0,4}\d[\dA-Za-z\-]{5,}/u', $question, $m)) {
            $candidates = array_map(static fn ($v) => trim($v, "-—.,;:"), $m[0]);
            $candidates = array_filter($candidates, static fn ($v) => preg_match('/\d{6,}|\d{3,}[-A-Za-z]/', $v));
            if ($candidates !== []) {
                usort($candidates, static fn ($a, $b) => strlen($b) <=> strlen($a));

                return $candidates[0];
            }
        }

        return null;
    }

    private function answerAboutOne(Customer $customer, Company $company, string $q, string $reference, $packages): ?string
    {
        $needle = mb_strtolower($reference);

        $match = $packages->first(function (Package $p) use ($needle) {
            foreach ([$p->courier_tracking_number, $p->internal_package_id, $p->shipping_mark] as $field) {
                $value = mb_strtolower((string) $field);
                if ($value !== '' && (str_contains($value, $needle) || str_contains($needle, $value))) {
                    return true;
                }
            }

            return false;
        });

        if (! $match) {
            /* Two honest possibilities, both actionable. A carton that is at the
               warehouse but belongs to nobody cannot appear here — that is the
               exceptions queue, and staff match it. Saying so is far more useful
               than "I can help with:". */
            return __(
                'I cannot find :reference in your packages. Register this number in your account: if the warehouse has already scanned the carton, it is linked to you straight away; if not, it tells them to expect it under your mark (:mark). If you believe the carton has already arrived, contact your shipping company with this number.',
                ['reference' => $reference, 'mark' => $customer->currentShippingMark($company) ?: __('your shipping mark')]
            );
        }

        $label = $match->internal_package_id ?: $match->courier_tracking_number;
        $status = $this->statusLabel($match->current_status);

        if ($this->has($q, self::RECEIVED_WORDS)) {
            if ($match->received_at) {
                return __(
                    'Yes. :package (:tracking) was received and verified at the China warehouse on :date. Current status: :status.',
                    [
                        'package' => $label,
                        'tracking' => $match->courier_tracking_number ?: $reference,
                        'date' => $this->date($match->received_at),
                        'status' => $status,
                    ]
                );
            }

            return __(
                ':package (:tracking) is registered but has not been received at the China warehouse yet. Current status: :status. You will get an update the moment the warehouse verifies it.',
                [
                    'package' => $label,
                    'tracking' => $match->courier_tracking_number ?: $reference,
                    'status' => $status,
                ]
            );
        }

        if ($this->has($q, self::WHEN_WORDS)) {
            $eta = $match->batch?->estimated_arrival_at;
            if ($eta) {
                return __(
                    ':package is on shipment :batch, estimated to arrive :eta. Current status: :status.',
                    ['package' => $label, 'batch' => $match->batch->reference, 'eta' => $this->date($eta), 'status' => $status]
                );
            }

            return __(
                ':package is currently :status. An arrival date appears here once your shipping company confirms the shipment it travels on.',
                ['package' => $label, 'status' => $status]
            );
        }

        if ($this->has($q, self::COLLECT_WORDS)) {
            if ($match->current_status === 'ready_for_collection') {
                return __(
                    ':package is ready for collection. Bring the tracking number (:tracking) and the shipping mark :mark. The collection point and hours are on your dashboard.',
                    ['package' => $label, 'tracking' => $match->courier_tracking_number ?: $reference, 'mark' => $match->shipping_mark ?: $customer->currentShippingMark($company)]
                );
            }

            return __(
                ':package is not ready for collection yet — it is :status. You will be told by text message and here as soon as it is.',
                ['package' => $label, 'status' => $status]
            );
        }

        return __(
            ':package (:tracking) is :status. Received: :received. Where it goes next, and every stage recorded so far, are on the package page in your portal.',
            [
                'package' => $label,
                'tracking' => $match->courier_tracking_number ?: $reference,
                'status' => $status,
                'received' => $match->received_at ? $this->date($match->received_at) : __('not yet'),
            ]
        );
    }

    private function answerSummary($packages, Customer $customer, Company $company): ?string
    {
        if ($packages->isEmpty()) {
            return __(
                'You have no packages yet. Register an expected package with the courier tracking number from your shipping company and the warehouse can match your carton the moment it arrives.'
            );
        }

        $count = $packages->count();
        $lines = $packages->take(self::LIMIT)->map(function (Package $p) {
            $label = $p->internal_package_id ?: $p->courier_tracking_number;

            return $label.' — '.$this->statusLabel($p->current_status);
        })->implode('; ');

        $ready = $packages->where('current_status', 'ready_for_collection')->count();
        $expected = $packages->where('current_status', 'package_expected')->count();

        $head = $count === 1
            ? __('You have 1 package: :list.', ['list' => $lines])
            : __('You have :count packages: :list.', ['count' => $count, 'list' => $lines]);

        $tail = $count > self::LIMIT ? ' '.__('The rest are on your dashboard.') : '';

        if ($ready > 0) {
            return $head.$tail.' '.__(' :count ready for collection.', ['count' => $ready]);
        }

        if ($expected > 0) {
            return $head.$tail.' '.__(' :count still expected in China.', ['count' => $expected]);
        }

        return $head.$tail;
    }

    private function answerWhen($packages, Customer $customer, Company $company): string
    {
        $withEta = $packages->filter(fn (Package $p) => $p->batch?->estimated_arrival_at);

        if ($withEta->isNotEmpty()) {
            $first = $withEta->first();

            return __(
                ':package is on shipment :batch with an estimated arrival of :eta. :count of your packages have a confirmed date; the rest appear as soon as your shipping company confirms their shipment.',
                [
                    'package' => $first->internal_package_id ?: $first->courier_tracking_number,
                    'batch' => $first->batch->reference,
                    'eta' => $this->date($first->batch->estimated_arrival_at),
                    'count' => $withEta->count(),
                ]
            );
        }

        if ($packages->where('current_status', 'received_verified_china')->isNotEmpty()) {
            return __('An arrival date appears once your shipping company loads your cartons and confirms the shipment. They are verified at the China warehouse now; air takes about 7–12 days after departure and sea about 35–45 days, and you will be told by text message at every stage.');
        }

        if ($packages->where('current_status', 'package_expected')->isNotEmpty()) {
            return __('Nothing has arrived at the China warehouse yet for your registered packages. Once it does, the estimated arrival appears here once your shipping company confirms the shipment.');
        }

        return __('There is nothing in transit for you at the moment, so there is no arrival date to give yet.');
    }

    private function answerCollect($packages, Customer $customer, Company $company): string
    {
        $ready = $packages->where('current_status', 'ready_for_collection');

        if ($ready->isEmpty()) {
            return __('Nothing is waiting for collection. When a package is ready you are told by text message, and the collection point, hours, what to bring and your collection code appear at the top of your dashboard.');
        }

        $mark = $customer->currentShippingMark($company);

        return __(
            ':count of your packages are ready for collection — :list. Bring the tracking number and your shipping mark (:mark); the collection point, opening hours and your collection code are at the top of your dashboard.',
            [
                'count' => $ready->count(),
                'list' => $ready->take(self::LIMIT)->map(fn (Package $p) => $p->internal_package_id ?: $p->courier_tracking_number)->implode(', '),
                'mark' => $mark ?: __('your shipping mark'),
            ]
        );
    }

    private function answerMoney(Customer $customer, Company $company): string
    {
        $ledger = app(ImporterLedgerService::class)->forCustomer($customer, 0);
        $totals = $ledger['totals'] ?? [];

        if ($totals === []) {
            return __('You have no confirmed bills yet, so there is nothing to pay. Bills appear in Bills & payments once your shipping company confirms the charges for your cargo.');
        }

        $parts = [];
        foreach ($totals as $currency => $figures) {
            $parts[] = __(
                ':currency :outstanding outstanding (billed :billed, paid :paid)',
                [
                    'currency' => $currency,
                    'outstanding' => number_format((float) $figures['outstanding'], 2),
                    'billed' => number_format((float) $figures['billed'], 2),
                    'paid' => number_format((float) $figures['paid'], 2),
                ]
            );
        }

        return __('Your account: :figures. Each bill, payment and receipt is listed in Bills & payments, where you can also download a statement.', ['figures' => implode('; ', $parts)]);
    }

    /** @param  array<int, string>  $words */
    private function has(string $question, array $words): bool
    {
        foreach ($words as $word) {
            if (str_contains($question, $word)) {
                return true;
            }
        }

        return false;
    }

    /** Importer-facing wording for a status, not the database value. */
    private function statusLabel(?string $status): string
    {
        return match ($status) {
            'package_expected' => __('registered, not yet received in China'),
            'received_verified_china' => __('received and verified at the China warehouse'),
            'unidentified_package' => __('at the China warehouse, waiting to be matched to an importer'),
            'ready_to_ship' => __('packed and waiting to be loaded'),
            'in_transit' => __('in transit to Ghana'),
            'arrived_ghana' => __('arrived in Ghana'),
            'ready_for_collection' => __('ready for collection'),
            'delivered' => __('collected'),
            'collected' => __('collected'),
            'cancelled' => __('cancelled'),
            'discrepancy_reported' => __('held — the warehouse recorded a discrepancy'),
            'damaged_package' => __('held — the warehouse recorded damage'),
            default => str_replace('_', ' ', (string) $status),
        };
    }

    private function date($value): string
    {
        return Carbon::parse($value)->translatedFormat('j M Y');
    }
}
