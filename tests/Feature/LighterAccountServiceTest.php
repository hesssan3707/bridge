<?php

namespace Tests\Feature;

use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\Trading\AccountReaderFactory;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class LighterAccountServiceTest extends TestCase
{
    private function exchange(): UserExchange
    {
        return new UserExchange(['exchange_name' => 'lighter', 'is_active' => true, 'dex_credentials' => ['account_index' => '123']]);
    }

    private function account(): array
    {
        return ['account_index' => 123, 'available_balance' => '10.5', 'collateral' => '11', 'total_asset_value' => '12',
            'assets' => [['symbol' => 'USDC', 'balance' => '11']],
            'positions' => [['symbol' => 'BTC', 'position' => '0.1'], ['symbol' => 'ETH', 'position' => '1']]];
    }

    public function test_balance_and_symbol_positions_come_from_the_requested_account(): void
    {
        Http::fake(['mainnet.zklighter.elliot.ai/*' => Http::response(['code' => 200, 'accounts' => [$this->account()]])]);
        $reader = app(AccountReaderFactory::class)->make($this->exchange());

        $this->assertSame('10.5', $reader->balance()['available_balance']);
        $this->assertSame([['symbol' => 'BTC', 'position' => '0.1']], $reader->positions('BTCUSDT'));
        Http::assertSent(fn ($request) => $request['by'] === 'index' && $request['value'] === '123');
    }

    public function test_response_for_another_account_is_rejected(): void
    {
        $account = $this->account();
        $account['account_index'] = 456;
        Http::fake(['mainnet.zklighter.elliot.ai/*' => Http::response(['code' => 200, 'accounts' => [$account]])]);

        $this->expectException(RuntimeException::class);
        app(AccountReaderFactory::class)->make($this->exchange())->balance();
    }

    public function test_account_index_zero_can_be_read(): void
    {
        $account = $this->account();
        $account['account_index'] = 0;
        Http::fake(['mainnet.zklighter.elliot.ai/*' => Http::response(['code' => 200, 'accounts' => [$account]])]);
        $exchange = $this->exchange();
        $exchange->dex_credentials = ['account_index' => '0'];

        $this->assertSame('11', app(AccountReaderFactory::class)->make($exchange)->balance()['collateral']);
        Http::assertSent(fn ($request) => $request['value'] === '0');
    }

    public function test_inactive_exchange_cannot_read_account(): void
    {
        Http::fake();
        $exchange = $this->exchange();
        $exchange->is_active = false;
        try {
            app(AccountReaderFactory::class)->make($exchange)->balance();
            $this->fail('Inactive exchange should be rejected.');
        } catch (\InvalidArgumentException $exception) {
            Http::assertNothingSent();
        }
    }
}
