<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One lane, one set of numbers.
 *
 * The public site, the importer assistant and both chatbots all describe the
 * same two lanes, Guangzhou/Yiwu → Tema. Before this guard existed they
 * disagreed: the estimator advertised 5–9 days air and 32–42 days sea
 * door-to-port, while the assistant and chatbots said 7–12 and 35–45 after
 * departure — and the ETA engine used a third pair. A visitor could read one
 * window on the pricing page and be told a different one by the assistant
 * minutes later.
 *
 * Door-to-port includes departure, so the marketing figure, being shorter than
 * the flight it contains, was the one that could not be true. The windows are
 * now the conservative end of what the product already said (air 7–12, sea
 * 45–50, counted after departure), and every surface states that basis.
 *
 * This test is the guard: change a window in one place and it fails everywhere
 * the others live, so the next session cannot reintroduce the drift quietly.
 */
class TransitWindowConsistencyTest extends TestCase
{
    use RefreshDatabase;

    /** The agreed basis: days AFTER DEPARTURE, Guangzhou/Yiwu → Tema. */
    private const AIR_MIN = 7;
    private const AIR_MAX = 12;
    private const SEA_MIN = 45;
    private const SEA_MAX = 50;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_the_public_estimator_quotes_the_agreed_windows(): void
    {
        $lanes = config('marketing.estimator');

        $this->assertSame(self::AIR_MIN, $lanes['air']['transit_days_min']);
        $this->assertSame(self::AIR_MAX, $lanes['air']['transit_days_max']);
        $this->assertSame(self::SEA_MIN, $lanes['sea']['transit_days_min']);
        $this->assertSame(self::SEA_MAX, $lanes['sea']['transit_days_max']);

        // The note must name the basis, because the number is meaningless
        // without it (door-to-port vs after departure is a 2–5 day difference).
        $this->assertStringContainsString('after departure', strtolower($lanes['note']));
    }

    public function test_the_eta_engine_starts_from_the_same_air_window(): void
    {
        // The windows are a private const, so read the declaration itself.
        $source = (string) file_get_contents(app_path('Services/EtaPredictionService.php'));

        $this->assertStringContainsString(
            "'air' => ['min' => ".self::AIR_MIN.", 'max' => ".self::AIR_MAX,
            $source,
            'the ETA engine must start from the same air window as the site'
        );
        $this->assertStringContainsString(
            "'sea' => ['min' => ".self::SEA_MIN.", 'max' => ".self::SEA_MAX,
            $source,
            'the ETA engine must start from the same sea window as the site'
        );
    }

    public function test_the_public_how_it_works_page_states_the_agreed_windows(): void
    {
        // tu() resolves in the browser from the Inertia dictionary, so the copy
        // is asserted at its source, and the Chinese dictionary is checked to
        // carry the new slug (a renamed English string orphans the old key).
        $js = (string) file_get_contents(resource_path('js/Pages/Sales/HowItWorks.jsx'));

        $this->assertStringContainsString('7–12 days after departure', $js);
        $this->assertStringContainsString('45–50 days after departure', $js);
        $this->assertStringNotContainsString('5–9 days', $js);
        $this->assertStringNotContainsString('32–42 days', $js);

        $zh = json_decode((string) file_get_contents(base_path('lang/zh.json')), true);
        $this->assertArrayHasKey(
            'ui.guangzhou_yiwu_tema_in_roughly_7_12_days_after_departure',
            $zh,
            'the Chinese dictionary must carry the renamed English string'
        );
        $this->assertArrayNotHasKey(
            'ui.guangzhou_yiwu_tema_in_roughly_5_9_days_door_to_port_cha',
            $zh,
            'the retired slug must not linger in the dictionary'
        );
    }

    public function test_the_importer_assistant_states_the_agreed_sea_window(): void
    {
        $source = (string) file_get_contents(app_path('Services/PortalAssistant.php'));

        $this->assertStringContainsString('7–12 days after departure', $source);
        $this->assertStringContainsString('45–50 days', $source);
        $this->assertStringNotContainsString('35–45 days', $source);
    }

    public function test_no_component_still_quotes_a_retired_window(): void
    {
        $retired = ['5–9 days', '32–42 days', '35–45 days', '5-9d', '32-42d', '35-45 days'];

        $files = array_merge(
            glob(base_path('resources/js/Components/*.jsx')) ?: [],
            glob(base_path('resources/js/Pages/Sales/*.jsx')) ?: [],
            glob(base_path('resources/js/Pages/Packages/Show.jsx')) ?: [],
        );

        foreach ($files as $file) {
            $js = (string) file_get_contents($file);
            foreach ($retired as $window) {
                $this->assertStringNotContainsString(
                    $window,
                    $js,
                    basename($file).' still quotes the retired window "'.$window.'"'
                );
            }
        }
    }
}
