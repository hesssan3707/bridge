<?php

namespace Tests\Feature;

use App\Services\DecentralizedExchanges\AsterSignedClient;
use App\Services\DecentralizedExchanges\AsterSigner;
use App\Services\DecentralizedExchanges\ConnectionValidator;
use App\Models\UserExchange;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class AsterSignedClientTest extends TestCase
{
    public function test_spot_account_uses_spot_host_and_documented_signature_parameters(): void
    {
        Http::fake(['sapi.asterdex.com/*' => Http::response(['canTrade' => true, 'balances' => []])]);
        $response = app(AsterSignedClient::class)->request($this->credentials(), 'spot_account');

        $this->assertTrue($response['canTrade']);
        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            return str_contains($request->url(), 'sapi.asterdex.com/api/v3/account')
                && isset($query['signer'], $query['nonce'], $query['signature']) && ! isset($query['user']);
        });
    }

    private function credentials(): array
    {
        return [
            'private_key' => str_repeat('0', 63).'1',
            'signer_address' => '0x7e5f4552091a69125d5dfcb7b8c2659029395bdf',
            'wallet_address' => '0x0000000000000000000000000000000000000001',
        ];
    }

    public function test_signature_matches_independent_eip712_vector(): void
    {
        $credentials = $this->credentials();
        $signature = app(AsterSigner::class)->sign('symbol=BTCUSDT&nonce=123456789', $credentials['private_key'], $credentials['signer_address']);

        $this->assertSame('0x9bcd3bb2d750f1d25fc2f2a2e671dc370c395e0dc490b19893304782f3a27f2a2c1c3d3a7e28301d019ace8a44bef2e4e5e1d4aa38aafbcc30bf8ccbb9d802a31b', $signature);
    }

    public function test_signer_rejects_a_mismatched_address(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(AsterSigner::class)->sign('nonce=1', $this->credentials()['private_key'], $this->credentials()['wallet_address']);
    }

    public function test_account_request_uses_signed_php_transport(): void
    {
        Http::fake(['fapi3.asterdex.com/*' => Http::response(['canTrade' => true, 'assets' => []])]);
        $response = app(AsterSignedClient::class)->request($this->credentials(), 'account');

        $this->assertTrue($response['canTrade']);
        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            return $request->method() === 'GET' && isset($query['user'], $query['signer'], $query['nonce'], $query['signature'])
                && strlen($query['signature']) === 132;
        });
    }

    public function test_order_rejects_malformed_success_response(): void
    {
        Http::fake(['fapi3.asterdex.com/*' => Http::response(['status' => 'NEW'])]);
        $this->expectExceptionMessage('outcome is unknown');
        app(AsterSignedClient::class)->request($this->credentials(), 'create_limit_order', ['symbol' => 'BTCUSDT']);
    }

    public function test_connection_validation_uses_php_account_request(): void
    {
        Http::fake(['fapi3.asterdex.com/*' => Http::response(['canTrade' => true, 'assets' => []])]);
        $exchange = new UserExchange(['exchange_name' => 'aster', 'dex_credentials' => $this->credentials()]);

        $this->assertTrue(app(ConnectionValidator::class)->validate($exchange));
        Http::assertSentCount(1);
    }

    public function test_invalid_credentials_do_not_send_a_request(): void
    {
        Http::fake();
        $credentials = $this->credentials();
        $credentials['signer_address'] = $credentials['wallet_address'];
        try {
            app(AsterSignedClient::class)->request($credentials, 'account');
            $this->fail('Mismatched signer should be rejected.');
        } catch (InvalidArgumentException $exception) {
            Http::assertNothingSent();
        }
    }

    public function test_account_lists_are_retrieved_and_invalid_list_payloads_are_rejected(): void
    {
        Http::fakeSequence()
            ->push([['symbol' => 'BTCUSDT', 'positionAmt' => '1']])
            ->push(['code' => -1, 'msg' => 'error']);
        $client = app(AsterSignedClient::class);
        $this->assertSame('BTCUSDT', $client->request($this->credentials(), 'positions')[0]['symbol']);

        $this->expectExceptionMessage('outcome is unknown');
        $client->request($this->credentials(), 'open_orders');
    }
}
