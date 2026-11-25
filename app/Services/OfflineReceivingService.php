<?php

namespace App\Services;

use App\Models\OfflineReceive;
use App\Models\Package;
use App\Models\User;
use App\Support\CartonPrice;
use App\Support\PackageLabelPhoto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The offline receiving queue, server side.
 *
 * A warehouse phone with no signal keeps capturing cartons; each capture waits
 * on the phone under an identifier it made up itself, and the queue posts them
 * when the signal returns. This service applies them with the same rules as the
 * online desk — the same validation, the same workflow, the same customer
 * updates — and obeys the owner's rule from 29 September: nothing is merged
 * silently. A carton a colleague has already verified comes back as a conflict
 * with the facts on file, and the clerk chooses which record stands.
 */
class OfflineReceivingService
{
    public function __construct(private PackageWorkflowService $workflow)
    {
    }

    /**
     * Apply a whole batch. One bad capture never costs the others: each is
     * validated, applied and answered on its own.
     *
     * @param  array<int, array<string, mixed>>  $captures
     * @return array<int, array<string, mixed>>
     */
    public function apply(User $user, array $captures): array
    {
        $results = [];

        foreach ($captures as $capture) {
            $results[] = $this->applyOne($user, (array) $capture);
        }

        return $results;
    }

    private function applyOne(User $user, array $capture): array
    {
        $clientId = trim((string) ($capture['client_id'] ?? ''));
        $kind = (string) ($capture['kind'] ?? '');
        $override = filter_var($capture['override'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $payload = is_array($capture['payload'] ?? null) ? $capture['payload'] : [];
        $capturedAt = isset($capture['captured_at']) ? (string) $capture['captured_at'] : null;
        $packageId = isset($capture['package_id']) && $capture['package_id'] !== '' ? (int) $capture['package_id'] : null;

        if ($clientId === '' || ! in_array($kind, ['receive', 'unidentified'], true)) {
            return [
                'client_id' => $clientId,
                'result' => 'invalid',
                'reason' => 'The capture is missing its identifier or its type.',
            ];
        }

        // An identifier that has already been decided is never applied twice,
        // so a batch re-sent after a dropped connection cannot receive a carton
        // twice or send the importer two messages.
        $seen = OfflineReceive::where('company_id', $user->company_id)->where('client_id', $clientId)->first();
        if ($seen) {
            return $this->answerFrom($seen);
        }

        try {
            $result = $kind === 'receive'
                ? $this->applyReceive($user, $packageId, $payload, $override, $capturedAt)
                : $this->applyUnidentified($user, $payload, $override, $capturedAt);
        } catch (\Throwable $e) {
            report($e);

            return [
                'client_id' => $clientId,
                'result' => 'invalid',
                'reason' => 'The server could not read this capture. Write the carton in by hand, or fix it and send it again.',
            ];
        }

        // Only outcomes that changed the books or that need the clerk's decision
        // are remembered. A capture we refused to read can be corrected and
        // re-sent under the same identifier.
        if ($result['result'] !== 'invalid') {
            $this->remember($user, $clientId, $kind, $result, $capturedAt);
        }

        return ['client_id' => $clientId] + $result;
    }

    /**
     * A capture for a carton the desk scanned and searched for while it still
     * had signal — the ordinary receiving path.
     */
    private function applyReceive(User $user, ?int $packageId, array $payload, bool $override, ?string $capturedAt): array
    {
        $package = $packageId
            ? Package::where('company_id', $user->company_id)->find($packageId)
            : null;

        if (! $package) {
            return [
                'result' => 'unknown',
                'reason' => 'This carton is no longer on the books — it may have been removed since the capture was made. Nothing was saved.',
            ];
        }

        [$data, $photo, $error] = $this->validateReceive($user, $payload);
        if ($error !== null) {
            return ['result' => 'invalid', 'reason' => $error];
        }

        if ($package->received_at && ! $override) {
            // Somebody else has already verified this carton. Never assumed to
            // be the same: the clerk sees both records and picks one.
            return [
                'result' => 'conflict',
                'reason' => sprintf(
                    'This carton was verified on %s by %s%s.',
                    $package->received_at->format('j M, H:i'),
                    $package->receivedBy?->name ?: 'a colleague',
                    $package->actual_weight !== null ? ' at '.rtrim(rtrim(number_format((float) $package->actual_weight, 2, '.', ''), '0'), '.').' kg' : ''
                ),
                'package' => $this->facts($package),
                'same_as_file' => $this->matchesFile($package, $data),
            ];
        }

        if ($package->received_at && $override) {
            // The clerk has seen the record on file and chosen theirs: the
            // figures are corrected, and the history says where they came from
            // rather than taking credit for the first weighing.
            $this->workflow->updateDetails($package, $data, 'offline_override', $this->captureNote($user, $capturedAt, 'Corrected from an offline capture'));

            return [
                'result' => 'applied',
                'overrode' => true,
                'package' => $this->facts($package->fresh(['customer', 'warehouse', 'receivedBy'])),
                'price' => CartonPrice::for($package->fresh()),
            ];
        }

        $this->workflow->receive($package, $data, $this->captureNote($user, $capturedAt, 'Received from an offline capture'));

        if ($photo) {
            PackageLabelPhoto::store($package, $photo['image'], $photo['method'], $user->id);
        }

        return [
            'result' => 'applied',
            'package' => $this->facts($package->fresh(['customer', 'warehouse', 'receivedBy'])),
            'price' => CartonPrice::for($package->fresh()),
        ];
    }

    /**
     * A capture for a carton nobody could look up at the time. If its number is
     * unknown it becomes an unidentified carton exactly as the online door
     * makes one; if the number is already on the books, the clerk decides
     * whether the carton on file is this carton or the capture is a duplicate.
     */
    private function applyUnidentified(User $user, array $payload, bool $override, ?string $capturedAt): array
    {
        $tracking = trim((string) ($payload['courier_tracking_number'] ?? ''));

        $existing = $tracking === '' ? null : Package::where('company_id', $user->company_id)
            ->where('courier_tracking_number', $tracking)
            ->first();

        if ($existing && ! $override) {
            return [
                'result' => 'conflict',
                'reason' => sprintf(
                    'A carton with this number is already on the books (%s, %s). Choose which record stands.',
                    $existing->internal_package_id ?: '#'.$existing->id,
                    $existing->received_at ? 'received '.$existing->received_at->format('j M') : 'still expected'
                ),
                'package' => $this->facts($existing),
                'same_as_file' => false,
            ];
        }

        [$data, $photo, $error] = $this->validateUnidentified($user, $payload);
        if ($error !== null) {
            return ['result' => 'invalid', 'reason' => $error];
        }

        $customerId = $data['customer_id'] ?? null;
        unset($data['customer_id']);

        if ($existing && $override) {
            // "Use mine": the carton already on the books is the one in the
            // clerk's hands. It is received with these numbers if it was still
            // expected, and corrected if somebody had already verified it.
            $mapped = [
                'warehouse_id' => $data['warehouse_id'],
                'actual_weight' => $data['actual_weight'] ?? null,
                'received_quantity' => $data['received_quantity'] ?? 1,
                'condition' => $existing->condition ?: 'unverified',
                'warehouse_location' => $data['warehouse_location'],
                'internal_notes' => $data['internal_notes'] ?? null,
            ];

            if ($existing->received_at) {
                $this->workflow->updateDetails($existing, $mapped, 'offline_override', $this->captureNote($user, $capturedAt, 'Corrected from an offline capture of an unregistered carton'));
            } else {
                $this->workflow->receive($existing, $mapped, $this->captureNote($user, $capturedAt, 'Received from an offline capture of an unregistered carton'));
            }

            if ($photo) {
                PackageLabelPhoto::store($existing, $photo['image'], $photo['method'], $user->id);
            }

            return [
                'result' => 'applied',
                'overrode' => true,
                'package' => $this->facts($existing->fresh(['customer', 'warehouse', 'receivedBy'])),
                'price' => CartonPrice::for($existing->fresh()),
            ];
        }

        $data['company_id'] = $user->company_id;
        $data['condition'] = 'unverified';

        $package = $this->workflow->createUnidentified($data);

        if ($photo) {
            PackageLabelPhoto::store($package, $photo['image'], $photo['method'], $user->id);
        }

        /* Naming the importer is what turns a carton in the exceptions queue
           into their cargo, with the usual receipt notification — the same path
           the online door takes when the desk knows whose carton it is. */
        if ($customerId) {
            $customer = \App\Models\Customer::where('company_id', $user->company_id)->find($customerId);
            if ($customer) {
                $this->workflow->assignToCustomer($package, $customer);
            }
        }

        return [
            'result' => 'applied',
            'package' => $this->facts($package->fresh(['customer', 'warehouse', 'receivedBy'])),
            'price' => CartonPrice::for($package->fresh()),
        ];
    }

    /**
     * The same rules the receiving desk applies, so an offline capture can no
     * more smuggle a bad weight in than a typed one can.
     *
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: string|null}
     */
    private function validateReceive(User $user, array $payload): array
    {
        $detailsHere = $user->company->recordsDetailsInChina();
        $required = $detailsHere ? 'required' : 'nullable';

        $validator = Validator::make($payload, [
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $user->company_id)],
            'actual_weight' => [$required, 'numeric', 'gt:0'],
            'received_quantity' => [$required, 'integer', 'min:1'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'condition' => [$required, Rule::in(['good', 'damaged', 'wet', 'incomplete', 'prohibited_hold'])],
            'warehouse_location' => [$required, 'string', 'max:100'],
            'internal_notes' => ['nullable', 'string', 'max:3000'],
            'label_photo' => ['nullable', 'string', 'max:10000000'],
            'label_scan_method' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return [null, null, (string) $validator->errors()->first()];
        }

        $data = $validator->validated();
        if (! $detailsHere) {
            $data['condition'] ??= 'unverified';
        }

        $photo = [
            'image' => $data['label_photo'] ?? null,
            'method' => $data['label_scan_method'] ?? null,
        ];
        unset($data['label_photo'], $data['label_scan_method']);

        return [$data, $photo, null];
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: string|null}
     */
    private function validateUnidentified(User $user, array $payload): array
    {
        $validator = Validator::make($payload, [
            'courier_tracking_number' => ['required', 'string', 'max:100'],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $user->company_id)],
            'actual_weight' => ['nullable', 'numeric', 'gt:0'],
            'received_quantity' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:2000'],
            'shipping_mark' => ['nullable', 'string', 'max:100'],
            'warehouse_location' => ['required', 'string', 'max:100'],
            'internal_notes' => ['nullable', 'string', 'max:3000'],
            'label_photo' => ['nullable', 'string', 'max:10000000'],
            'label_scan_method' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', $user->company_id)],
        ]);

        if ($validator->fails()) {
            return [null, null, (string) $validator->errors()->first()];
        }

        $data = $validator->validated();
        $photo = [
            'image' => $data['label_photo'] ?? null,
            'method' => $data['label_scan_method'] ?? null,
        ];
        unset($data['label_photo'], $data['label_scan_method']);

        return [$data, $photo, null];
    }

