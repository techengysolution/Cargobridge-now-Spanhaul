<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\CustomerProblemReply;
use App\Models\CustomerProblemReport;
use App\Models\ImporterPayment;
use App\Models\Notification;
use App\Models\Package;
use App\Models\User;
use App\Services\CustomerNotificationService;
use App\Services\ImporterLedgerService;
use App\Services\LandedCostService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The importer portal's Batch 2 (owner's items D, E, F — 26 September 2026):
 *
 *   D · the statement and the receipts, with a date range, as downloads;
 *   E · problem reports get answered — a short thread and a status;
 *   F · choose how we reach them: text, in-app, or both, per kind of event.
 *
 * And the two things that make those safe: a ranged statement must still add
 * up (opening balance + the period's movement = closing balance), and the
 * portal knows people by their phone number rather than by a user account, so
 * every route here re-checks that the record belongs to the importer who signed
 * in. An importer may read their own report; nobody else's.
 */
class ImporterLedgerAndRepliesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->company = Company::firstOrFail();
        $this->company->forceFill([
            'usd_rate_per_cbm' => 120.0,
            'ghs_per_usd' => 12.5,
        ])->save();

        $this->customer = Customer::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_code' => 'C-9001',
            'name' => 'Ledger Importer',
            'location' => 'Accra',
            'phone' => '233244550001',
            'shipping_mark' => 'LI(9001)',
            'is_active' => true,
            'communication_consent' => true,
        ]);
    }

    private function asImporter(?Customer $customer = null): static
    {
        $customer ??= $this->customer;

        return $this->withSession(['customer_phone_digits' => preg_replace('/\D+/', '', (string) $customer->phone)]);
    }

    private function otherImporter(): Customer
    {
        return Customer::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_code' => 'C-9002',
            'name' => 'Someone Else',
            'location' => 'Tema',
            'phone' => '233244550002',
            'is_active' => true,
            'communication_consent' => true,
        ]);
    }

    private function bill(Customer $customer, float $charge, string $currency = 'GHS', ?string $confirmedAt = null): Consolidation
    {
        return Consolidation::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'reference' => 'CON-'.Str::random(6),
            'status' => 'confirmed',
            'currency' => $currency,
            'charge_amount' => $charge,
            'amount_paid' => 0,
            'confirmed_at' => $confirmedAt ? \Illuminate\Support\Carbon::parse($confirmedAt) : now()->subDays(40),
            'total_cbm' => 2.0,
            'rate_per_cbm' => $charge / 2,
        ]);
    }

    private function paid(Consolidation $bill, float $amount, ?string $paidAt = null): ImporterPayment
    {
        return ImporterPayment::withoutGlobalScopes()->create([
            'company_id' => $bill->company_id,
            'customer_id' => $bill->customer_id,
            'consolidation_id' => $bill->id,
            'gateway' => 'paystack',
            'reference' => 'PSK-'.Str::random(8),
            'provider_reference' => '5566'.random_int(1000, 9999),
            'amount' => $amount,
            'currency' => $bill->currency,
            'status' => 'success',
            'channel' => 'card',
            'paid_at' => $paidAt ? \Illuminate\Support\Carbon::parse($paidAt) : now()->subDays(3),
        ]);
    }

    // ─────────────────────────────────────────────── D · the date range

    /**
     * A ranged statement is a statement of that period, and it still balances:
     * everything before the range becomes the opening balance, everything in it
     * is listed, and opening + billed − paid + refunded is the closing figure.
     */
    public function test_a_ranged_statement_opens_with_the_balance_brought_forward(): void
    {
        $old = $this->bill($this->customer, 800.0, 'GHS', now()->subDays(90)->toDateTimeString());
        $this->paid($old, 300.0, now()->subDays(80)->toDateTimeString());
        $recent = $this->bill($this->customer, 500.0, 'GHS', now()->subDays(5)->toDateTimeString());
        $this->paid($recent, 200.0, now()->subDays(2)->toDateTimeString());

        $statement = app(ImporterLedgerService::class)->forCustomer(
            $this->customer,
            200,
            now()->subDays(10),
            now(),
        );

        // Only the recent bill and its payment are in the period …
        $this->assertCount(2, $statement['rows']);
        $this->assertSame(1, collect($statement['rows'])->where('kind', 'bill')->count());

        // … and the account as it stood before the period is the opening line.
        $this->assertSame(500.0, round((float) $statement['totals']['GHS']['opening'], 2));
        $this->assertSame(500.0, round((float) $statement['totals']['GHS']['billed'], 2));
        $this->assertSame(200.0, round((float) $statement['totals']['GHS']['paid'], 2));

        // opening (800 − 300) + billed 500 − paid 200 = 800 owed at the end.
        $this->assertSame(800.0, round((float) $statement['totals']['GHS']['closing'], 2));
        $this->assertNotNull($statement['period']);
    }

    /** With no range every existing caller keeps the behaviour it had. */
    public function test_a_statement_without_a_range_is_the_whole_history(): void
    {
        $this->bill($this->customer, 800.0, 'GHS', now()->subDays(90)->toDateTimeString());

        $statement = app(ImporterLedgerService::class)->forCustomer($this->customer);

        $this->assertNull($statement['period']);
        $this->assertSame(800.0, round((float) $statement['totals']['GHS']['outstanding'], 2));
        $this->assertArrayNotHasKey('opening', $statement['totals']['GHS']);
    }

    /** The CSV a bank would be given carries the period and the opening line. */
    public function test_the_statement_file_says_which_period_it_covers(): void
    {
        $old = $this->bill($this->customer, 800.0, 'GHS', now()->subDays(90)->toDateTimeString());
        $this->paid($old, 300.0, now()->subDays(80)->toDateTimeString());
        $this->bill($this->customer, 500.0, 'GHS', now()->subDays(5)->toDateTimeString());

        $response = $this->asImporter()->get(route('customer.documents.statement.csv', [
            'from' => now()->subDays(10)->toDateString(),
            'to' => now()->toDateString(),
        ]));

        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Balance brought forward', $csv);
        $this->assertStringContainsString('Closing balance', $csv);
        $this->assertStringContainsString('Period', $csv);
    }

    public function test_the_receipts_sheet_lists_only_settled_payments_in_the_period(): void
    {
        $bill = $this->bill($this->customer, 900.0);
        $inside = $this->paid($bill, 400.0, now()->subDays(4)->toDateTimeString());
        $outside = $this->paid($bill, 250.0, now()->subDays(60)->toDateTimeString());
        $pending = $this->paid($bill, 100.0, now()->subDays(3)->toDateTimeString());
        $pending->update(['status' => 'pending']);

        $response = $this->asImporter()->get(route('customer.documents.receipts', [
            'from' => now()->subDays(10)->toDateString(),
            'to' => now()->toDateString(),
        ]));

        $response->assertOk();
        $body = $response->getContent();
        $this->assertStringContainsString($inside->reference, $body);
        $this->assertStringNotContainsString($outside->reference, $body);
        $this->assertStringNotContainsString($pending->reference, $body);
    }

    /** Reversed dates are put the right way round rather than refused. */
    public function test_reversed_dates_are_corrected_not_refused(): void
    {
        $bill = $this->bill($this->customer, 300.0, 'GHS', now()->subDays(5)->toDateTimeString());

        $response = $this->asImporter()->get(route('customer.documents.statement', [
            'to' => now()->subDays(20)->toDateString(),
            'from' => now()->toDateString(),
        ]));

        $response->assertOk();
        $this->assertStringContainsString((string) $bill->reference, $response->getContent());
    }

    public function test_the_records_page_shows_the_statement_and_the_receipts_of_this_phone(): void
    {
        $bill = $this->bill($this->customer, 700.0);
        $payment = $this->paid($bill, 700.0);

        // Another importer's cargo must never appear, whatever the session says.
        $strangerBill = $this->bill($this->otherImporter(), 5000.0);
        $this->paid($strangerBill, 5000.0);

        $this->asImporter()->get(route('customer.documents.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Documents')
            ->where('selected', $this->customer->id)
            ->where('receipts.0.reference', $payment->reference)
            ->where('statement.customer.customer_code', 'C-9001')
            ->has('companies', 1));
    }

    /**
     * The shipment papers — proof of delivery, delivery note, waybill — are
     * printed by the office and were reachable only by typing the address. The
     * owner's reorganisation (28 September 2026) put them on the documents page,
     * per shipment. This asserts the links AND the boundary: the other
     * importer's shipment is never named here, however the phone signed in.
     */
    public function test_the_documents_page_links_the_shipment_papers_of_this_phone_only(): void
    {
        $mine = $this->bill($this->customer, 700.0);
        $theirs = $this->bill($this->otherImporter(), 5000.0);

        $this->asImporter()->get(route('customer.documents.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Documents')
            ->has('shipments', 1)
            ->where('shipments.0.reference', (string) $mine->reference)
            ->where('shipments.0.pod_url', route('customer.documents.pod', $mine->id, false))
            ->where('shipments.0.delivery_note_url', route('customer.documents.delivery-note', $mine->id, false))
            ->where('shipments.0.waybill_url', route('customer.documents.waybill', $mine->id, false)));

        $this->assertNotSame((string) $mine->reference, (string) $theirs->reference);
    }

    /**
     * Those links have to work, not merely exist: the importer opens the
     * proof of delivery for their own shipment and sees it, and the same URL
     * with somebody else's shipment id is a 404.
     */
    public function test_the_linked_shipment_papers_open_for_the_importer_and_nobody_else(): void
    {
        $mine = $this->bill($this->customer, 700.0);
        $theirs = $this->bill($this->otherImporter(), 5000.0);

        foreach (['pod', 'delivery-note', 'waybill'] as $paper) {
            $this->asImporter()->get(route('customer.documents.'.$paper, $mine->id))->assertOk();
            $this->asImporter()->get(route('customer.documents.'.$paper, $theirs->id))->assertNotFound();
        }
    }

    /**
     * "Ask the office" is one door now. The report form lives on the page the
     * menu points at, so the package picker travels with it — and it may only
     * ever offer the packages of the phone that is signed in.
     */
    public function test_the_office_page_offers_only_this_importers_own_packages(): void
    {
        $stranger = $this->otherImporter();

        $mine = Package::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-260928-901',
            'courier_tracking_number' => '43522492999011',
            'shipping_mark' => 'LI(9001)',
            'description' => 'My carton',
            'current_status' => 'received_verified_china',
        ]);

        $notMine = Package::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'customer_id' => $stranger->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-260928-902',
            'courier_tracking_number' => '43522492999012',
            'shipping_mark' => 'SE(9002)',
            'description' => 'Someone else\'s carton',
            'current_status' => 'received_verified_china',
        ]);

        $this->asImporter()->get(route('customer.problems.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Problems')
            ->has('packages', 1)
            ->where('packages.0.internal_package_id', 'CGH-260928-901'));

        $this->assertNotSame($mine->id, $notMine->id);
    }

    public function test_another_importers_account_cannot_be_named_in_the_url(): void
    {
        $stranger = $this->otherImporter();

        $this->asImporter()->get(route('customer.documents.statement', ['customer_id' => $stranger->id]))
            ->assertNotFound();
    }

    // ─────────────────────────────────────────────── E · answers and the thread

    private function report(Customer $customer, string $subject = 'Carton arrived damaged'): CustomerProblemReport
    {
        return CustomerProblemReport::withoutGlobalScopes()->create([
            'company_id' => $customer->company_id,
            'customer_id' => $customer->id,
            'subject' => $subject,
            'message' => 'Two of the four cartons were crushed.',
            'status' => CustomerProblemReport::OPEN,
        ]);
    }

    /**
     * A person who works for the shipping company. Deliberately not the platform
     * owner: the owner's account is redirected out of the staff portal by
     * EnsureCompanyStaff, so a report answered by them would never be answered.
     */
    private function staff(string $role = 'company_admin'): User
    {
        return User::create([
            'company_id' => $this->company->id,
            'name' => 'Office '.$role,
            'email' => 'office.'.Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }

    public function test_the_office_answers_a_report_and_the_importer_sees_the_thread(): void
    {
        $report = $this->report($this->customer);

        $this->actingAs($this->staff())
            ->post(route('staff.problems.reply', $report->id), ['body' => 'We are sending a replacement carton this week.'])
            ->assertRedirect();

        $report->refresh();
        $this->assertSame(CustomerProblemReport::ANSWERED, $report->status);
        $this->assertNotNull($report->answered_at);
        $this->assertSame(1, CustomerProblemReply::where('report_id', $report->id)->count());

        // The importer's page carries the whole conversation, opening message first.
        $this->asImporter()->get(route('customer.problems.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Problems')
            ->where('reports.0.status', CustomerProblemReport::ANSWERED)
            ->has('reports.0.thread', 2)
            ->where('reports.0.thread.0.from', 'customer')
            ->where('reports.0.thread.1.from', 'staff')
            ->where('reports.0.thread.1.body', 'We are sending a replacement carton this week.'));
    }

    public function test_answering_tells_the_importer_through_the_notification_service(): void
    {
        $report = $this->report($this->customer);

        $this->actingAs($this->staff())
            ->post(route('staff.problems.reply', $report->id), ['body' => 'Refund approved, it leaves on Friday.'])
            ->assertRedirect();

        $notification = Notification::withoutGlobalScopes()
            ->where('customer_id', $this->customer->id)
            ->where('event_type', 'problem_reply')
            ->first();

        $this->assertNotNull($notification, 'an answer must reach the importer, not only the screen');
        $this->assertStringContainsString($report->subject, (string) $notification->rendered_message);
    }

    public function test_an_importer_reply_reopens_a_report_the_office_closed(): void
    {
        $report = $this->report($this->customer);
        $report->forceFill(['status' => CustomerProblemReport::CLOSED, 'resolved_at' => now(), 'answered_at' => now()])->save();

        $this->asImporter()
            ->post(route('customer.problems.reply', $report->id), ['body' => 'It is still not right — the third carton is missing.'])
            ->assertRedirect();

        $report->refresh();
        $this->assertSame(CustomerProblemReport::OPEN, $report->status);
        $this->assertNull($report->answered_at);
        $this->assertSame(1, CustomerProblemReply::where('report_id', $report->id)->where('author_type', 'customer')->count());
    }

    public function test_an_importer_can_close_their_own_report(): void
    {
        $report = $this->report($this->customer);

        $this->asImporter()->post(route('customer.problems.close', $report->id))->assertRedirect();

        $this->assertSame(CustomerProblemReport::CLOSED, $report->fresh()->status);
    }

    public function test_a_report_belonging_to_another_importer_cannot_be_answered(): void
    {
        $strangerReport = $this->report($this->otherImporter(), 'Not mine');

        $this->asImporter()->post(route('customer.problems.reply', $strangerReport->id), ['body' => 'hello'])
            ->assertNotFound();
        $this->asImporter()->post(route('customer.problems.close', $strangerReport->id))->assertNotFound();

        $this->assertSame(0, CustomerProblemReply::where('report_id', $strangerReport->id)->count());
    }

    public function test_the_office_queue_shows_this_companys_reports_and_nothing_else(): void
    {
        $mine = $this->report($this->customer, 'Damaged carton');

        $otherCompany = Company::withoutGlobalScopes()->create([
            'name' => 'Rival Cargo',
            'slug' => 'rival-cargo',
            'status' => 'active',
            'plan' => 'pilot',
            'timezone' => 'Africa/Accra',
        ]);
        $theirCustomer = Customer::withoutGlobalScopes()->create([
            'company_id' => $otherCompany->id,
            'customer_code' => 'R-1',
            'name' => 'Rival Importer',
            'phone' => '233244550099',
            'is_active' => true,
            'communication_consent' => true,
        ]);
        CustomerProblemReport::withoutGlobalScopes()->create([
            'company_id' => $otherCompany->id,
            'customer_id' => $theirCustomer->id,
            'subject' => 'Rival problem',
            'message' => 'Not ours to read.',
            'status' => CustomerProblemReport::OPEN,
        ]);

        $this->actingAs($this->staff())->get(route('staff.problems.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Problems/Index')
            ->where('reports.total', 1)
            ->where('reports.data.0.subject', $mine->subject));
    }

    public function test_a_report_can_be_closed_without_a_message_from_the_queue(): void
    {
        $report = $this->report($this->customer);

        $this->actingAs($this->staff())
            ->post(route('staff.problems.close', $report->id), ['resolution_note' => 'Delivered and signed for.'])
            ->assertRedirect();

        $report->refresh();
        $this->assertSame(CustomerProblemReport::CLOSED, $report->status);
        $this->assertSame('Delivered and signed for.', $report->resolution_note);
    }

    // ─────────────────────────────────────────────── F · how we reach them

    public function test_an_importers_chosen_channels_win_for_their_kind_of_event(): void
    {
        $service = app(CustomerNotificationService::class);

        $this->customer->forceFill([
            'preferred_channels' => ['sms'],
            'notification_preferences' => ['bills_payments' => ['app']],
        ])->save();

        // The bill event follows the importer's own choice …
        $this->assertSame(['app'], $service->channelsFor($this->customer, 'payment_bill'));
        // … while everything they have not chosen keeps the office's setting.
        $this->assertSame(['sms'], $service->channelsFor($this->customer, 'batch_status_update'));
    }

    public function test_a_stage_with_its_own_rule_is_never_overridden_by_a_preference(): void
    {
        $service = app(CustomerNotificationService::class);

        $this->customer->forceFill([
            'notification_preferences' => ['package_updates' => ['app']],
        ])->save();

        // Customs clearing passes its own channel list in (an owner rule): the
        // importer's preference must not add a text message to a quiet stage.
        $this->assertSame(
            ['app'],
            $service->channelsFor($this->customer, 'customs_duty_paid', ['channels' => ['app']]),
        );
        $this->assertSame(['sms'], $service->channelsFor($this->customer, 'customs_ready_for_collection', ['channels' => ['sms']]));
    }

    public function test_an_importer_cannot_choose_a_channel_the_office_never_allowed(): void
    {
        $service = app(CustomerNotificationService::class);

        $this->customer->forceFill([
            'preferred_channels' => ['sms'],
            'notification_preferences' => ['package_updates' => ['email']],
        ])->save();

        $this->assertSame(['sms'], $service->channelsFor($this->customer, 'batch_status_update'));
    }

    public function test_saving_preferences_ignores_unknown_groups_and_channels(): void
    {
        $this->asImporter()->post(route('customer.preferences.notifications'), [
            'preferences' => [
                'package_updates' => ['app', 'email'],
                'not_a_group' => ['sms'],
            ],
        ])->assertRedirect();

        $saved = $this->customer->fresh()->notification_preferences;

        $this->assertSame(['package_updates' => ['app']], $saved);
    }

    public function test_clearing_every_choice_leaves_the_office_deciding_again(): void
    {
        $this->customer->forceFill(['notification_preferences' => ['package_updates' => ['app']]])->save();

        $this->asImporter()->post(route('customer.preferences.notifications'), [
            'preferences' => ['package_updates' => []],
        ])->assertRedirect();

        $this->assertNull($this->customer->fresh()->notification_preferences);
    }

    public function test_the_problems_page_offers_the_choices_and_says_what_the_office_does_now(): void
    {
        $this->customer->forceFill(['preferred_channels' => ['sms']])->save();

        $this->asImporter()->get(route('customer.problems.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Problems')
            ->has('notification_preferences.groups', 4)
            ->where('notification_preferences.office_channels', ['sms'])
            ->where('notification_preferences.chosen', []));
    }

    // ─────────────────────────────────────────────── G · what it will cost to land

    public function test_the_estimate_uses_the_companys_own_published_rates(): void
    {
        $this->company->forceFill([
            'usd_rate_per_cbm' => 120.0,
            'ghs_per_usd' => 12.5,
            'settings' => array_merge((array) $this->company->settings, [
                'estimate' => [
                    'air_rate_per_kg_usd' => 6.5,
                    'duty' => ['import_duty' => 20.0, 'vat' => 15.0],
                    'updated_at' => now()->toIso8601String(),
                ],
            ]),
        ])->save();

        $estimate = app(LandedCostService::class)->estimate(
            $this->company->fresh(), 'sea', 2.0, 1500.0, 5000.0, 'GHS',
        );

        // Sea is priced per CBM, exactly as this company's bills are.
        $this->assertSame(240.0, $estimate['freight']['usd']);
        $this->assertSame(3000.0, $estimate['freight']['ghs']);
        // 2 CBM at the sea divisor is 2000 kg, which beats the 1500 kg actual.
        $this->assertSame(2000.0, $estimate['chargeable_kg']);
        $this->assertSame('volume', $estimate['charged_by']);
        // Duty is a percentage of goods + freight, in cedis:
        // goods GHS 5,000 → US$400, plus US$240 freight = US$640 CIF = GHS 8,000.
        $this->assertSame(8000.0, $estimate['cif_ghs']);
        $this->assertSame(1600.0, $estimate['duty_lines']['import_duty']['amount']);
        $this->assertSame(1200.0, $estimate['duty_lines']['vat']['amount']);
        // GHS 3,000 freight + GHS 2,800 duty.
        $this->assertSame(5800.0, $estimate['landing_ghs']);
    }

    public function test_air_freight_uses_the_chargeable_weight_not_the_volume(): void
    {
        $this->company->forceFill([
            'ghs_per_usd' => 13.0,
            'settings' => array_merge((array) $this->company->settings, [
                'estimate' => ['air_rate_per_kg_usd' => 6.0, 'duty' => [], 'updated_at' => now()->toIso8601String()],
            ]),
        ])->save();

        $estimate = app(LandedCostService::class)->estimate($this->company->fresh(), 'air', 0.5, 200.0, 0.0);

        // 0.5 CBM at the air divisor (167) is 83.5 kg, so the 200 kg actual wins.
        $this->assertSame(200.0, $estimate['chargeable_kg']);
        $this->assertSame('weight', $estimate['charged_by']);
        $this->assertSame(1200.0, $estimate['freight']['usd']);
        $this->assertSame(15600.0, $estimate['freight']['ghs']);
    }

    /**
     * The rule the owner set for this feature: we invent no number. A rate the
     * office has not published is named as missing, and the total stays blank.
     */
    public function test_a_rate_that_was_never_published_is_named_rather_than_guessed(): void
    {
        $this->company->forceFill([
            'usd_rate_per_cbm' => null,
            'ghs_per_usd' => null,
            'settings' => array_merge((array) $this->company->settings, [
                'estimate' => ['air_rate_per_kg_usd' => null, 'duty' => [], 'updated_at' => null],
            ]),
        ])->save();

        $estimate = app(LandedCostService::class)->estimate($this->company->fresh(), 'sea', 1.0, 100.0, 1000.0);

        $this->assertNull($estimate['freight']['usd']);
        $this->assertNull($estimate['freight']['ghs']);
        $this->assertNull($estimate['landing_ghs']);
        $this->assertContains('sea_rate', $estimate['missing']);
        $this->assertContains('cedi_rate', $estimate['missing']);
        $this->assertContains('duty_rates', $estimate['missing']);
    }

    public function test_the_estimate_page_offers_the_published_rates_to_the_importer(): void
    {
        $this->company->forceFill([
            'usd_rate_per_cbm' => 120.0,
            'ghs_per_usd' => 12.5,
        ])->save();

        $this->asImporter()->get(route('customer.estimates.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Customer/Estimates')
            ->where('companies.0.rates.sea_rate_per_cbm_usd', fn ($value) => (float) $value === 120.0)
            ->where('companies.0.rates.cedis_per_usd', fn ($value) => (float) $value === 12.5)
            ->has('companies.0.duty_lines', 6)
            ->has('companies.0.divisors', 2));
    }

    public function test_the_printable_estimate_carries_the_numbers_from_the_screen(): void
    {
        $this->company->forceFill(['usd_rate_per_cbm' => 120.0, 'ghs_per_usd' => 12.5])->save();

        $response = $this->asImporter()->get(route('customer.documents.estimate', [
            'method' => 'sea', 'cbm' => 2, 'weight' => 500, 'value' => 4000, 'currency' => 'GHS',
        ]));

        $response->assertOk();
        $body = $response->getContent();
        $this->assertStringContainsString('What this will cost to land', $body);
        // 2 CBM × US$120 = US$240 freight, at 12.5 that is GHS 3,000.
        $this->assertStringContainsString('3,000.00', $body);
    }

    // ─────────────────────────────────────────────── H · the supplier card

    public function test_the_supplier_card_carries_the_mark_the_address_and_the_phone(): void
    {
        $this->company->forceFill([
            'china_warehouse_address' => "Room 402, Baiyun District\nGuangzhou, Guangdong, China",
            'china_warehouse_contact' => '+86 138 0000 0000',
            'warehouse_receiver_prefix' => 'LI',
            'support_phone' => '+233 30 200 4411',
        ])->save();

        $this->customer->forceFill(['shipping_mark' => 'LI(9001)'])->save();

        $response = $this->asImporter()->get(route('customer.documents.supplier-card'));

        $response->assertOk();
        $body = $response->getContent();
        $this->assertStringContainsString('LI(9001)', $body);
        $this->assertStringContainsString('Baiyun District', $body);
        $this->assertStringContainsString('+233 30 200 4411', $body);
    }

    public function test_the_paperwork_is_never_served_to_an_unsigned_visitor(): void
    {
        foreach ([
            route('customer.documents.index'),
            route('customer.documents.supplier-card'),
            route('customer.documents.estimate'),
            route('customer.problems.index'),
            route('customer.estimates.index'),
        ] as $url) {
            $this->get($url)->assertRedirect();
        }
    }
}
