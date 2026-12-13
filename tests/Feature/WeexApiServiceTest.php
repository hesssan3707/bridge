<?php

namespace Tests\Feature;

use App\Models\UserExchange;
use App\Services\Exchanges\WeexApiService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeexApiServiceTest extends TestCase
{
    public function test_connection_accepts_wrapped_account_balances(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api-contract.weex.com/capi/v3/account/balance' => Http::response(['code' => '00000', 'data' => [['asset' => 'USDT', 'balance' => '5', 'availableBalance' => '4']]])]);

        $service = $this->service();
        $this->assertTrue($service->testConnection());
        $this->assertSame('5', $service->getWalletBalance()['list'][0]['totalWalletBalance']);
    }

    public function test_history_request_uses_a_bounded_range(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api-contract.weex.com/capi/v3/market/historyKlines*' => Http::response([[1700000000000, '1', '2', '1', '2']])]);

        $this->assertCount(1, $this->service()->getKlinesInRange('BTCUSDT', '1m', 1700000000, 1700000060)['list']);
        Http::assertSent(fn (Request $request) => $request['startTime'] == 1700000000000 && $request['endTime'] == 1700000060000 && $request['limit'] == 100);
    }

    private function service(bool $demo = false): WeexApiService
    {
        $service = new WeexApiService($demo);
        $service->setCredentials('test-key', 'test-secret');
        $service->setPassphrase('test-passphrase');
        return $service;
    }

    public function test_signed_order_uses_the_exact_sent_body(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api-contract.weex.com/capi/v3/order' => Http::response(['orderId' => 123], 200)]);

        $result = $this->service()->createOrder(['symbol' => 'BTC/USDT', 'side' => 'Buy', 'qty' => '0.01', 'orderType' => 'Limit', 'price' => '90000']);

        $this->assertSame('123', $result['orderId']);
        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);
            $timestamp = $request->header('ACCESS-TIMESTAMP')[0];
            $signature = base64_encode(hash_hmac('sha256', $timestamp . 'POST/capi/v3/order' . $request->body(), 'test-secret', true));
            return $request->header('ACCESS-KEY')[0] === 'test-key'
                && $request->header('ACCESS-PASSPHRASE')[0] === 'test-passphrase'
                && $request->header('ACCESS-SIGN')[0] === $signature
                && $body['symbol'] === 'BTCUSDT'
                && $body['positionSide'] === 'LONG'
                && $body['timeInForce'] === 'GTC'
                && strlen($body['newClientOrderId']) <= 36;
        });
    }

    public function test_signed_query_and_conditional_order_id(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api-contract.weex.com/capi/v3/openAlgoOrders*' => Http::response([], 200),
            'api-contract.weex.com/capi/v3/algoOrder' => Http::response(['algoId' => 456], 200),
        ]);

        $service = $this->service();
        $service->getConditionalOrders('BTC/USDT');
        $result = $service->createOrder(['symbol' => 'BTCUSDT', 'side' => 'Sell', 'positionIdx' => 1, 'qty' => '0.01', 'reduceOnly' => true, 'triggerPrice' => '80000', 'triggerDirection' => 2]);

        $this->assertSame('456', $result['orderId']);
        Http::assertSent(function (Request $request) {
            if ($request->method() !== 'GET') return false;
            $timestamp = $request->header('ACCESS-TIMESTAMP')[0];
            $signature = base64_encode(hash_hmac('sha256', $timestamp . 'GET/capi/v3/openAlgoOrders?symbol=BTCUSDT&limit=100&page=1', 'test-secret', true));
            return $request->header('ACCESS-SIGN')[0] === $signature;
        });
        Http::assertSent(function (Request $request) {
            if ($request->method() !== 'POST') return false;
            $body = json_decode($request->body(), true);
            return $body['type'] === 'STOP_MARKET' && $body['positionSide'] === 'LONG' && $body['reduceOnly'] === true;
        });
    }

    public function test_demo_uses_simulation_and_refuses_private_spot_requests(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api-sim.weex.com/capi/v3/account/accountConfig' => Http::response(['dualSidePosition' => true], 200)]);
        $service = $this->service(true);
        $this->assertTrue($service->getAccountInfo()['hedgeMode']);
        $this->expectExceptionMessage('does not document a Spot simulation API');
        $service->getSpotAccountBalance();
    }

    public function test_mode_mismatch_does_not_change_margin_or_position_mode(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api-contract.weex.com/capi/v3/account/accountConfig' => Http::response(['dualSidePosition' => false], 200)]);
        try {
            $this->service()->switchPositionMode(true, 'BTCUSDT');
            $this->fail('A mode mismatch must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Change the WEEX account position mode', $exception->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_existing_stop_is_updated_without_duplicate_creation(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api-contract.weex.com/capi/v3/openAlgoOrders*' => Http::response([['algoId' => 42, 'symbol' => 'BTCUSDT', 'orderType' => 'STOP_MARKET', 'positionSide' => 'LONG', 'reduceOnly' => true]], 200),
            'api-contract.weex.com/capi/v3/modifyTpSlOrder' => Http::response(['success' => true], 200),
        ]);
        $this->assertTrue($this->service()->setStopLoss('BTCUSDT', 80000, 'LONG')['success']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/capi/v3/modifyTpSlOrder') && json_decode($request->body(), true)['orderId'] === 42);
    }

    public function test_passphrase_is_encrypted_and_hidden(): void
    {
        $exchange = new UserExchange(['exchange_name' => 'weex', 'api_passphrase' => 'private-passphrase']);
        $this->assertNotSame('private-passphrase', $exchange->getAttributes()['api_passphrase']);
        $this->assertSame('private-passphrase', $exchange->api_passphrase);
        $this->assertArrayNotHasKey('api_passphrase', $exchange->toArray());
    }

    public function test_futures_open_orders_load_all_pages(): void
    {
        Http::preventStrayRequests();
        $first = array_map(fn ($id) => ['orderId' => $id, 'symbol' => 'BTCUSDT'], range(1, 100));
        Http::fake(['api-contract.weex.com/capi/v3/openOrders*' => Http::sequence()->push($first)->push([['orderId' => 101, 'symbol' => 'BTCUSDT']])]);
        $this->assertCount(101, $this->service()->getOpenOrders('BTCUSDT')['list']);
        Http::assertSentCount(2);
    }

    public function test_failed_plan_in_array_response_is_not_treated_as_success(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api-contract.weex.com/capi/v3/openAlgoOrders*' => Http::response([], 200),
            'api-contract.weex.com/capi/v3/placeTpSlOrder' => Http::response([['success' => false, 'errorMessage' => 'rejected']], 200),
        ]);
        $this->expectExceptionMessage('rejected');
        $this->service()->setStopLoss('BTCUSDT', 80000, 'LONG');
    }
}
