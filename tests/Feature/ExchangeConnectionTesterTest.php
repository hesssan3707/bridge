<?php

namespace Tests\Feature;

use App\Services\Exchanges\ExchangeConnectionTester;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExchangeConnectionTesterTest extends TestCase
{
    public function test_bybit_test_uses_an_authenticated_account_request(): void
    {
        Http::fake(['*' => Http::response(['retCode' => 0, 'result' => ['list' => []]])]);

        $this->assertTrue(app(ExchangeConnectionTester::class)->test('bybit', 'example-key', 'example-secret', true));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'api-demo.bybit.com/v5/account/wallet-balance')
            && $request->hasHeader('X-BAPI-API-KEY', 'example-key') && $request->hasHeader('X-BAPI-SIGN'));
    }

    public function test_invalid_credentials_are_not_reported_as_connected(): void
    {
        Http::fake(['*' => Http::response(['retCode' => 10003, 'retMsg' => 'Invalid key'])]);
        $this->assertFalse(app(ExchangeConnectionTester::class)->test('bybit', 'example-key', 'wrong-secret', false));
    }
}
