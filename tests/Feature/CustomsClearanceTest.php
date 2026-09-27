<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomsClearance;
use App\Models\CustomsClearanceEvent;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\StaffNotification;
use App\Models\User;
use App\Services\CustomsClearanceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Customs clearance, recorded by the people who are there.
 *
 * Spanhaul has no feed from ICUMS, so every stage here comes from a person: the
 * Ghana team or the importer's own clearing agent. What matters, and what these
 * tests hold, is:
 *
 *  - a record cannot exist without the declaration number, because that number
 *    is the only thing that lets anyone check it against customs;
 *  - the importer is told the working stages quietly (portal only) and the two
 *    milestones they can act on loudly (portal and text) — the owner's rule;
 *  - the company's own staff hear about every stage, in their portal;
 *  - one company's consignment is invisible and unreachable from another's.
 */
class CustomsClearanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function staff(string $role = 'ghana_operations', ?Company $company = null): User
    {
        $company ??= Company::firstOrFail();

        return User::create([
            'company_id' => $company->id,
            'name' => 'Staff '.$role,
            'email' => 'staff.'.$role.'.'.Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }

    private function importer(Company $company, string $name = 'Clearing Importer'): Customer
    {
        return Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-'.Str::random(5),
            'name' => $name,
            'phone' => '+233 24 000 '.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'location' => 'Accra',
            'is_active' => true,
            'communication_consent' => true,
        ]);
    }

    /** An importer with cartons on a shipment — the unit a declaration covers. */
    private function consignment(Company $company, ?Customer $customer = null): array
    {
        $customer ??= $this->importer($company);

        $batch = ShipmentBatch::create([
            'company_id' => $company->id,
            'reference' => 'SEA-'.Str::random(6),
            'shipping_method' => 'sea',
            'origin' => 'Guangzhou',
            'destination' => 'Tema',
            'status' => 'arrived_ghana',
        ]);

        $package = Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-'.Str::random(5),
            'courier_tracking_number' => '4'.str_pad((string) random_int(0, 9999999999999), 13, '0', STR_PAD_LEFT),
            'shipping_mark' => 'GT('.Str::random(6).')',
            'description' => 'Household goods',
            'expected_quantity' => 3,
            'received_quantity' => 3,
            'current_status' => 'arrived_ghana',
            'received_at' => now(),
        ]);

        return [$customer, $batch, $package];
    }

    // ------------------------------------------------------ the declaration number

    public function test_a_clearance_cannot_be_opened_without_the_declaration_number(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);
        $staff = $this->staff('ghana_operations', $company);

        $this->actingAs($staff)
            ->post(route('clearance.store'), [
                'customer_id' => $customer->id,
                'shipment_batch_id' => $batch->id,
                'boe_number' => '',
            ])
            ->assertSessionHasErrors('boe_number');

        $this->assertSame(0, CustomsClearance::count());
    }

    public function test_the_declaration_number_is_kept_and_shown_with_the_official_lookup(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);

        $this->actingAs($this->staff('ghana_operations', $company))
            ->post(route('clearance.store'), [
                'customer_id' => $customer->id,
                'shipment_batch_id' => $batch->id,
                'boe_number' => 'BOE-2026-778812',
                'clearing_agent_name' => 'Tema Clearing Services',
            ])
            ->assertRedirect();

        $clearance = CustomsClearance::firstOrFail();
        $this->assertSame('BOE-2026-778812', $clearance->boe_number);
        $this->assertSame('lodged', $clearance->stage);

        // The record is only useful if the official page is one tap away.
        $this->actingAs($this->staff('ghana_operations', $company))
            ->get(route('clearance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clearances.data.0.boe_number', 'BOE-2026-778812')
                ->where('icums.tracking_url', config('customs.icums.tracking_url')));
    }

    // ------------------------------------------------- in the reader's language

    /**
     * The customs vocabulary is written the way the port talks, and it lives in
     * config/customs.php — which means it never passed through the translator. A
     * screen in Chinese showed "Duty assessed" and "Yellow — documentary check"
     * between Chinese sentences, on the staff worklist and on the importer's own
     * timeline. Found by looking at a real screen
     * (preview/cjk-font/shots/customs-worklist.png), not by a test — so here is
     * the test.
     */
    public function test_the_stage_names_reach_the_reader_in_their_own_language(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);

        $this->actingAs($this->staff('ghana_operations', $company))
            ->post(route('clearance.store'), [
                'customer_id' => $customer->id,
                'shipment_batch_id' => $batch->id,
                'boe_number' => 'BOE-2026-990011',
                'risk_channel' => 'yellow',
            ])
            ->assertRedirect();

        // English first: the vocabulary the port uses is what an English reader sees.
        $this->actingAs($this->staff('ghana_operations', $company))
            ->get(route('clearance.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stages.0.label', 'Declaration lodged')
                ->where('stages.6.label', 'Ready for collection')
                ->where('riskChannels.yellow', 'Yellow — documentary check'));

        // …and the same page in Chinese, stage for stage, in order. The language
        // arrives the way it does in the product — a staff account's own preferred
        // locale (ConfigurableLocale precedence 3) — not by reaching into app().
        $chineseReader = $this->staff('ghana_operations', $company);
        $chineseReader->update(['preferred_locale' => 'zh']);

        $this->actingAs($chineseReader)
            ->get(route('clearance.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stages.0.label', '已报关')
                ->where('stages.1.label', '正在估价')
                ->where('stages.2.label', '关税已核定')
                ->where('stages.3.label', '关税已缴清')
                ->where('stages.4.label', '查验中')
                ->where('stages.5.label', '海关已放行')
                ->where('stages.6.label', '可提货')
                ->where('riskChannels.green', '绿通 — 无需查验')
                ->where('riskChannels.yellow', '黄通 — 单证查验')
                ->where('riskChannels.red', '红通 — 实物查验'));

        // The stage the record shows, and the importer's own timeline, come from
        // the same place — a translated dropdown beside an English badge would be
        // worse than either. (The label is resolved when it is read, in whatever
        // locale the reader is in.)
        app()->setLocale('zh');
        $clearance = CustomsClearance::firstOrFail();
        $this->assertSame('已报关', $clearance->stageLabel());

        $event = CustomsClearanceEvent::create([
            'company_id' => $company->id,
            'customs_clearance_id' => $clearance->id,
            'stage' => 'released',
            'from_stage' => 'lodged',
            'source' => 'staff',
        ]);
        $this->assertSame('海关已放行', $event->stageLabel());
    }

    // ------------------------------------------------- who is told, and how loudly

    public function test_the_working_stages_reach_the_portal_but_not_the_phone(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);
        $staff = $this->staff('ghana_operations', $company);

        $this->actingAs($staff)->post(route('clearance.store'), [
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-000001',
        ]);

        $clearance = CustomsClearance::firstOrFail();

        foreach (['valued', 'duty_assessed', 'duty_paid', 'examination'] as $stage) {
            $this->actingAs($staff)
                ->post(route('clearance.advance', $clearance), ['stage' => $stage])
                ->assertRedirect();
        }

        $channels = Notification::where('customer_id', $customer->id)->pluck('channel')->unique()->values()->all();

        // Seen in the portal, never texted: five quiet stages, one channel.
        $this->assertSame(['app'], $channels, 'quiet customs stages must not send anything to a handset');
        $this->assertSame(5, Notification::where('customer_id', $customer->id)->where('channel', 'app')->count());
        $this->assertSame(0, Notification::where('customer_id', $customer->id)->where('channel', 'sms')->count());
    }

    public function test_the_two_milestones_reach_the_portal_and_the_phone(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);
        $staff = $this->staff('ghana_operations', $company);

        $this->actingAs($staff)->post(route('clearance.store'), [
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-000002',
        ]);
        $clearance = CustomsClearance::firstOrFail();

        $this->actingAs($staff)->post(route('clearance.advance', $clearance), ['stage' => 'released'])->assertRedirect();
        $this->actingAs($staff)->post(route('clearance.advance', $clearance), [
            'stage' => 'ready_for_collection',
            'collection_code' => '4471',
            'collection_point' => 'Tema warehouse, gate 2',
        ])->assertRedirect();

        // Released and ready-for-collection are the moments an importer acts on,
        // so each goes out as both a portal record and a text.
        foreach (['released', 'ready_for_collection'] as $stage) {
            $this->assertSame(1, Notification::where('customer_id', $customer->id)
                ->where('event_type', 'customs_'.$stage)->where('channel', 'app')->count(), $stage.' should reach the portal');
            $this->assertSame(1, Notification::where('customer_id', $customer->id)
                ->where('event_type', 'customs_'.$stage)->where('channel', 'sms')->count(), $stage.' should be texted');
        }

        // And the text carries what the importer actually needs at the gate.
        $sms = Notification::where('customer_id', $customer->id)
            ->where('event_type', 'customs_ready_for_collection')->where('channel', 'sms')->firstOrFail();
        $this->assertStringContainsString('4471', (string) $sms->rendered_message);
        $this->assertStringContainsString('Tema warehouse', (string) $sms->rendered_message);
    }

    public function test_entering_customs_no_longer_texts_the_importer(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch, $package] = $this->consignment($company);

        app(\App\Services\PackageWorkflowService::class)
            ->transition($package, 'customs_clearance', 'Tema', null, 'status_update', true);

        $channels = Notification::where('package_id', $package->id)->pluck('channel')->unique()->values()->all();

        $this->assertSame(['app'], $channels, 'the moment a package enters clearing is a quiet one');
    }

    // --------------------------------------------------------- the staff always know

    public function test_staff_hear_about_every_stage_in_their_own_portal(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);
        $staff = $this->staff('ghana_operations', $company);

        $this->actingAs($staff)->post(route('clearance.store'), [
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-000003',
        ]);
        $clearance = CustomsClearance::firstOrFail();

        foreach (['valued', 'duty_assessed', 'duty_paid', 'examination', 'released'] as $stage) {
            $this->actingAs($staff)->post(route('clearance.advance', $clearance), ['stage' => $stage]);
        }
        $this->actingAs($staff)->post(route('clearance.advance', $clearance), [
            'stage' => 'ready_for_collection', 'collection_code' => '9902', 'collection_point' => 'Tema, gate 2',
        ]);

        // Seven stages, seven alerts — including every one the importer was not
        // texted about. That asymmetry is the point.
        $this->assertSame(7, StaffNotification::where('company_id', $company->id)->count());

        foreach (array_keys(config('customs.stages')) as $stage) {
            $this->assertSame(1, StaffNotification::where('event_type', 'customs_'.$stage)->count(), 'staff should be told about '.$stage);
        }

        $this->actingAs($staff)
            ->get(route('staff.alerts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('unreadCount', 7)
                ->has('alerts.data', 7));
    }

    public function test_reading_the_inbox_is_per_person(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);
        $first = $this->staff('ghana_operations', $company);
        $second = $this->staff('company_admin', $company);

        $this->actingAs($first)->post(route('clearance.store'), [
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-000004',
        ]);

        $this->actingAs($first)->post(route('staff.alerts.read'))->assertRedirect();
        $this->assertSame(0, StaffNotification::query()->unreadBy($first->id)->count());
        $this->assertSame(1, StaffNotification::query()->unreadBy($second->id)->count(), 'one person reading must not clear another person\'s inbox');
    }

    // ------------------------------------------------------------- ready to collect

    public function test_ready_for_collection_needs_a_code_and_a_place(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);
        $staff = $this->staff('ghana_operations', $company);

        $this->actingAs($staff)->post(route('clearance.store'), [
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-000005',
        ]);
        $clearance = CustomsClearance::firstOrFail();

        $this->actingAs($staff)
            ->post(route('clearance.advance', $clearance), ['stage' => 'ready_for_collection'])
            ->assertSessionHasErrors(['collection_code', 'collection_point']);

        $this->assertSame('lodged', $clearance->fresh()->stage, 'a half-complete collection notice must not go out');

        // The lodgement notification from opening the record is expected; what
        // must not exist is anything telling the importer to come and collect.
        $this->assertSame(0, Notification::where('customer_id', $customer->id)
            ->where('event_type', 'customs_ready_for_collection')->count());
    }

    // ----------------------------------------------------------------- the record

    public function test_the_story_is_appended_not_rewritten(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);
        $staff = $this->staff('ghana_operations', $company);

        $service = app(CustomsClearanceService::class);
        $this->actingAs($staff);

        $clearance = $service->open([
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-000006',
        ], $staff);

        $service->advance($clearance, 'released', [], $staff, 'staff');
        // A correction: the agent says it was still being examined. Recorded as
        // a new step, never by editing the old one.
        $service->advance($clearance->fresh(), 'examination', ['note' => 'Agent says examination resumed'], $staff, 'agent');

        $events = CustomsClearanceEvent::where('customs_clearance_id', $clearance->id)->orderBy('id')->get();

        $this->assertSame(['lodged', 'released', 'examination'], $events->pluck('stage')->all());
        $this->assertSame([null, 'lodged', 'released'], $events->pluck('from_stage')->all());
        $this->assertSame('agent', $events->last()->source);
        $this->assertSame('Agent says examination resumed', $events->last()->note);
        $this->assertSame('examination', $clearance->fresh()->stage);
    }

    public function test_what_the_importer_was_told_is_recorded_on_the_event(): void
    {
        $company = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($company);
        $staff = $this->staff('ghana_operations', $company);
        $this->actingAs($staff);

        $service = app(CustomsClearanceService::class);
        $clearance = $service->open([
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-000007',
        ], $staff);

        $this->assertSame(['app'], CustomsClearanceEvent::firstOrFail()->notified_channels);

        $service->advance($clearance, 'released', [], $staff, 'staff');

        $released = CustomsClearanceEvent::where('stage', 'released')->firstOrFail();
        $this->assertEqualsCanonicalizing(['app', 'sms'], (array) $released->notified_channels);
    }

    // ------------------------------------------------------------------- isolation

    public function test_another_companys_consignment_is_invisible_and_unreachable(): void
    {
        $ours = Company::firstOrFail();
        [$customer, $batch] = $this->consignment($ours);
        $staff = $this->staff('ghana_operations', $ours);

        $this->actingAs($staff)->post(route('clearance.store'), [
            'customer_id' => $customer->id,
            'shipment_batch_id' => $batch->id,
            'boe_number' => 'BOE-2026-000008',
        ]);
        $clearance = CustomsClearance::firstOrFail();

        $other = Company::create([
            'name' => 'Other Carrier', 'slug' => 'other-'.Str::random(4),
            'contact_name' => 'O', 'contact_email' => 'o@carrier.test', 'contact_phone' => '+233 20 000 3333',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
        $intruder = $this->staff('company_admin', $other);

        $this->actingAs($intruder)
            ->get(route('clearance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('clearances.data', 0));

        $this->actingAs($intruder)
            ->post(route('clearance.advance', $clearance), ['stage' => 'released'])
            ->assertNotFound();

        $this->assertSame('lodged', $clearance->fresh()->stage);
        $this->assertSame(0, StaffNotification::where('company_id', $other->id)->count());
    }

    public function test_a_company_cannot_open_a_clearance_for_another_companys_importer(): void
    {
        $ours = Company::firstOrFail();
        [, $ourBatch] = $this->consignment($ours);

        $other = Company::create([
            'name' => 'Second Carrier', 'slug' => 'second-'.Str::random(4),
            'contact_name' => 'S', 'contact_email' => 's@carrier.test', 'contact_phone' => '+233 20 000 4444',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
        $theirImporter = $this->importer($other, 'Their Importer');
        $staff = $this->staff('ghana_operations', $ours);

        $this->actingAs($staff)
            ->post(route('clearance.store'), [
                'customer_id' => $theirImporter->id,
                'shipment_batch_id' => $ourBatch->id,
                'boe_number' => 'BOE-2026-000009',
            ])
            ->assertForbidden();

        $this->assertSame(0, CustomsClearance::count());
    }
}
