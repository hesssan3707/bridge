<?php

namespace Tests\Feature;

use App\Models\SpotOrder;
use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\Trading\DexSpotBalance;
use App\Services\DecentralizedExchanges\Trading\DexSpotOrderSynchronizer;
use App\Services\DecentralizedExchanges\Trading\SignedTradingTransport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DexSpotSynchronizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.dex_sync_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('dex_sync_test');
        Schema::create('spot_orders', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('user_exchange_id'); $table->boolean('is_demo');
            $table->string('symbol'); $table->string('order_id')->nullable(); $table->string('order_link_id');
            $table->string('status'); $table->decimal('executed_qty', 20, 10)->nullable();
            $table->decimal('executed_price', 20, 10)->nullable(); $table->json('raw_response')->nullable();
            $table->timestamp('order_updated_at')->nullable(); $table->timestamp('filled_at')->nullable();
            $table->timestamp('cancelled_at')->nullable(); $table->timestamps();
        });
    }

    private function exchange(string $name): UserExchange
    {
        $exchange = new UserExchange(['exchange_name' => $name, 'is_active' => true, 'dex_credentials' => ['account_index' => '123']]);
        $exchange->id = 7;
        return $exchange;
    }

    private function order(array $attributes = []): SpotOrder
    {
        return SpotOrder::create(array_merge([
            'user_exchange_id' => 7, 'is_demo' => false, 'symbol' => 'BTCUSDT', 'order_id' => null,
            'order_link_id' => '42', 'status' => 'Submitted', 'raw_response' => [],
        ], $attributes));
    }

    public function test_aster_balance_uses_free_and_locked_spot_assets(): void
    {
        $this->mock(SignedTradingTransport::class)->shouldReceive('execute')->once()->andReturn([
            'balances' => [['asset' => 'BTC', 'free' => '1.5', 'locked' => '0.5']],
        ]);
        $balances = app(DexSpotBalance::class)->read($this->exchange('aster'));
        $this->assertSame(2.0, $balances[0]['walletBalance']);
        $this->assertSame(1.5, $balances[0]['transferBalance']);
    }

    public function test_lighter_balance_preserves_asset_amounts_without_inventing_available_balance(): void
    {
        Http::fake(['mainnet.zklighter.elliot.ai/*' => Http::response(['code' => 200, 'accounts' => [[
            'account_index' => 123, 'available_balance' => '10', 'collateral' => '10', 'total_asset_value' => '12',
            'assets' => [['symbol' => 'ETH', 'balance' => '2']], 'positions' => [],
        ]]])]);
        $balances = app(DexSpotBalance::class)->read($this->exchange('lighter'));
        $this->assertSame('ETH', $balances[0]['currency']);
        $this->assertSame(2.0, $balances[0]['walletBalance']);
        $this->assertNull($balances[0]['transferBalance']);
    }

    public function test_aster_updates_order_fills_and_status(): void
    {
        $order = $this->order(['order_id' => '12']);
        $this->mock(SignedTradingTransport::class)->shouldReceive('execute')->once()
            ->withArgs(fn ($exchange, $operation, $parameters) => $operation === 'spot_get_order' && $parameters['orderId'] === '12')
            ->andReturn(['orderId' => 12, 'symbol' => 'BTCUSDT', 'clientOrderId' => '42', 'status' => 'FILLED',
                'executedQty' => '2', 'cummulativeQuoteQty' => '40']);
        $this->assertTrue(app(DexSpotOrderSynchronizer::class)->sync($order, $this->exchange('aster')));
        $this->assertSame('Filled', $order->fresh()->status);
        $this->assertSame('20.0000000000', $order->fresh()->executed_price);
    }

    public function test_lighter_matches_client_and_market_before_updating(): void
    {
        $order = $this->order(['symbol' => 'ETH/USDC', 'raw_response' => ['market_index' => 3]]);
        $this->mock(SignedTradingTransport::class)->shouldReceive('execute')->once()->andReturn(['orders' => [
            ['client_order_index' => 42, 'market_index' => 4, 'order_index' => 99, 'status' => 'filled'],
            ['client_order_index' => 42, 'market_index' => 3, 'order_index' => 10, 'status' => 'open', 'filled_base_amount' => '0.25'],
        ]]);
        $this->assertTrue(app(DexSpotOrderSynchronizer::class)->sync($order, $this->exchange('lighter')));
        $this->assertSame('PartiallyFilled', $order->fresh()->status);
        $this->assertSame('10', $order->fresh()->order_id);
    }
}
