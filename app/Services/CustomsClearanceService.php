<?php

namespace App\Services;

use App\Models\CustomsClearance;
use App\Models\CustomsClearanceEvent;
use App\Models\Customer;
use App\Models\ShipmentBatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opening and advancing a customs clearance.
 *
 * The declaration number is taken at lodgement — the first stage — because it
 * is the key to everything afterwards: the timeline an importer reads here,
 * and the official ICUMS page a staff member or the importer can open beside
 * it. A clearance that cannot be looked up on ICUMS is a clearance nobody can
 * argue with customs about, so the record refuses to be created without one.
 *
 * Advancing a stage does three things, in this order and in one transaction:
 * the clearance row moves, an event is appended to the story, and both
 * audiences are told — the importer through CustomerNotificationService
 * (which applies the channel rule), and the company's own staff through their
 * portal, at every stage without exception.
 */
class CustomsClearanceService
{
    public function __construct(
        private readonly CustomerNotificationService $customers,
        private readonly StaffNotificationService $staff,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * Record a declaration against one importer's consignment on one shipment.
     *
     * @param  array<string, mixed>  $data
     */
    public function open(array $data, ?User $actor = null): CustomsClearance
    {
        $boe = trim((string) ($data['boe_number'] ?? ''));
        if ($boe === '') {
            throw ValidationException::withMessages([
                'boe_number' => 'The declaration number is required — it is what links this record to ICUMS.',
            ]);
        }

        $batch = ShipmentBatch::findOrFail($data['shipment_batch_id']);
        $customer = Customer::findOrFail($data['customer_id']);

        return DB::transaction(function () use ($data, $boe, $batch, $customer, $actor) {
            $clearance = CustomsClearance::create([
                // Stated rather than inferred from the signed-in user: the same
                // service records a stage when a job or a console command runs it.
                'company_id' => $batch->company_id,
                'customer_id' => $customer->id,
                'shipment_batch_id' => $batch->id,
                'consolidation_id' => $data['consolidation_id'] ?? null,
                'boe_number' => $boe,
                'ucr_number' => $data['ucr_number'] ?? null,
                'manifest_number' => $data['manifest_number'] ?? null,
                'bl_number' => $data['bl_number'] ?? null,
                'clearing_agent_id' => $data['clearing_agent_id'] ?? null,
                'clearing_agent_name' => $data['clearing_agent_name'] ?? null,
                'clearing_agent_phone' => $data['clearing_agent_phone'] ?? null,
                'stage' => 'lodged',
                'risk_channel' => $data['risk_channel'] ?? null,
                'currency' => $data['currency'] ?? 'GHS',
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]);

            $this->record($clearance, 'lodged', null, $actor, 'staff', "Declaration {$boe} lodged.");

            return $clearance->fresh();
        });
    }

    /**
     * Move a consignment to a new stage and tell everyone who should know.
     *
     * @param  array<string, mixed>  $data  stage-specific fields (amounts, risk channel, collection details, note)
     */
    public function advance(
        CustomsClearance $clearance,
        string $stage,
        array $data = [],
        ?User $actor = null,
        string $source = 'staff',
    ): CustomsClearance {
        if (! array_key_exists($stage, config('customs.stages', []))) {
            throw ValidationException::withMessages(['stage' => 'That is not a customs stage.']);
        }

        return DB::transaction(function () use ($clearance, $stage, $data, $actor, $source) {
            $from = $clearance->stage;

            $attributes = ['stage' => $stage, 'updated_by' => $actor?->id];

            foreach ([
                'ucr_number', 'manifest_number', 'bl_number',
                'clearing_agent_id', 'clearing_agent_name', 'clearing_agent_phone',
                'risk_channel', 'currency', 'duty_assessed', 'duty_paid',
                'collection_code', 'collection_point', 'collection_hours', 'collection_instructions',
                'notes',
            ] as $field) {
                if (array_key_exists($field, $data)) {
                    $attributes[$field] = $data[$field];
                }
            }

            // The two moments the rest of the product sorts and reports by.
            if ($stage === 'released' && ! $clearance->released_at) {
                $attributes['released_at'] = now();
            }
            if ($stage === 'ready_for_collection' && ! $clearance->ready_for_collection_at) {
                $attributes['ready_for_collection_at'] = now();
            }

            $clearance->update($attributes);

            $this->record($clearance, $stage, $from, $actor, $source, $data['note'] ?? null);

            return $clearance->fresh();
        });
    }

    /**
     * Put a consignment in one named clearing agent's hands — or take it out.
     *
     * Assignment is not a stage, so it stays out of the stage history the
     * importer reads; it is an internal hand-over, recorded in the activity
     * trail and told to the company's staff. From here the agent's own scoped
     * login sees this consignment on their worklist and can record stages on it,
     * and only on it.
     *
     * A null agent un-assigns, leaving whatever free-text agent details the
     * office had typed in place.
     */
    public function assignAgent(CustomsClearance $clearance, ?User $agent, ?User $actor = null): CustomsClearance
    {
        if ($agent) {
            $belongs = $agent->role === 'clearing_agent'
                && $agent->is_active
                && $agent->company_id === $clearance->company_id;

            if (! $belongs) {
                throw ValidationException::withMessages([
                    'clearing_agent_id' => 'Choose one of this company\'s own clearing-agent logins.',
                ]);
            }
        }

        $clearance->update([
            'clearing_agent_id' => $agent?->id,
            'clearing_agent_name' => $agent?->name ?: $clearance->clearing_agent_name,
            'clearing_agent_phone' => $agent?->phone ?: $clearance->clearing_agent_phone,
            'updated_by' => $actor?->id,
        ]);

        $clearance = $clearance->fresh();

        $this->staff->record(
            eventType: $agent ? 'customs_agent_assigned' : 'customs_agent_cleared',
            title: $agent
                ? 'Clearing agent '.$agent->name.' assigned — '.($clearance->customer->name ?? 'importer')
                : 'Clearing agent removed — '.($clearance->customer->name ?? 'importer'),
            body: sprintf(
                'Declaration %s on %s%s.',
                $clearance->boe_number,
                $clearance->batch->reference ?? 'the consignment',
                $agent ? ' is now on '.$agent->name.'\'s worklist.' : ' is back with the office.',
            ),
            link: route('clearance.index', [], false).'?focus='.$clearance->id,
            subject: $clearance,
        );

        $this->activity->record(
            'customs.agent_assigned',
            $clearance,
            $agent
                ? 'Clearing agent '.$agent->name.' assigned to declaration '.$clearance->boe_number.'.'
                : 'Clearing agent removed from declaration '.$clearance->boe_number.'.',
        );

        return $clearance;
    }

    /**
     * Append the event, then tell the importer and the staff.
     *
     * The event is written before anything is sent: the story is the source of
     * truth, and a messaging failure must never lose a stage that really
     * happened. The channels actually used are stored back onto the event.
     */
    private function record(
        CustomsClearance $clearance,
        string $stage,
        ?string $fromStage,
        ?User $actor,
        string $source,
        ?string $note,
    ): CustomsClearanceEvent {
        $event = CustomsClearanceEvent::create([
            'company_id' => $clearance->company_id,
            'customs_clearance_id' => $clearance->id,
            'stage' => $stage,
            'from_stage' => $fromStage,
            'note' => $note,
            'source' => $source,
            'actor_user_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'created_at' => now(),
        ]);

        $channels = $this->customers->sendCustomsStage($clearance->fresh(), $event);
        $event->update(['notified_channels' => $channels]);

        $this->notifyStaff($clearance->fresh(), $stage, $source, $actor);

        return $event;
    }

    /**
     * Staff are told at every stage, without exception, in their own portal.
     * This is the owner's rule: the importer hears less, the company hears
     * everything.
     */
    private function notifyStaff(CustomsClearance $clearance, string $stage, string $source, ?User $actor): void
    {
        // Deliberately the config's English, not the acting user's language: one
        // stored notification is read by every role in the company, and a message
        // frozen in whoever happened to be at the port is worse than a shared word.
        // The screens each reader opens are translated; the inbox line is the office's
        // own record. (The importer's own text message is translated properly — it is
        // written per recipient through the notifications.* keys.)
        $label = (string) config('customs.stages.'.$stage, $stage);
        $reference = (string) ($clearance->batch->reference ?? '');
        $importer = (string) ($clearance->customer->name ?? 'importer');
        $who = $source === 'agent' ? 'the clearing agent' : ($actor?->name ?? 'staff');

        $this->staff->record(
            eventType: 'customs_'.$stage,
            title: $label.' — '.$importer,
            body: trim(sprintf(
                '%s on %s (declaration %s). Recorded by %s.%s',
                $label,
                $reference !== '' ? $reference : 'the consignment',
                $clearance->boe_number,
                $who,
                $stage === 'ready_for_collection' && $clearance->collection_code
                    ? ' Collection code '.$clearance->collection_code.'.'
                    : '',
            )),
            link: route('clearance.index', [], false).'?focus='.$clearance->id,
            subject: $clearance,
            severity: in_array($stage, ['released', 'ready_for_collection'], true) ? 'success' : 'info',
        );

        // One line in the company's own activity trail, so the clearance
        // timeline and the audit log agree about what happened and when.
        $this->activity->record('customs.'.$stage, $clearance, $label.' recorded for '.$importer);
    }
}