    /** Whether the clerk's numbers are the ones already on file. */
    private function matchesFile(Package $package, array $data): bool
    {
        foreach (['actual_weight', 'length_cm', 'width_cm', 'height_cm'] as $field) {
            $mine = $data[$field] ?? null;
            $file = $package->{$field};
            if ($mine === null && $file === null) {
                continue;
            }
            if ((float) $mine !== (float) $file) {
                return false;
            }
        }

        return (int) ($data['received_quantity'] ?? 0) === (int) $package->received_quantity
            && (string) ($data['condition'] ?? '') === (string) $package->condition;
    }

    /** The facts the clerk needs to choose between two records. */
    private function facts(Package $package): array
    {
        return [
            'id' => $package->id,
            'internal_package_id' => $package->internal_package_id,
            'courier_tracking_number' => $package->courier_tracking_number,
            'status' => $package->current_status,
            'customer' => $package->customer?->name,
            'weight' => $package->actual_weight !== null ? (float) $package->actual_weight : null,
            'quantity' => (int) ($package->received_quantity ?? 0),
            'received_at' => $package->received_at?->toIso8601String(),
            'received_by' => $package->receivedBy?->name,
            'warehouse' => $package->warehouse?->name,
        ];
    }

    /**
     * What the history line says: the carton was captured earlier, off the
     * network, and reached the books now. The record never pretends the clerk
     * was online when they were not.
     */
    private function captureNote(User $user, ?string $capturedAt, string $lead): string
    {
        $when = $capturedAt ? Carbon::parse($capturedAt)->format('j M, H:i') : null;

        return $when
            ? sprintf('%s recorded %s by %s (sent %s).', $lead, $when, $user->name, now()->format('j M, H:i'))
            : sprintf('%s by %s.', $lead, $user->name);
    }

    private function remember(User $user, string $clientId, string $kind, array $result, ?string $capturedAt): void
    {
        OfflineReceive::create([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'client_id' => $clientId,
            'kind' => $kind,
            'package_id' => $result['package']['id'] ?? null,
            'result' => $result['result'],
            'reason' => isset($result['reason']) ? mb_substr((string) $result['reason'], 0, 300) : null,
            'captured_at' => $capturedAt ? Carbon::parse($capturedAt) : null,
            'applied_at' => now(),
        ]);
    }

    /** The same identifier arriving again: the earlier answer, unchanged. */
    private function answerFrom(OfflineReceive $seen): array
    {
        $answer = [
            'client_id' => $seen->client_id,
            'result' => $seen->result,
            'reason' => $seen->reason,
            'replayed' => true,
        ];

        $package = $seen->package_id
            ? Package::with(['customer', 'warehouse', 'receivedBy'])->find($seen->package_id)
            : null;

        if ($package) {
            $answer['package'] = $this->facts($package);
            if ($seen->result === 'applied') {
                $answer['price'] = CartonPrice::for($package);
            }
        }

        return $answer;
    }
}
