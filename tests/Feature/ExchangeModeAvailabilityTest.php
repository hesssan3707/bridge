<?php

namespace Tests\Feature;

use App\Models\UserExchange;
use Tests\TestCase;

class ExchangeModeAvailabilityTest extends TestCase
{
    public function test_only_configured_account_mode_is_selected(): void
    {
        $exchange = new UserExchange(['exchange_name' => 'bybit', 'is_demo_active' => false,
            'demo_api_key' => 'demo-key', 'demo_api_secret' => 'demo-secret']);
        $this->assertTrue($exchange->is_demo_active);
        $exchange->api_key = 'real-key';
        $exchange->api_secret = 'real-secret';
        $this->assertFalse($exchange->is_demo_active);
        $exchange->is_demo_active = true;
        $this->assertTrue($exchange->is_demo_active);
        $exchange->demo_api_key = null;
        $exchange->demo_api_secret = null;
        $this->assertFalse($exchange->is_demo_active);
    }
}
