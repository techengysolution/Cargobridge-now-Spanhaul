<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The China desk's bento dashboard: the page renders with its tile figures,
 * and the figures are plain stored counts and sums (no estimates).
 */
class ChinaBentoDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_china_desk_gets_the_bento_figures(): void
    {
        $admin = User::where('email', 'admin@techengysolutions.com')->firstOrFail();
        $china = User::create([
            'company_id' => $admin->company_id,
            'name' => 'China Desk',
            'email' => 'china-bento@techengysolutions.com',
            'phone' => '+86 20 0000 0002',
            'role' => 'china_warehouse',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => bcrypt('ChangeMe!2026'),
        ]);

        $this->actingAs($china)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/ChinaDashboard')
                ->has('metrics.received_today')
                ->has('metrics.needs_attention')
                ->where('bento.loaded_today', 0)
                ->has('bento.pending_weight_kg')
                ->has('recentPackages'));
    }
}
