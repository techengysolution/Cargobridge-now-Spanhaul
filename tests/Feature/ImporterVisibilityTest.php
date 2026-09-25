<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PortalAssistant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "I just verified that item in the warehouse account but it doesn't show in the
 * customer's account." — the owner, holding a carton that had just been received.
 *
 * Two separate promises are asserted here.
 *
 * The first is a data promise: cargo the desk cannot match to a registration is
 * saved as *unidentified*, and an unidentified package belongs to no importer —
 * so it can never appear in anyone's portal, however many times the customer
 * refreshes. The desk has to be able to say whose carton it is, at the moment of
 * receipt, and the moment it does, the cargo is theirs: matched, verified, visible
 * and notified.
 *
 * The second is an answer promise: the portal's assistant used to answer real
 * questions with a greeting, because the only intelligence behind it was an
 * external model that ships switched off. A question carrying a tracking number
 * now gets that carton's actual receipt and status, from the database.
 */
class ImporterVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected User $china;

    protected Warehouse $warehouse;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@techengysolutions.com')->firstOrFail();
        $company = $admin->company;

        $this->warehouse = Warehouse::where('code', 'CAN-01')->firstOrFail();

        $this->china = User::create([
            'company_id' => $company->id, 'name' => 'China Desk', 'email' => 'china-verify@techengysolutions.com',
            'phone' => '+86 20 0000 0001', 'role' => 'china_warehouse', 'is_active' => true,
            'email_verified_at' => now(), 'password' => bcrypt('ChangeMe!2026'),
        ]);

        $this->customer = Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-9001',
            'shipping_mark' => 'GT(VISIBILITY-9001)',
            'name' => 'Visibility Importer',
            'phone' => '233201110099',
            'is_active' => true,
            'preferred_channels' => ['sms'],
            'communication_consent' => true,
        ]);
    }

    private function receiveUnmatched(?int $customerId, string $tracking = '131147069470')
    {
        return $this->actingAs($this->china)->post(route('receive.unidentified'), array_filter([
            'courier_tracking_number' => $tracking,
            'warehouse_id' => $this->warehouse->id,
            'warehouse_location' => 'UNK-01',
            'received_quantity' => 1,
            'description' => 'Sealed brown carton',
            'customer_id' => $customerId,
        ], fn ($v) => $v !== null));
    }

    public function test_an_unmatched_carton_belongs_to_nobody_until_the_desk_names_the_importer(): void
    {
        // No importer named: exactly the old behaviour, and it is honest — the
        // carton waits in the exceptions queue.
        $this->receiveUnmatched(null);

        $orphan = Package::where('courier_tracking_number', '131147069470')->firstOrFail();
        $this->assertNull($orphan->customer_id, 'an unknown carton must not be claimed by anyone');
        $this->assertSame('unidentified_package', $orphan->current_status);
        $this->assertSame(0, Notification::where('package_id', $orphan->id)->count(), 'nobody to notify yet');
    }

    public function test_naming_the_importer_at_receipt_makes_the_carton_theirs_immediately(): void
    {
        $this->receiveUnmatched($this->customer->id)->assertRedirect(route('receive.index'));

        $package = Package::where('courier_tracking_number', '131147069470')->firstOrFail();

        $this->assertSame($this->customer->id, $package->customer_id);
        $this->assertSame('received_verified_china', $package->current_status);
        $this->assertNotNull($package->received_at, 'a received carton carries its receipt time');

        // "Items must always tell it real update in the customer interface":
        // the receipt is queued to the importer as it is for any matched carton.
        $this->assertGreaterThan(0, Notification::where('package_id', $package->id)->count(),
            'the importer must be told about the cargo received in their name');
    }

    public function test_a_carton_matched_at_receipt_appears_in_that_importers_portal(): void
    {
        $this->receiveUnmatched($this->customer->id);
        $package = Package::where('courier_tracking_number', '131147069470')->firstOrFail();

        $this->withSession(['customer_phone_digits' => '233201110099'])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertInertia(function ($page) use ($package) {
                $ids = collect($page->toArray()['props']['packages'] ?? [])->pluck('id');
                $this->assertTrue($ids->contains($package->id),
                    'the carton the desk just verified in the importer\'s name is missing from their portal');
            });
    }

    public function test_the_desk_cannot_match_a_carton_to_another_companys_importer(): void
    {
        $otherCompany = Company::create([
            'name' => 'Other Freight', 'slug' => 'other-freight', 'is_active' => true, 'brand_color' => '#16324F',
        ]);
        $foreign = Customer::create([
            'company_id' => $otherCompany->id, 'customer_code' => 'C-0001', 'name' => 'Foreign Importer',
            'phone' => '233201110111', 'is_active' => true,
        ]);

        $this->actingAs($this->china)
            ->post(route('receive.unidentified'), [
                'courier_tracking_number' => '999888777666',
                'warehouse_id' => $this->warehouse->id,
                'warehouse_location' => 'UNK-01',
                'customer_id' => $foreign->id,
            ])
            ->assertSessionHasErrors('customer_id');

        $this->assertNull(Package::where('courier_tracking_number', '999888777666')->first());
    }

    public function test_the_receive_screen_offers_the_importers_to_match_against(): void
    {
        $this->actingAs($this->china)->get(route('receive.index'))
            ->assertOk()
            ->assertInertia(function ($page) {
                $importers = collect($page->toArray()['props']['importers'] ?? []);
                $this->assertTrue($importers->contains(fn ($i) => $i['id'] === $this->customer->id),
                    'the desk cannot name an importer it cannot see');
                $this->assertNotNull($importers->firstWhere('id', $this->customer->id)['shipping_mark'],
                    'the mark is what is printed on the carton the desk is holding');
            });
    }

    // ── the assistant answers real questions ───────────────────────────────

    public function test_a_question_carrying_a_tracking_number_is_answered_with_that_cartons_facts(): void
    {
        $package = Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'internal_package_id' => 'CGH-260925-900',
            'courier_tracking_number' => '9823019410490',
            'current_status' => 'received_verified_china',
            'received_at' => now()->subDay(),
            'secure_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $answer = app(PortalAssistant::class)->answer(
            [$this->customer->id], $this->customer, $this->customer->company,
            '9823019410490 have you received this item'
        );

        $this->assertNotNull($answer, 'a question about one carton must not fall through to a greeting');
        $this->assertStringContainsString('Yes', $answer);
        $this->assertStringContainsString('CGH-260925-900', $answer);
        $this->assertStringContainsString($package->received_at->translatedFormat('j M Y'), $answer);
    }

    public function test_an_unknown_number_is_answered_honestly_and_actionably(): void
    {
        $answer = app(PortalAssistant::class)->answer(
            [$this->customer->id], $this->customer, $this->customer->company,
            '131147069470 have you received this item'
        );

        $this->assertNotNull($answer);
        $this->assertStringContainsString('131147069470', $answer);
        $this->assertStringContainsString('cannot find', $answer);
        // and it must not pretend the carton is theirs
        $this->assertStringNotContainsString('Yes', $answer);
    }

    public function test_the_assistant_speaks_the_language_of_the_reader(): void
    {
        app()->setLocale('zh');

        $answer = app(PortalAssistant::class)->answer(
            [$this->customer->id], $this->customer, $this->customer->company, '我的包裹在哪里'
        );

        $this->assertNotNull($answer);
        $this->assertMatchesRegularExpression('/[\x{4e00}-\x{9fff}]/u', $answer,
            'a Chinese reader must not be answered in English');

        app()->setLocale('en');
    }

    public function test_money_questions_are_answered_from_the_ledger(): void
    {
        Consolidation::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'reference' => 'CONS-VIS-001',
            'status' => 'confirmed',
            'currency' => 'GHS',
            'charge_amount' => 500,
            'amount_paid' => 200,
            'confirmed_at' => now(),
        ]);

        $answer = app(PortalAssistant::class)->answer(
            [$this->customer->id], $this->customer, $this->customer->company, 'how much do I owe'
        );

        $this->assertNotNull($answer);
        $this->assertStringContainsString('300.00', $answer, 'outstanding is billed less paid');
    }

    public function test_the_endpoint_answers_from_the_records_when_the_provider_is_unreachable(): void
    {
        /* What the live host actually does: AI_ENABLED is on, the provider call
           times out, and the endpoint used to answer 500 — the browser then fell
           back to a greeting. The customer's records still answer. */
        config([
            'ai.enabled' => true,
            'ai.provider' => 'gemini',
            'ai.api_key' => 'test-key-that-will-not-reach-anywhere',
            'ai.model' => 'model-that-does-not-exist',
        ]);

        Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'internal_package_id' => 'CGH-260925-902',
            'courier_tracking_number' => '444555666777',
            'current_status' => 'received_verified_china',
            'received_at' => now(),
            'secure_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'generativelanguage.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['error' => ['message' => 'unavailable']], 503),
        ]);

        $this->withSession(['customer_phone_digits' => '233201110099'])
            ->postJson(route('customer.chat'), ['question' => '444555666777 have you received it'])
            ->assertOk()
            ->assertJson(fn ($json) => $json
                ->where('answer', fn ($answer) => is_string($answer) && str_contains($answer, 'CGH-260925-902'))
                ->etc());
    }

    public function test_the_model_cannot_overrule_the_records_about_a_customer_carton(): void
    {
        /* Live, the model was asked about one carton and described a different
           one — confidently. A question with a reference in it is answered from
           the database, even when a model is available and volunteering. */
        config(['ai.enabled' => true, 'ai.provider' => 'gemini', 'ai.api_key' => 'key', 'ai.model' => 'any']);

        Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'internal_package_id' => 'CGH-260925-903',
            'courier_tracking_number' => '111222333444',
            'current_status' => 'received_verified_china',
            'received_at' => now(),
            'secure_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'generativelanguage.googleapis.com/*' => \Illuminate\Support\Facades\Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Yes! Your carton is CGH-999999-999, delivered last week.']]]]],
            ], 200),
        ]);

        $this->withSession(['customer_phone_digits' => '233201110099'])
            ->postJson(route('customer.chat'), ['question' => '555444333222 have you received it'])
            ->assertOk()
            ->assertJsonPath('provider', 'records')
            ->assertJson(fn ($json) => $json
                ->where('answer', fn ($a) => is_string($a) && str_contains($a, '555444333222') && str_contains($a, 'cannot find'))
                ->etc());
    }

    public function test_the_chat_endpoint_answers_even_with_the_model_switched_off(): void
    {
        config(['ai.enabled' => false]);

        Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'internal_package_id' => 'CGH-260925-901',
            'courier_tracking_number' => '555666777888',
            'current_status' => 'in_transit',
            'secure_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $this->withSession(['customer_phone_digits' => '233201110099'])
            ->postJson(route('customer.chat'), ['question' => '555666777888 where is it'])
            ->assertOk()
            ->assertJsonPath('ai_enabled', false)
            ->assertJson(fn ($json) => $json
                ->where('answer', fn ($answer) => is_string($answer) && str_contains($answer, 'CGH-260925-901'))
                ->etc());
    }
}
