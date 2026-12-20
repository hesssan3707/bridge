<?php

namespace Tests\Feature;

use App\Services\DecentralizedExchanges\AsterMarketData;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use UnexpectedValueException;

class AsterMarketDataTest extends TestCase
{
    public function test_it_returns_only_active_spot_markets_with_asset_metadata(): void
    {
        Http::fake(['sapi.asterdex.com/*' => Http::response(['symbols' => [
            ['symbol' => 'BTCUSDT', 'status' => 'TRADING', 'baseAsset' => 'BTC', 'quoteAsset' => 'USDT'],
            ['symbol' => 'OLDUSDT', 'status' => 'BREAK', 'baseAsset' => 'OLD', 'quoteAsset' => 'USDT'],
            ['symbol' => 'INVALID', 'status' => 'TRADING'],
        ]])]);

        $markets = (new AsterMarketData)->spotMarkets();
        $this->assertCount(1, $markets);
        $this->assertSame('BTC', $markets[0]['baseAsset']);
    }

    public function test_it_normalizes_public_markets(): void
    {
        Http::fake(['fapi.asterdex.com/*' => Http::response(['symbols' => [
            ['symbol' => 'BTCUSDT', 'status' => 'TRADING'],
        ]])]);

        $this->assertSame([['id' => 'BTCUSDT', 'symbol' => 'BTCUSDT', 'status' => 'TRADING']], (new AsterMarketData)->markets());
    }

    public function test_it_rejects_an_invalid_response(): void
    {
        Http::fake(['fapi.asterdex.com/*' => Http::response(['error' => 'unavailable'])]);

        $this->expectException(UnexpectedValueException::class);
        (new AsterMarketData)->markets();
    }
}
