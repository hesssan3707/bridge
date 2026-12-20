<?php

namespace Tests\Feature;

use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\ConnectionValidator;
use App\Services\DecentralizedExchanges\LighterKeyValidator;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LighterKeyValidatorTest extends TestCase
{
    private function credentials(): array
    {
        return ['account_index' => '123', 'key_index' => '2', 'private_key' => str_repeat('0', 63).'1'];
    }

    public function test_address_matches_official_lighter_test_vector(): void
    {
        $this->assertSame('0xc7cddbf948d1f78144306ac73f197482fe035c2a', app(LighterKeyValidator::class)->address($this->credentials()['private_key']));
    }

    public function test_connection_validates_registered_ecdsa_key_without_python(): void
    {
        Http::fake(['mainnet.zklighter.elliot.ai/*' => Http::response(['code' => 200, 'api_keys' => [[
            'account_index' => 123, 'api_key_index' => 2, 'key_type' => 1, 'public_key' => '0xC7CddBF948D1F78144306AC73F197482FE035C2a',
        ]]])]);
        $exchange = new UserExchange(['exchange_name' => 'lighter', 'dex_credentials' => $this->credentials()]);

        $this->assertTrue(app(ConnectionValidator::class)->validate($exchange));
        Http::assertSent(fn ($request) => $request['account_index'] === '123');
    }

    public function test_connection_rejects_mismatched_or_wrong_type_key(): void
    {
        Http::fake(['mainnet.zklighter.elliot.ai/*' => Http::response(['code' => 200, 'api_keys' => [[
            'account_index' => 123, 'api_key_index' => 2, 'key_type' => 0, 'public_key' => '0xc7cddbf948d1f78144306ac73f197482fe035c2a',
        ]]])]);
        $exchange = new UserExchange(['exchange_name' => 'lighter', 'dex_credentials' => $this->credentials()]);

        $this->assertFalse(app(ConnectionValidator::class)->validate($exchange));
    }

    public function test_connection_validates_account_index_zero(): void
    {
        Http::fake(['mainnet.zklighter.elliot.ai/*' => Http::response(['code' => 200, 'api_keys' => [[
            'account_index' => 0, 'api_key_index' => 2, 'key_type' => 1, 'public_key' => '0xc7cddbf948d1f78144306ac73f197482fe035c2a',
        ]]])]);
        $credentials = $this->credentials();
        $credentials['account_index'] = '0';

        $this->assertTrue(app(LighterKeyValidator::class)->validate($credentials));
        Http::assertSent(fn ($request) => $request['account_index'] === '0');
    }

    public function test_invalid_private_key_never_reaches_exchange(): void
    {
        Http::fake();
        $credentials = $this->credentials();
        $credentials['private_key'] = str_repeat('0', 64);
        $exchange = new UserExchange(['exchange_name' => 'lighter', 'dex_credentials' => $credentials]);

        $this->assertFalse(app(ConnectionValidator::class)->validate($exchange));
        Http::assertNothingSent();
    }
}
