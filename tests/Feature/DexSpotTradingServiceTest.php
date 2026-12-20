<?php

namespace Tests\Feature;

use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\Trading\DexSpotTradingService;
use App\Services\DecentralizedExchanges\Trading\SignedTradingTransport;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DexSpotTradingServiceTest extends TestCase
{
    public function test_aster_spot_order_uses_selected_market_and_signed_spot_endpoint(): void
    {
        Http::fake(['sapi.asterdex.com/*' => Http::response(['symbols' => [[
            'symbol' => 'BTCUSDT', 'status' => 'TRADING', 'baseAsset' => 'BTC', 'quoteAsset' => 'USDT',
        ]]])]);
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->withArgs(fn ($exchange, $operation, $parameters) =>
            $operation === 'spot_create_order' && $parameters['symbol'] === 'BTCUSDT'
            && $parameters['side'] === 'BUY' && $parameters['quantity'] === '0.01')
            ->andReturn(['orderId' => 123, 'symbol' => 'BTCUSDT']);
        $exchange = new UserExchange(['exchange_name' => 'aster', 'is_active' => true]);
        $response = (new DexSpotTradingService($exchange))->create([
            'symbol' => 'BTCUSDT', 'side' => 'Buy', 'orderType' => 'Limit', 'qty' => '0.01',
            'price' => '50000', 'timeInForce' => 'GTC', 'client_id' => 'client-1', 'client_index' => 1,
        ]);
        $this->assertSame(123, $response['result']['orderId']);
        $this->assertSame('BTC', $response['market']['baseCoin']);
    }

    public function test_lighter_spot_order_converts_exact_market_units(): void
    {
        if (! extension_loaded('bcmath')) $this->markTestSkipped('BCMath is required.');
        Http::fake(['*/api/v1/orderBooks*' => Http::response(['code' => 200, 'order_books' => [[
            'symbol' => 'ETH/USDC', 'market_id' => 3, 'market_type' => 'spot', 'status' => 'active',
            'supported_size_decimals' => 3, 'supported_price_decimals' => 2,
            'min_base_amount' => '0.001', 'min_quote_amount' => '1',
        ]]])]);
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->withArgs(fn ($exchange, $operation, $parameters) =>
            $operation === 'create_limit_order' && $parameters['market_index'] === 3
            && $parameters['base_amount'] === 1000 && $parameters['price'] === 250000 && $parameters['is_ask'])
            ->andReturn(['transaction_hash' => 'tx', 'status' => 'submitted']);
        $exchange = new UserExchange(['exchange_name' => 'lighter', 'is_active' => true]);
        $response = (new DexSpotTradingService($exchange))->create([
            'symbol' => 'ETH/USDC', 'side' => 'Sell', 'orderType' => 'Limit', 'qty' => '1',
            'price' => '2500', 'timeInForce' => 'GTC', 'client_id' => 'client-1', 'client_index' => 1,
        ]);
        $this->assertSame('tx', $response['result']['transaction_hash']);
    }
}
