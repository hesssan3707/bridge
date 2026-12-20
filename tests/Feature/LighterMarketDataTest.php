<?php

namespace Tests\Feature;

use App\Services\DecentralizedExchanges\LighterMarketData;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use UnexpectedValueException;

class LighterMarketDataTest extends TestCase
{
    public function test_it_normalizes_public_markets(): void
    {
        Http::fake(['mainnet.zklighter.elliot.ai/*' => Http::response(['order_books' => [
            ['market_id' => 1, 'symbol' => 'BTC', 'status' => 'active'],
        ]])]);

        $this->assertSame([['id' => 1, 'symbol' => 'BTC', 'status' => 'active']], (new LighterMarketData)->markets());
    }

    public function test_it_rejects_an_invalid_response(): void
    {
        Http::fake(['mainnet.zklighter.elliot.ai/*' => Http::response(['error' => 'unavailable'])]);

        $this->expectException(UnexpectedValueException::class);
        (new LighterMarketData)->markets();
    }
}
