<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The page reader — a photograph of a packing list, rendered as rows.
 *
 * The owner, 29 September 2026: *"When I use take photo instead during
 * scanning, I will take a photo of a packing list and then I use the ai to
 * analyze the photo of that note book and then give me a proper rendering of
 * the packing list."*
 *
 * The model is faked in every test below, because what is being tested is not
 * whether a model can read handwriting — it is what this system DOES with what
 * comes back. The three ways a reader loses the desk's trust are each pinned
 * here: inventing a number, reading a house number as a courier number, and
 * returning an empty table that looks like a blank page when the photograph was
 * simply not a list.
 */
class NoteParseTest extends TestCase
{
    use RefreshDatabase;

    protected User $staff;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->customer = Customer::firstOrFail();

        // The receiving desk: the role that photographs pages at the warehouse.
        $this->staff = User::create([
            'company_id' => $this->customer->company_id,
            'name' => 'Receiving Desk',
            'email' => 'desk.'.Str::random(6).'@carrier.test',
            'password' => bcrypt('password'),
            'role' => 'china_warehouse',
            'email_verified_at' => now(),
        ]);

        config(['ai.enabled' => true, 'ai.api_key' => 'test-key']);
    }

    /** The model's reply, in the shape the prompt asks for. */
    private function fakePage(array $page, string $model = 'gemini-3.5-flash-lite'): void
    {
        Http::fake([
            '*generateContent*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode($page, JSON_UNESCAPED_UNICODE)]]],
                ]],
            ]),
        ]);
    }

    /** Send a photograph, as the receive screen does. Named to avoid Laravel's
        own TestCase::post(), which this file would otherwise have made private. */
    private function photograph(array $payload = [])
    {
        return $this->actingAs($this->staff)->postJson(route('receive.note-parse'), array_merge([
            'image' => 'data:image/jpeg;base64,'.base64_encode('not-a-real-photograph'),
        ], $payload));
    }

    // ── the reading ───────────────────────────────────────────────────────

    public function test_a_photographed_page_is_rendered_as_rows(): void
    {
        $mark = $this->customer->currentShippingMark($this->staff->company);

        $this->fakePage([
            'page' => 'Handwritten page, four lines, one importer mark.',
            'rows' => [
                ['mark' => $mark, 'tracking' => 'JT0017898832423', 'description' => 'Shoes, 2 cartons', 'cartons' => 2, 'weight_kg' => 18.5, 'note' => 'Adams JT0017898832423 2ctn 18.5kg'],
                ['mark' => $mark, 'tracking' => 'YT893472501CN', 'description' => 'Phone cases', 'cartons' => 1, 'weight_kg' => 3, 'note' => 'YT893472501CN phone cases'],
                ['mark' => '', 'tracking' => '773429255526095', 'description' => '', 'cartons' => 0, 'weight_kg' => 0, 'note' => '773429255526095'],
            ],
            'unread' => ['a line crossed out at the bottom'],
        ]);

        $response = $this->photograph()->assertOk();

        $response->assertJsonPath('source', 'photo');
        $response->assertJsonPath('page.kind', 'Handwritten page, four lines, one importer mark.');
        $response->assertJsonPath('summary.total', 3);
        $response->assertJsonPath('summary.high_confidence', 2);
        $response->assertJsonPath('summary.with_customer', 2);
        $response->assertJsonPath('unread_lines', ['a line crossed out at the bottom']);

        $rows = $response->json('rows');

        // The page's own columns are kept — that is what "a proper rendering"
        // means: the goods, the cartons and the weight a page carries.
        $this->assertSame('Shoes, 2 cartons', $rows[0]['description']);
        $this->assertSame(2, $rows[0]['cartons']);
        $this->assertSame(18.5, $rows[0]['weight_kg']);
        $this->assertSame('Adams JT0017898832423 2ctn 18.5kg', $rows[0]['original_line']);

        // The mark was matched against the importer's own marks: the same
        // judgement the paste path applies, so the table means one thing.
        $this->assertSame($this->customer->id, $rows[0]['suggested_customer']['id']);
        $this->assertTrue($rows[0]['is_valid_tracking']);

        /* A page with no mark on that line is still a row — and it is scored by
           the SAME rule the paste path uses, not by a rule of the page reader's
           own: a valid courier number with no mark and no importer match is
           "medium" (2 for the number, 1 for a short clean line), which is why
           the desk sees it as worth checking rather than as a number read
           badly. If this ever disagrees with the paste table, the two readers
           have drifted apart — which is the thing this test exists to catch. */
        $this->assertNull($rows[2]['mark']);
        $this->assertNull($rows[2]['suggested_customer']);
        $this->assertSame('medium', $rows[2]['confidence']);
    }

    public function test_a_number_written_with_a_space_in_it_is_still_the_number(): void
    {
        $this->fakePage([
            'page' => 'Ink is faint; digits are spaced out.',
            'rows' => [
                ['mark' => '', 'tracking' => 'JT001 7898832423', 'description' => '', 'cartons' => 0, 'weight_kg' => 0, 'note' => 'JT001 7898832423'],
            ],
        ]);

        $rows = $this->photograph()->assertOk()->json('rows');

        $this->assertSame('JT0017898832423', $rows[0]['tracking'], 'a space read off a page must not make a number unusable');
    }

    public function test_a_number_already_on_file_is_marked_as_existing(): void
    {
        /* The number is taken from the records themselves: the point is that a
           page photographed with a carton already at the warehouse says so,
           whatever the company's real numbers happen to be. */
        $onFile = Package::where('company_id', $this->customer->company_id)
            ->whereNotNull('courier_tracking_number')
            ->firstOrFail();

        $this->fakePage([
            'page' => 'Two lines, one already received.',
            'rows' => [
                ['mark' => '', 'tracking' => $onFile->courier_tracking_number, 'description' => '', 'cartons' => 1, 'weight_kg' => 0, 'note' => $onFile->courier_tracking_number],
                ['mark' => '', 'tracking' => 'JT0099999999999', 'description' => '', 'cartons' => 1, 'weight_kg' => 0, 'note' => 'JT0099999999999'],
            ],
        ]);

        $response = $this->photograph()->assertOk();

        $response->assertJsonPath('summary.already_exists', 1);
        $this->assertTrue($response->json('rows')[0]['already_exists']);
        $this->assertSame($onFile->current_status, $response->json('rows')[0]['existing_status']);
        $this->assertFalse($response->json('rows')[1]['already_exists']);
    }

    // ── the three ways a reader loses the desk's trust ────────────────────

    public function test_a_line_with_no_number_is_reported_unread_never_invented(): void
    {
        $this->fakePage([
            'page' => 'One line is smudged.',
            'rows' => [
                ['mark' => 'C-0042', 'tracking' => '', 'description' => 'Blanket', 'cartons' => 1, 'weight_kg' => 4, 'note' => 'C-0042        [smudged]'],
                ['mark' => '', 'tracking' => 'YT893472501CN', 'description' => '', 'cartons' => 1, 'weight_kg' => 0, 'note' => 'YT893472501CN'],
            ],
            'unread' => [],
        ]);

        $response = $this->photograph()->assertOk();

        $response->assertJsonPath('summary.total', 1);
        $this->assertContains('C-0042        [smudged]', $response->json('unread_lines'),
            'the unreadable line must be handed back by name');
        $this->assertCount(1, $response->json('rows'), 'no row may be invented for a line with no number');
    }

    public function test_the_same_number_twice_on_one_page_is_one_carton_and_says_so(): void
    {
        $this->fakePage([
            'page' => 'Number repeated in the margin.',
            'rows' => [
                ['mark' => '', 'tracking' => 'YT893472501CN', 'description' => '', 'cartons' => 1, 'weight_kg' => 0, 'note' => 'YT893472501CN'],
                ['mark' => '', 'tracking' => 'yt893472501cn', 'description' => '', 'cartons' => 1, 'weight_kg' => 0, 'note' => 'again: yt893472501cn'],
            ],
        ]);

        $response = $this->photograph()->assertOk();

        $response->assertJsonPath('summary.total', 1);
        $this->assertStringContainsString('listed twice', implode(' ', $response->json('unread_lines')));
    }

    public function test_a_photograph_that_is_not_a_list_says_so_plainly(): void
    {
        $this->fakePage(['page' => 'not a list', 'rows' => [], 'unread' => []]);

        $response = $this->photograph()->assertOk();

        $response->assertJsonPath('source', 'photo');
        $response->assertJsonPath('summary.total', 0);
        $this->assertStringContainsString('Nothing on that photograph looked like a packing list',
            (string) $response->json('page.note'));
    }

    public function test_an_answer_that_is_not_json_is_refused_rather_than_guessed_at(): void
    {
        Http::fake([
            '*generateContent*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'I am sorry, I could not read this photograph clearly.']]]]],
            ]),
        ]);

        $response = $this->photograph()->assertOk();

        $this->assertSame(0, $response->json('summary.total'));
        $this->assertStringContainsString('Nothing on that photograph', (string) $response->json('page.note'));
    }

    public function test_a_house_number_is_not_read_as_a_courier_number(): void
    {
        /* The page has a house number (PL-0001) and a courier number. The rule
           the reader applies is the one every door in the system uses — and the
           rendering must reflect it rather than trusting the model's column. */
        $this->fakePage([
            'page' => 'A house number in the first column.',
            'rows' => [
                ['mark' => '', 'tracking' => 'PL-0001', 'description' => 'House number, not a waybill', 'cartons' => 1, 'weight_kg' => 2, 'note' => 'PL-0001  YT893472501CN'],
            ],
        ]);

        $rows = $this->photograph()->assertOk()->json('rows');

        $this->assertSame('PL-0001', $rows[0]['tracking'], 'the row is shown as read…');
        $this->assertFalse($rows[0]['is_valid_tracking'], '…and marked as not a courier number, for the desk to see');
    }

    // ── the door itself ───────────────────────────────────────────────────

    public function test_the_door_is_closed_when_ai_is_off_and_says_what_to_do(): void
    {
        config(['ai.enabled' => false]);

        $response = $this->photograph()->assertStatus(400);

        $this->assertStringContainsString('paste the list instead', strtolower((string) $response->json('message')));
        $this->assertFalse($response->json('ai_enabled'));
    }

    public function test_a_model_that_does_not_answer_is_reported_not_hidden(): void
    {
        Http::fake(['*generateContent*' => Http::response('', 503)]);

        $this->photograph()->assertStatus(502)->assertJsonPath('error', 'The page reader did not answer');
    }

    public function test_the_photograph_is_required(): void
    {
        $this->actingAs($this->staff)
            ->postJson(route('receive.note-parse'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('image');
    }

    public function test_the_fallback_models_are_tried_when_the_first_one_is_retired(): void
    {
        $calls = [];
        Http::fake(function ($request) use (&$calls) {
            $calls[] = $request->url();

            // The first model answers 404, the way a retired model does.
            if (str_contains($request->url(), 'gemini-3.5-flash-lite')) {
                return Http::response(['error' => ['status' => 'NOT_FOUND']], 404);
            }

            return Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'page' => 'page',
                    'rows' => [['mark' => '', 'tracking' => 'YT893472501CN', 'description' => '', 'cartons' => 1, 'weight_kg' => 0, 'note' => 'YT893472501CN']],
                    'unread' => [],
                ])]]]]],
            ]);
        });

        $response = $this->photograph()->assertOk();

        $response->assertJsonPath('summary.total', 1);
        $this->assertGreaterThan(1, count($calls), 'a retired model must fall through to the next one');
        $this->assertNotSame('gemini-3.5-flash-lite', $response->json('model'));
    }

    public function test_only_this_companys_importers_are_matched(): void
    {
        $other = \App\Models\Company::create([
            'name' => 'Second Carrier', 'slug' => 'second-'.Str::random(4),
            'contact_name' => 'S', 'contact_email' => 's@carrier.test', 'contact_phone' => '+233 20 000 2222',
            'status' => 'active', 'plan' => 'pilot', 'staff_limit' => 5, 'activated_at' => now(),
        ]);
        Customer::create([
            'company_id' => $other->id, 'customer_code' => 'C-7777', 'name' => 'Foreign Importer',
            'phone' => '+233 20 000 7777', 'location' => 'Accra', 'is_active' => true,
        ]);

        $this->fakePage([
            'page' => 'A mark belonging to another company.',
            'rows' => [
                ['mark' => 'C-7777', 'tracking' => 'YT893472501CN', 'description' => '', 'cartons' => 1, 'weight_kg' => 0, 'note' => 'C-7777 YT893472501CN'],
            ],
        ]);

        $response = $this->photograph()->assertOk();

        $this->assertNull($response->json('rows')[0]['suggested_customer'],
            'a mark from another company must never be suggested to this desk');
    }
}
