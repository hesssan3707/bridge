<?php

namespace Tests\Feature;

use App\Services\Exchanges\BinanceSpotApiService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BinanceSpotAdapterTest extends TestCase
{
    public function test_markets_are_normalized_and_non_spot_markets_are_excluded(): void
    {
        Http::fake(['*/api/v3/exchangeInfo*' => Http::response(['symbols' => [
            ['symbol' => 'BTCUSDT', 'status' => 'TRADING', 'isSpotTradingAllowed' => true,
                'baseAsset' => 'BTC', 'quoteAsset' => 'USDT', 'filters' => [
                    ['filterType' => 'LOT_SIZE', 'stepSize' => '0.00001', 'minQty' => '0.0001'],
                    ['filterType' => 'PRICE_FILTER', 'tickSize' => '0.01'],
                ]],
            ['symbol' => 'OTHER', 'status' => 'TRADING', 'isSpotTradingAllowed' => false],
        ]])]);

        $markets = (new BinanceSpotApiService())->getSpotInstrumentsInfo()['list'];
        $this->assertCount(1, $markets);
        $this->assertSame('BTC', $markets[0]['baseCoin']);
        $this->assertSame('0.00001', $markets[0]['lotSizeFilter']['qtyStep']);
    }

    public function test_limit_order_uses_binance_spot_fields(): void
    {
        Http::fake(['*/api/v3/order' => Http::response(['orderId' => 42])]);
        $service = new BinanceSpotApiService();
        $service->setCredentials('example-key', 'example-secret');
        $service->createSpotOrder(['symbol' => 'BTCUSDT', 'side' => 'Buy', 'orderType' => 'Limit',
            'qty' => '0.01', 'price' => '100', 'orderLinkId' => 'client-1']);

        Http::assertSent(fn (Request $request) => $request['side'] === 'BUY'
            && $request['type'] === 'LIMIT' && $request['quantity'] === '0.01'
            && $request['newClientOrderId'] === 'client-1' && $request['timeInForce'] === 'GTC');
    }
}
