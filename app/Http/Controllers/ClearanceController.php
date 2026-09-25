<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomsClearance;
use App\Models\ShipmentBatch;
use App\Models\User;
use App\Services\CustomsClearanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The customs worklist — the Ghana team's, and the clearing agent's.
 *
 * Customs clearing is not done from a desk: it happens standing at Tema with a
 * phone. So the page is a list of consignments and a row of buttons — tap the
 * stage that just happened — rather than a form with twenty fields. The
 * declaration number is asked for once, when the row is opened, because
 * everything afterwards keys off it.
 *
 * The same screen serves the clearing agent, who is not the company's staff:
 * an agent sees only the consignments assigned to them, and the middleware
 * that confines their login lets them reach nothing else. Around that, the
 * company assigns and re-assigns consignments between its agents.
 */
class ClearanceController extends Controller
{
    public function __construct(private readonly CustomsClearanceService $clearance) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $companyId = $user->company_id;
        $isAgent = $user->role === 'clearing_agent';

        // Furthest through clearing first: those are the ones the importer is
        // waiting on. Written as a CASE with bindings rather than MySQL's
        // FIELD(), so the worklist behaves identically on the production
        // database and in the tests.
        $stages = array_keys(config('customs.stages', []));
        $rank = array_flip(array_reverse($stages));
        $position = 'CASE stage '.implode(' ', array_map(
            fn ($stage, $order) => 'WHEN ? THEN '.$order,
            array_keys($rank),
            array_values($rank),
        )).' ELSE 99 END';

        $clearances = CustomsClearance::with([
            'customer:id,name,phone,customer_code',
            'batch:id,reference,shipping_method,origin,destination,status,actual_arrival_at',
            'events' => fn ($q) => $q->orderByDesc('created_at')->orderByDesc('id')->limit(1),
        ])
            // An agent's worklist is the consignments handed to them, and only
            // those: the row filter is the isolation, not the screen.
            ->when($isAgent, fn ($q) => $q->where('clearing_agent_id', $user->id))
            ->when($request->filled('stage'), fn ($q) => $q->where('stage', $request->string('stage')))
            ->orderByRaw($position, array_keys($rank))
            ->orderByDesc('updated_at')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Clearance/Index', [
            'clearances' => $clearances,
            'stages' => collect(config('customs.stages', []))
                ->map(fn ($label, $key) => [
                    'key' => $key,
                    'label' => $label,
                    // Which of these stages reach the importer as a text, so the
                    // person recording knows what the importer is about to get.
                    'texts_importer' => in_array('sms', (array) config('customs.channels.'.$key, []), true),
                ])->values(),
            'riskChannels' => config('customs.risk_channels', []),
            'icums' => config('customs.icums', []),
            'focus' => $request->integer('focus') ?: null,
            // An agent records stages; opening declarations and handing work
            // between agents belongs to the company.
            'isAgent' => $isAgent,
            'agents' => $isAgent ? [] : $this->agentsOf($companyId),
            // Only what can still be opened: a consignment that is not on a
            // shipment has nothing for customs to declare against yet.
            'openable' => $isAgent ? [] : $this->openableConsignments($companyId),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'shipment_batch_id' => ['required', 'integer'],
            'boe_number' => ['required', 'string', 'max:64'],
            'ucr_number' => ['nullable', 'string', 'max:64'],
            'manifest_number' => ['nullable', 'string', 'max:64'],
            'bl_number' => ['nullable', 'string', 'max:64'],
            'clearing_agent_name' => ['nullable', 'string', 'max:190'],
            'clearing_agent_phone' => ['nullable', 'string', 'max:40'],
            'risk_channel' => ['nullable', Rule::in(array_keys(config('customs.risk_channels', [])))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        abort_if($request->user()->role === 'clearing_agent', 403, 'Clearing agents record stages; opening a declaration is the company\'s job.');

        // A company can only open a clearance for its own importer, on its own
        // shipment. Checked here as well as by the company scope, because the
        // ids arrive from a form.
        $companyId = $request->user()->company_id;
        abort_unless(Customer::where('company_id', $companyId)->whereKey($data['customer_id'])->exists(), 403);
        abort_unless(ShipmentBatch::where('company_id', $companyId)->whereKey($data['shipment_batch_id'])->exists(), 403);

        $exists = CustomsClearance::where('customer_id', $data['customer_id'])
            ->where('shipment_batch_id', $data['shipment_batch_id'])
            ->exists();
        if ($exists) {
            return back()->with('error', __('That consignment already has a customs record. Open it and add the stage there.'));
        }

        $clearance = $this->clearance->open($data, $request->user());

        return redirect()->route('clearance.index', ['focus' => $clearance->id])
            ->with('success', 'Declaration '.$clearance->boe_number.' recorded. Customs stages can now be added.');
    }

