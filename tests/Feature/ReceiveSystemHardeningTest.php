<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReceiveSystemHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function seedTenant(): array
    {
        $company = Company::create([
            'name' => 'Asterline Test',
            'slug' => 'asterline-test-'.Str::random(6),
            'receiver_prefix' => 'AST',
            'country' => 'Ghana',
            'billing_style' => 'ghs_per_cbm',
            'cargo_detail_stage' => 'china',
            'is_active' => true,
        ]);

        $staff = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'china_warehouse',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'company_id' => $company->id,
            'customer_code' => 'C-0107',
            'name' => 'Ama Boateng',
            'phone' => '+233 24 555 0199',
            'communication_consent' => true,
            'consent_recorded_at' => now(),
            'is_active' => true,
        ]);

        return [$company, $staff, $customer];
    }

    public function test_receive_orders_china_warehouses_before_ghana_office_and_exposes_method(): void
    {
        [$company, $staff] = $this->seedTenant();

        Warehouse::create([
            'company_id' => $company->id,
            'name' => 'Asterline Accra Office',
            'code' => 'ACC-01',
            'country_code' => 'GH',
            'city' => 'Accra',
            'shipping_method' => 'both',
            'timezone' => 'Africa/Accra',
            'is_active' => true,
        ]);
        Warehouse::create([
            'company_id' => $company->id,
            'name' => 'Asterline Nansha Sea Warehouse',
            'code' => 'NSA-01',
            'country_code' => 'CN',
            'city' => 'Guangzhou',
            'shipping_method' => 'sea',
            'timezone' => 'Asia/Shanghai',
            'is_active' => true,
        ]);
        Warehouse::create([
            'company_id' => $company->id,
            'name' => 'Asterline Guangzhou Warehouse',
            'code' => 'GZ-01',
            'country_code' => 'CN',
            'city' => 'Guangzhou',
            'shipping_method' => 'air',
            'timezone' => 'Asia/Shanghai',
            'is_active' => true,
        ]);

        $response = $this->actingAs($staff)->get(route('receive.index'));
        $response->assertOk();

        $warehouses = $response->original->getData()['page']['props']['warehouses'];
        $this->assertSame('CN', $warehouses[0]['country_code']);
        $this->assertSame('Asterline Guangzhou Warehouse', $warehouses[0]['name']);
        $this->assertSame('air', $warehouses[0]['shipping_method']);
        $this->assertSame('CN', $warehouses[1]['country_code']);
        $this->assertSame('sea', $warehouses[1]['shipping_method']);
        $this->assertSame('GH', $warehouses[2]['country_code']);
    }

    public function test_similar_packages_flags_same_length_one_digit_typo_and_transposition_hint(): void
    {
        [$company, $staff, $customer] = $this->seedTenant();

        Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-261124-001',
            'courier_tracking_number' => '435322493006003',
            'expected_quantity' => 1,
            'shipping_method' => 'air',
            'current_status' => 'package_expected',
        ]);
        Package::create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'secure_token' => Str::uuid()->toString(),
            'internal_package_id' => 'CGH-261124-002',
            'courier_tracking_number' => '435322493006020',
            'expected_quantity' => 1,
            'shipping_method' => 'air',
            'current_status' => 'package_expected',
        ]);

        $response = $this->actingAs($staff)->get(route('receive.index', ['tracking' => '435322493006002']));
        $response->assertOk();

        $suggestions = collect($response->original->getData()['page']['props']['suggestions']);
        $sub = $suggestions->firstWhere('courier_tracking_number', '435322493006003');
        $swap = $suggestions->firstWhere('courier_tracking_number', '435322493006020');

        $this->assertNotNull($sub);
        $this->assertTrue($sub['is_one_char_off']);
        $this->assertSame(1, $sub['distance']);

        $this->assertNotNull($swap);
        $this->assertStringContainsString('Swapped digits', $swap['hint']);
    }

    public function test_vision_ocr_endpoints_fall_back_past_503_and_429_without_failing(): void
    {
        [, $staff] = $this->seedTenant();
        config(['ai.enabled' => true, 'ai.api_key' => 'test-key', 'ai.model' => 'gemini-3.5-flash-lite']);

        Http::fake([
            '*gemini-3.5-flash-lite:generateContent*' => Http::sequence()
                ->push(['error' => ['status' => 'UNAVAILABLE']], 503)
                ->push(['error' => ['status' => 'RESOURCE_EXHAUSTED']], 429),
            '*gemini-flash-lite-latest:generateContent*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'AFRGH(AMA-TEMA-107)']]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => '773429255526095']]]]]], 200),
        ]);

        $this->actingAs($staff)
            ->postJson(route('receive.mark-ocr'), ['image' => 'data:image/jpeg;base64,/9j/4AAQ'])
            ->assertOk()
            ->assertJson([
                'mark' => 'AFRGH(AMA-TEMA-107)',
                'model' => 'gemini-flash-lite-latest',
            ]);

        $this->actingAs($staff)
            ->postJson(route('receive.tracking-ocr'), ['image' => 'data:image/jpeg;base64,/9j/4AAQ'])
            ->assertOk()
            ->assertJson([
                'tracking' => '773429255526095',
                'model' => 'gemini-flash-lite-latest',
            ]);
    }
}
