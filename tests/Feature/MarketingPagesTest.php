<?php

namespace Tests\Feature;

use App\Models\LoadingSchedule;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Audit row #11: the answer-and-planning pages a cargo audience searches
 * for (FAQ, how-it-works, estimator, published cutoff board), plus the
 * guarantees around them: only PUBLISHED schedules appear, and the FAQ
 * copy driving the page is the same array feeding the JSON-LD.
 */
class MarketingPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_public_pages_render_their_components(): void
    {
        $pages = [
            'marketing.faq' => 'Sales/Faq',
            'marketing.how-it-works' => 'Sales/HowItWorks',
            'marketing.calculator' => 'Sales/CostEstimator',
            'marketing.schedule' => 'Sales/Schedule',
        ];

        foreach ($pages as $routeName => $component) {
            $this->get(route($routeName))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component($component));
        }
    }

    public function test_faq_content_is_complete_and_reaches_the_page(): void
    {
        $groups = config('marketing.faq_groups');
        $this->assertGreaterThanOrEqual(4, count($groups), 'FAQ needs real breadth, not one block');

        foreach ($groups as $group) {
            $this->assertNotEmpty($group['id']);
            $this->assertNotEmpty($group['title']);
            foreach ($group['items'] as $item) {
                $this->assertNotEmpty(trim($item['question']));
                $this->assertGreaterThanOrEqual(40, strlen(trim($item['answer'])));
            }
        }

        $this->get(route('marketing.faq'))
            ->assertInertia(fn (Assert $page) => $page->where('groups', $groups));
    }

    public function test_estimator_ships_the_chargeable_weight_rules(): void
    {
        $this->get(route('marketing.calculator'))->assertInertia(fn (Assert $page) => $page
            ->has('lanes')
            ->where('lanes.air.volumetric_divisor', 167)
            ->where('lanes.sea.volumetric_divisor', 1000)
            ->where('lanes.sea.transit_days_min', fn ($v) => $v > 20)
            ->where('lanes.note', fn ($v) => strlen($v) > 60)
        );
    }

    public function test_schedule_board_shows_only_published_schedules_within_window(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('role', 'company_admin')->firstOrFail();

        $make = fn (array $overrides) => LoadingSchedule::create(array_merge([
            'company_id' => $admin->company_id,
            'reference' => 'REF-'.uniqid(),
            'shipping_method' => 'sea',
            'origin' => 'Guangzhou',
            'destination' => 'Tema',
            'cargo_cutoff_at' => now()->addDays(3),
            'loading_at' => now()->addDays(4),
            'status' => 'draft',
            'created_by' => $admin->id,
        ], $overrides));

        $published = $make([
            'reference' => 'SEA-PUBLIC-01',
            'status' => 'published',
            'published_at' => now()->subHour(),
            'estimated_arrival_at' => now()->addDays(40),
        ]);
        $draft = $make(['reference' => 'SEA-DRAFT-01']);
        $expired = $make([
            'reference' => 'SEA-STALE-01',
            'status' => 'published',
            'published_at' => now()->subWeeks(2),
            'cargo_cutoff_at' => now()->subDays(6),
        ]);

        $props = $this->get(route('marketing.schedule'))->viewData('page');
        $references = collect($props['props']['schedules'])->pluck('reference');

        $this->assertTrue($references->contains('SEA-PUBLIC-01'));
        $this->assertFalse($references->contains('SEA-DRAFT-01'), 'a draft leaked to the public board');
        $this->assertFalse($references->contains('SEA-STALE-01'), 'a missed-departure row still shows as upcoming');

        $row = collect($props['props']['schedules'])->firstWhere('reference', 'SEA-PUBLIC-01');
        $this->assertSame($published->id, $row['id']);
        $this->assertSame($admin->company?->name ?? $row['company'], $row['company']);
        $this->assertStringNotContainsString($draft->reference, (string) json_encode($props));
    }

    public function test_new_pages_are_in_the_sitemap(): void
    {
        $sitemap = $this->get(route('marketing.sitemap'))->assertOk()->getContent();

        foreach (['marketing.faq', 'marketing.how-it-works', 'marketing.calculator', 'marketing.schedule'] as $name) {
            $this->assertStringContainsString(route($name), (string) $sitemap);
        }
    }
}