    public function advance(Request $request, CustomsClearance $clearance): RedirectResponse
    {
        $user = $request->user();
        abort_unless($clearance->company_id === $user->company_id, 403);

        // An agent may move the consignments assigned to them and no others —
        // checked here as well as on the worklist, because the id arrives from
        // a form and a refusal must not depend on what was rendered.
        if ($user->role === 'clearing_agent') {
            abort_unless($clearance->clearing_agent_id === $user->id, 403, 'That consignment is not on your worklist.');
        }

        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys(config('customs.stages', [])))],
            'note' => ['nullable', 'string', 'max:1000'],
            'risk_channel' => ['nullable', Rule::in(array_keys(config('customs.risk_channels', [])))],
            'duty_assessed' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'duty_paid' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'currency' => ['nullable', 'string', 'max:8'],
            'ucr_number' => ['nullable', 'string', 'max:64'],
            'collection_code' => ['nullable', 'string', 'max:32'],
            'collection_point' => ['nullable', 'string', 'max:190'],
            'collection_hours' => ['nullable', 'string', 'max:120'],
            'collection_instructions' => ['nullable', 'string', 'max:1000'],
        ]);

        $stage = $data['stage'];

        // What the importer must be told when the goods are ready to collect.
        // Without a code there is nothing for them to present at the gate, so
        // the stage is refused rather than sent half-complete.
        if ($stage === 'ready_for_collection') {
            $request->validate([
                'collection_code' => ['required', 'string', 'max:32'],
                'collection_point' => ['required', 'string', 'max:190'],
            ], [
                'collection_code.required' => 'The collection code is what the importer presents at the gate — it is required.',
                'collection_point.required' => 'Say where to collect: the importer is being sent there.',
            ]);
        }

        $this->clearance->advance($clearance, $stage, $data, $user, $user->role === 'clearing_agent' ? 'agent' : 'staff');

        $label = (string) config('customs.stages.'.$stage, $stage);

        return back()->with('success', $label.' recorded for '.($clearance->customer->name ?? 'the importer').'.');
    }

    /**
     * Hand a consignment to one of the company's clearing-agent logins, or take
     * it back. The agent's own login then shows it on their worklist.
     */
    public function assign(Request $request, CustomsClearance $clearance): RedirectResponse
    {
        abort_unless($clearance->company_id === $request->user()->company_id, 403);

        $data = $request->validate([
            'clearing_agent_id' => ['nullable', 'integer'],
        ]);

        $agent = isset($data['clearing_agent_id'])
            ? User::where('company_id', $clearance->company_id)->whereKey($data['clearing_agent_id'])->first()
            : null;

        if (isset($data['clearing_agent_id']) && ! $agent) {
            return back()->with('error', __('That clearing agent is not part of this company.'));
        }

        $this->clearance->assignAgent($clearance, $agent, $request->user());

        return back()->with('success', $agent
            ? $agent->name.' now sees this consignment on their worklist.'
            : 'The consignment is back with the office.');
    }

    /** The company's clearing-agent logins, for the assignment control. */
    private function agentsOf(?int $companyId): array
    {
        if (! $companyId) {
            return [];
        }

        return User::where('company_id', $companyId)
            ->where('role', 'clearing_agent')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'phone'])
            ->map(fn (User $agent) => [
                'id' => $agent->id,
                'name' => $agent->name,
                'phone' => $agent->phone,
            ])
            ->all();
    }

    /**
     * Consignments that have arrived and have no customs record yet: the
     * candidates for a new declaration. Keyed by importer and shipment,
     * because that is the unit a declaration covers.
     */
    private function openableConsignments(?int $companyId): array
    {
        if (! $companyId) {
            return [];
        }

        return DB::table('packages')
            ->join('customers', 'customers.id', '=', 'packages.customer_id')
            ->join('shipment_batches', 'shipment_batches.id', '=', 'packages.shipment_batch_id')
            ->leftJoin('customs_clearances', function ($join): void {
                $join->on('customs_clearances.customer_id', '=', 'packages.customer_id')
                    ->on('customs_clearances.shipment_batch_id', '=', 'packages.shipment_batch_id');
            })
            ->where('packages.company_id', $companyId)
            ->whereNotNull('packages.shipment_batch_id')
            ->whereNull('customs_clearances.id')
            ->groupBy('packages.customer_id', 'packages.shipment_batch_id', 'customers.name', 'shipment_batches.reference', 'shipment_batches.status')
            ->orderByDesc('shipment_batches.reference')
            ->limit(200)
            ->get([
                'packages.customer_id',
                'packages.shipment_batch_id',
                'customers.name as customer_name',
                'shipment_batches.reference as batch_reference',
                'shipment_batches.status as batch_status',
                DB::raw('COUNT(packages.id) as package_count'),
            ])
            ->map(fn ($row) => [
                'customer_id' => (int) $row->customer_id,
                'customer_name' => (string) $row->customer_name,
                'shipment_batch_id' => (int) $row->shipment_batch_id,
                'batch_reference' => (string) $row->batch_reference,
                'batch_status' => (string) $row->batch_status,
                'package_count' => (int) $row->package_count,
            ])
            ->all();
    }
}
