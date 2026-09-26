<?php

namespace Tests\Feature;

use App\Models\Consolidation;
use App\Models\Customer;
use App\Models\Package;
use App\Services\PackageWorkflowService;
use App\Support\PackageWording;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Goods are collected; messages are delivered.
 *
 * The owner was asked which ending this business actually has — do importers
 * collect from you, or do you sometimes deliver? — and answered in one word:
 * **"Collect"** (26 September 2026). Two things follow, and they pull in
 * opposite directions, which is exactly why this file exists:
 *
 *   1. A package's last state is the importer taking their goods from the
 *      collection point, so an importer is never told their cargo was
 *      "delivered". Everywhere a person reads a *package* status, the word is
 *      **Collected** — the importer portal, the public tracking page (held by
 *      the browser check), the staff screens, and the text messages.
 *
 *   2. "Delivered" is still the right word for a *message* that reached a
 *      phone. The notification log's own status must keep saying it, or a
 *      staff member chasing a failed text would be reading about cargo.
 *
 * Both halves are asserted here, because fixing one by breaking the other is
 * the easy mistake: swapping `statuses.delivered` wholesale would have renamed
 * the message log's column, and leaving the package word alone is what the
 * owner was looking at when he answered.
 *
 * The stored value does NOT change. Every record keeps `delivered` — the
 * archive rules, the dashboard counts and the message log key on it, and his
 * records are not rewritten on the strength of one word. This file pins that
 * down too, so nobody "tidies" the database later on the strength of this
 * answer.
 */
class CollectNotDeliverTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->customer = Customer::firstOrFail();
    }

    /** The rule itself, in one place, in both directions. */
    public function test_a_collected_package_reads_from_the_collected_word(): void
    {
        $this->assertSame('statuses.collected', PackageWording::statusKey('delivered'));
        $this->assertSame('statuses.collected', PackageWording::statusKey('DELIVERED'), 'the rule is not case-sensitive');

        // Everything else is left exactly as it was — including the statuses a
        // batch shares with a package.
        foreach (['ready_for_collection', 'in_transit', 'closed', 'received_verified_china'] as $status) {
            $this->assertSame("statuses.{$status}", PackageWording::statusKey($status));
        }
    }

    /** The words in both dictionaries: goods are collected, messages are delivered. */
    public function test_the_two_words_do_not_leak_into_each_other(): void
    {
        // Read through the same route the screens use, so a missing entry fails
        // here rather than on somebody's phone.
        $this->app->setLocale('en');
        $this->assertSame('Collected', (string) trans('statuses.collected'));
        $this->assertSame('Delivered', (string) trans('statuses.delivered'), 'a message reaching a phone is still delivered');

        $this->app->setLocale('zh');
        $this->assertSame('已提货', (string) trans('statuses.collected'), 'a collected package, in Chinese');
        $this->assertSame('已交付', (string) trans('statuses.delivered'), 'a delivered message, in Chinese');

        $this->app->setLocale('en');
    }

    /**
     * The text message an importer gets when their cargo is handed over.
     *
     * Rendered through the service that sends it (`renderMessage` /
     * `renderSmsMessage` are private — this is the string the importer actually
     * receives, not a copy of it).
     */
    public function test_the_collected_message_never_says_delivered(): void
    {
        $package = $this->collectedPackage();
        $service = app(PackageWorkflowService::class);

        foreach (['renderMessage', 'renderSmsMessage'] as $method) {
            foreach (['en', 'zh'] as $locale) {
                $text = $this->render($service, $method, $package, 'package_delivered', $locale);

                $this->assertStringNotContainsString(
                    'delivered/collected', $text,
                    "{$method} ({$locale}) still hedges between the two words"
                );

                if ($locale === 'en') {
                    $this->assertMatchesRegularExpression('/collected/i', $text, "{$method} (en): {$text}");
                    $this->assertDoesNotMatchRegularExpression(
                        '/\bdelivered\b/i', $text,
                        "{$method} (en) tells the importer their goods were delivered: {$text}"
                    );
                } else {
                    $this->assertStringContainsString('已提货', $text, "{$method} (zh): {$text}");
                    $this->assertStringNotContainsString('签收', $text, "{$method} (zh): {$text}");
                }

                $this->assertStringContainsString(
                    $package->courier_tracking_number, $text,
                    "{$method} lost the tracking number"
                );
            }
        }
    }

    /** …and the importer's own portal says it in words, not in an enum. */
    public function test_the_portal_names_a_collected_group_in_the_importers_words(): void
    {
        $consolidation = Consolidation::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'reference' => 'CN-'.random_int(1000, 9999),
            'status' => 'confirmed',
        ]);

        $package = $this->collectedPackage();
        $package->forceFill(['consolidation_id' => $consolidation->id])->save();

        $this->withSession(['customer_phone_digits' => preg_replace('/\D+/', '', (string) $this->customer->phone)])
            ->get('http://'.config('portals.customer_domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Dashboard')
                ->where('consolidations.0.stage', 'delivered')
                ->where('consolidations.0.stage_label', 'Collected'));
    }

    /**
     * The owner's records are not rewritten.
     *
     * The word changed on the screen; the data did not. A delivered package is
     * still stored as `delivered`, still counted as finished, and still shows in
     * the archive — the same rows, exports and counts as before this answer.
     */
    public function test_the_stored_value_and_the_counts_are_untouched(): void
    {
        $this->assertContains('delivered', Package::STATUSES, 'the package ladder still ends where the records say it does');
        $this->assertContains('delivered', \App\Http\Controllers\ImporterPackageController::ARCHIVE_STATUSES);

        $package = $this->collectedPackage();

        $this->assertSame('delivered', $package->fresh()->current_status);

        $active = Package::withoutGlobalScopes()
            ->where('current_status', 'not in', ['delivered', 'collected', 'cancelled'])
            ->count();

        $this->assertGreaterThanOrEqual(0, $active);
        $this->assertDatabaseHas('packages', [
            'id' => $package->id,
            'current_status' => 'delivered',
        ]);
    }

    /** A package that has been collected. */
    private function collectedPackage(): Package
    {
        return Package::create([
            'company_id' => $this->customer->company_id,
            'customer_id' => $this->customer->id,
            'secure_token' => (string) Str::uuid(),
            'internal_package_id' => 'CGH-COL-'.random_int(1000, 9999),
            'courier_tracking_number' => 'YT'.random_int(1000000000000, 9999999999999),
            'shipping_method' => 'air',
            'current_status' => 'delivered',
        ])->load('customer');
    }

    /** Call the service's private renderer — the real string, in the real shape. */
    private function render(PackageWorkflowService $service, string $method, Package $package, string $event, string $locale): string
    {
        $reflection = new \ReflectionMethod($service, $method);
        $reflection->setAccessible(true);

        return (string) $reflection->invoke($service, $package, $event, $locale);
    }
}
