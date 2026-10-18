<?php

namespace Tests\Feature;

use App\Exceptions\SmsPausedException;
use App\Models\SmsGatewayBalance;
use App\Services\SmsGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsCreditGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.sms.provider' => 'arkesel', 'services.sms.api_key' => 'test-key']);
        Cache::forget('sms.paused_until');
    }

    public function test_zero_recent_balance_skips_the_gateway(): void
    {
        SmsGatewayBalance::record(0.0, 'check-balance', 'test');
        Http::fake();

        $this->expectException(SmsPausedException::class);
        app(SmsGatewayService::class)->send('0240000001', 'hello');
    }

    public function test_insufficient_balance_reply_pauses_sends_after_one_call(): void
    {
        Http::fake(['*' => Http::response(['code' => '105', 'message' => 'Insufficient balance or invalid coverage'], 400)]);

        try {
            app(SmsGatewayService::class)->send('0240000001', 'hello');
            $this->fail('expected SmsPausedException');
        } catch (SmsPausedException) {
        }

        Http::assertSentCount(1);
        $this->assertNotNull(Cache::get('sms.paused_until'));
    }

    public function test_paused_flag_blocks_further_gateway_calls(): void
    {
        Cache::put('sms.paused_until', now()->addMinutes(10)->timestamp, now()->addMinutes(10));
        Http::fake();

        $this->expectException(SmsPausedException::class);
        try {
            app(SmsGatewayService::class)->send('0240000001', 'hello');
        } finally {
            Http::assertNothingSent();
        }
    }
}
