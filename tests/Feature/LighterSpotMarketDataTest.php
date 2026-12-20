<?php

namespace Tests\Feature;

use App\Services\DecentralizedExchanges\LighterMarketData;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LighterSpotMarketDataTest extends TestCase
{
    public function test_fetches_only_active_spot_markets(): void
    {
        Http::fake(['*/api/v1/orderBooks*' => Http::response(['code' => 200, 'order_books' => [
            ['market_id' => 1, 'symbol' => 'BTC', 'market_type' => 'perp', 'status' => 'active'],
            ['market_id' => 2, 'symbol' => 'ETH/USDC', 'market_type' => 'spot', 'status' => 'active'],
            ['market_id' => 3, 'symbol' => 'BTC/USDC', 'market_type' => 'spot', 'status' => 'inactive'],
        ]])]);

        $markets = app(LighterMarketData::class)->spotMarkets();
        $this->assertCount(1, $markets);
        $this->assertSame(2, $markets[0]['market_id']);
        Http::assertSent(fn (Request $request) => $request['filter'] === 'spot');
    }
}
