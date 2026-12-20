<?php

namespace Tests\Unit;

use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\Trading\AsterTradingService;
use App\Services\DecentralizedExchanges\Trading\LighterTradingService;
use App\Services\DecentralizedExchanges\Trading\SignedTradingTransport;
use InvalidArgumentException;
use Tests\TestCase;

class DexTradingServiceTest extends TestCase
{
    public function test_aster_order_uses_explicit_symbol_quantity_and_client_id(): void
    {
        $exchange = new UserExchange(['exchange_name' => 'aster']);
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->with($exchange, 'create_limit_order', [
            'symbol' => 'BTCUSDT', 'side' => 'BUY', 'type' => 'LIMIT', 'quantity' => '0.01',
            'price' => '10000.5', 'timeInForce' => 'GTC', 'newClientOrderId' => 'order-123',
        ])->andReturn(['orderId' => 42, 'status' => 'NEW']);
        $service = new AsterTradingService($exchange, $transport);
        $this->assertSame(42, $service->createLimitOrder('BTCUSDT', 'BUY', '0.01', '10000.5', 'order-123')['orderId']);
    }

    public function test_lighter_preserves_scaled_integer_values_and_submission_status(): void
    {
        $exchange = new UserExchange(['exchange_name' => 'lighter']);
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->with($exchange, 'create_limit_order', [
            'market_index' => 7, 'client_order_index' => 123, 'base_amount' => 100,
            'price' => 50250, 'is_ask' => true, 'reduce_only' => false,
        ])->andReturn(['transaction_hash' => 'hash', 'status' => 'submitted']);
        $service = new LighterTradingService($exchange, $transport);
        $this->assertSame('submitted', $service->createLimitOrder(7, 123, 100, 50250, true)['status']);
    }

    public function test_invalid_order_is_rejected_before_sending(): void
    {
        $exchange = new UserExchange(['exchange_name' => 'aster']);
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldNotReceive('execute');
        $service = new AsterTradingService($exchange, $transport);
        $this->expectException(InvalidArgumentException::class);
        $service->createLimitOrder('BTCUSDT', 'BUY', '-1', '10', 'order-123');
    }

    public function test_lighter_protected_order_sends_entry_and_both_exit_triggers_together(): void
    {
        $exchange = new UserExchange(['exchange_name' => 'lighter']);
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->with($exchange, 'create_protected_limit_order', [
            'market_index' => 7, 'client_order_index' => 123, 'base_amount' => 100,
            'price' => 2000000, 'is_ask' => false, 'stop_loss' => 1900000, 'take_profit' => 2200000,
        ])->andReturn(['transaction_hash' => 'hash']);

        $this->assertSame('hash', (new LighterTradingService($exchange, $transport))
            ->createProtectedLimitOrder(7, 123, 100, 2000000, false, 1900000, 2200000)['transaction_hash']);
    }

    public function test_lighter_rejects_unprotected_or_misdirected_group_before_sending(): void
    {
        $exchange = new UserExchange(['exchange_name' => 'lighter']);
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldNotReceive('execute');
        $this->expectException(InvalidArgumentException::class);
        (new LighterTradingService($exchange, $transport))->createProtectedLimitOrder(7, 123, 100, 2000000, false, 2100000, 2200000);
    }

}
