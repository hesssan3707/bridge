<?php

namespace Tests\Feature;

use App\Models\UserExchange;
use App\Services\Exchanges\ExchangeApiServiceInterface;
use App\Services\Exchanges\FuturesOrderDispatch;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class FuturesOrderDispatchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.dispatch_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('dispatch_test');
        (require database_path('migrations/2026_12_16_000006_create_futures_order_dispatches_table.php'))->up();
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_exchange_id');
            $table->string('order_id')->nullable();
            $table->string('order_link_id')->nullable();
            $table->string('symbol');
            $table->timestamps();
        });
    }

    private function exchange(): UserExchange
    {
        $exchange = new UserExchange(['exchange_name' => 'bybit', 'is_active' => true]);
        $exchange->id = 1;
        return $exchange;
    }

    private function attributes(string $clientId): array
    {
        return ['user_exchange_id' => 1, 'symbol' => 'BTCUSDT', 'order_link_id' => $clientId];
    }

    public function test_successful_step_remains_saved_when_a_later_step_times_out(): void
    {
        $service = $this->mock(ExchangeApiServiceInterface::class);
        $service->shouldReceive('createOrder')->once()->andReturn(['orderId' => 'exchange-1']);
        $dispatch = app(FuturesOrderDispatch::class);
        $dispatch->dispatch($service, $this->exchange(), ['symbol' => 'BTCUSDT', 'orderLinkId' => 'first'], $this->attributes('first'));
        $service->shouldReceive('createOrder')->once()->andThrow(new RuntimeException('timeout'));
        try {
            $dispatch->dispatch($service, $this->exchange(), ['symbol' => 'BTCUSDT', 'orderLinkId' => 'second'], $this->attributes('second'));
            $this->fail('Timeout should be reported.');
        } catch (RuntimeException $exception) {
            $this->assertSame('timeout', $exception->getPrevious()->getMessage());
        }

        $this->assertDatabaseHas('orders', ['order_id' => 'exchange-1', 'order_link_id' => 'first']);
        $this->assertDatabaseHas('futures_order_dispatches', ['client_order_id' => 'second', 'state' => 'dispatching']);
        $this->expectExceptionMessage('unresolved outcome');
        $dispatch->dispatch($service, $this->exchange(), ['symbol' => 'BTCUSDT', 'orderLinkId' => 'third'], $this->attributes('third'));
    }

    public function test_accepted_response_remains_in_journal_if_local_order_cannot_be_saved(): void
    {
        $service = $this->mock(ExchangeApiServiceInterface::class);
        $service->shouldReceive('createOrder')->once()->andReturn(['orderId' => 'exchange-2']);
        try {
            app(FuturesOrderDispatch::class)->dispatch($service, $this->exchange(), ['symbol' => 'BTCUSDT', 'orderLinkId' => 'first'], ['symbol' => 'BTCUSDT']);
            $this->fail('Order insertion should fail.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertDatabaseHas('futures_order_dispatches', ['client_order_id' => 'first', 'exchange_order_id' => 'exchange-2', 'state' => 'accepted']);
        }
    }

    public function test_accepted_order_can_be_recovered_from_its_persisted_response(): void
    {
        $id = DB::table('futures_order_dispatches')->insertGetId([
            'user_exchange_id' => 1, 'is_demo' => false, 'symbol' => 'BTCUSDT', 'client_order_id' => 'first',
            'exchange_order_id' => 'exchange-2', 'state' => 'accepted', 'order_parameters' => '{}',
            'local_attributes' => json_encode($this->attributes('first')), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $order = app(FuturesOrderDispatch::class)->recoverAccepted($id);

        $this->assertSame('exchange-2', $order->order_id);
        $this->assertDatabaseHas('futures_order_dispatches', ['id' => $id, 'state' => 'recorded', 'local_order_id' => $order->id]);
    }
}
