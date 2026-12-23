<?php

namespace Tests\Feature;

use App\Services\ThreeTrendLines\SimulatedOrderStore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class SimulatedOrderStoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.simulation_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('simulation_test');
        Schema::create('users', function (Blueprint $table) { $table->id(); });
        DB::table('users')->insert([['id' => 1], ['id' => 2]]);
        Schema::create('strategy_trend_lines', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->string('symbol'); $table->string('shape_type');
            $table->decimal('start_price'); $table->decimal('end_price');
        });
        DB::table('strategy_trend_lines')->insert([
            ['id' => 1, 'user_id' => 1, 'symbol' => 'BTCUSDT', 'shape_type' => 'trade_zone', 'start_price' => 90, 'end_price' => 110],
            ['id' => 2, 'user_id' => 1, 'symbol' => 'BTCUSDT', 'shape_type' => 'trade_zone', 'start_price' => 90, 'end_price' => 110],
        ]);
        Schema::create('chart_simulated_accounts', function (Blueprint $table) {
            $table->id(); $table->integer('user_id')->unique(); $table->decimal('balance', 24, 8); $table->timestamps();
        });
        Schema::create('chart_simulated_orders', function (Blueprint $table) {
            $table->id(); $table->integer('account_id'); $table->integer('trend_line_id')->nullable()->unique();
            $table->string('symbol'); $table->string('side'); $table->string('status');
            $table->decimal('risk_percent'); $table->decimal('risk_amount'); $table->decimal('last_price'); $table->longText('state'); $table->timestamps();
        });
    }

    public function test_orders_reserve_remaining_balance_and_settle_once(): void
    {
        $store = app(SimulatedOrderStore::class);
        $first = $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 100]]);
        $store->create(1, 2, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 100]]);
        $this->assertEqualsWithDelta(90, (float) DB::table('chart_simulated_orders')->where('trend_line_id', 2)->value('risk_amount'), 0.000001);

        $store->advance(1, $first['id'], 95);
        $store->close(1, $first['id'], 110);
        $store->close(1, $first['id'], 110);
        $this->assertEqualsWithDelta(1050, (float) DB::table('chart_simulated_accounts')->where('user_id', 1)->value('balance'), 0.000001);
    }

    public function test_order_cannot_exceed_directional_limit(): void
    {
        $store = app(SimulatedOrderStore::class);
        $store->create(1, 1, 'BTCUSDT', 'buy', 20, null, 110, 80, 120, [['price' => 100, 'volume' => 100]]);
        $this->expectException(InvalidArgumentException::class);
        $store->create(1, 2, 'BTCUSDT', 'buy', 11, null, 110, 80, 120, [['price' => 100, 'volume' => 100]]);
    }

    public function test_a_user_cannot_create_an_order_for_another_users_zone(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(SimulatedOrderStore::class)->create(2, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 100]]);
    }

    public function test_snapshot_is_scoped_to_the_account_owner(): void
    {
        $store = app(SimulatedOrderStore::class);
        $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 100]]);
        $this->assertCount(1, $store->snapshot(1)['orders']);
        $this->assertSame(['balance' => 1000.0, 'orders' => []], $store->snapshot(2));
    }

    public function test_candle_cursor_makes_settlement_idempotent(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 100]], '1m', 'bybit', 10);
        $candle = ['time' => 70, 'low' => 75, 'high' => 125, 'close' => 85];
        $store->advanceCandle(1, $order['id'], $candle);
        $store->advanceCandle(1, $order['id'], $candle);
        $this->assertEquals(900, DB::table('chart_simulated_accounts')->where('user_id', 1)->value('balance'));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame(70, $state['last_candle_time']);
        $this->assertSame('stop_loss', $state['close_reason']);
    }

    public function test_reconciliation_replays_multiple_pages_of_closed_candles_once(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(400));
        $store = app(SimulatedOrderStore::class);
        $order = $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 100]], '1m', 'bybit', 60);
        $chart = \Mockery::mock(\App\Http\Controllers\FuturesController::class);
        $chart->shouldReceive('marketChartData')->twice()->andReturnUsing(static function ($request) {
            $older = $request->input('before') !== null;
            $candles = $older
                ? [['time' => 60, 'low' => 105, 'high' => 115, 'close' => 110], ['time' => 120, 'low' => 95, 'high' => 115, 'close' => 100]]
                : [['time' => 180, 'low' => 95, 'high' => 125, 'close' => 120], ['time' => 240, 'low' => 100, 'high' => 125, 'close' => 120]];
            return response()->json(['data' => ['exchange' => 'bybit', 'timeframe' => '1m', 'candles' => $candles, 'has_more' => !$older]]);
        });
        $this->app->instance(\App\Http\Controllers\FuturesController::class, $chart);
        $user = new \App\Models\User();
        $user->id = 1;
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame(180, $state['last_candle_time']);
        $this->assertSame('take_profit', $state['close_reason']);
        $this->assertEquals(1100, DB::table('chart_simulated_accounts')->where('user_id', 1)->value('balance'));
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $this->travelBack();
    }

    public function test_reconciliation_does_not_skip_missing_history(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(400));
        $store = app(SimulatedOrderStore::class);
        $order = $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 100]], '1m', 'bybit', 60);
        $chart = \Mockery::mock(\App\Http\Controllers\FuturesController::class);
        $chart->shouldReceive('marketChartData')->once()->andReturn(response()->json(['data' => [
            'exchange' => 'bybit', 'timeframe' => '1m', 'has_more' => false,
            'candles' => [['time' => 240, 'low' => 75, 'high' => 125, 'close' => 85]],
        ]]));
        $this->app->instance(\App\Http\Controllers\FuturesController::class, $chart);
        $user = new \App\Models\User(); $user->id = 1;
        $this->assertCount(1, app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame(60, $state['last_candle_time']);
        $this->assertSame('open', $state['status']);
        $this->travelBack();
    }

    public function test_disabling_orders_cancels_pending_entries_but_keeps_filled_position(): void
    {
        Schema::create('chart_trading_preferences', function (Blueprint $table) { $table->integer('user_id')->primary(); $table->boolean('orders_enabled'); $table->timestamps(); });
        $store = app(SimulatedOrderStore::class);
        $order = $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 50], ['price' => 90, 'volume' => 50]]);
        $store->advance(1, $order['id'], 95);
        app(\App\Services\ThreeTrendLines\ChartTradingSessions::class)->setEnabled(1, false);
        $row = DB::table('chart_simulated_orders')->where('id', $order['id'])->first();
        $state = json_decode($row->state, true);
        $this->assertSame('open', $row->status);
        $this->assertSame('filled', $state['entries'][0]['status']);
        $this->assertSame('cancelled', $state['entries'][1]['status']);
        $paused = $store->advanceCandle(1, $order['id'], ['time' => 70, 'low' => 75, 'high' => 125, 'close' => 85]);
        $this->assertSame('open', $paused['status']);
        $this->assertSame('filled', $paused['entries'][0]['status']);
        $user = new \App\Models\User(); $user->id = 1;
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        app(\App\Services\ThreeTrendLines\ChartTradingSessions::class)->setEnabled(1, true);
        $resumed = $store->advanceCandle(1, $order['id'], ['time' => 70, 'low' => 75, 'high' => 125, 'close' => 85]);
        $this->assertSame('stop_loss', $resumed['close_reason']);
    }

    public function test_fees_are_charged_on_fill_and_close_and_sizing_includes_them(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 100]], '1m', 'bybit', 10, 0.002, 0.006);
        $quantity = 4.83;
        $this->assertEquals($quantity, $order['state']['entries'][0]['quantity']);
        $store->advanceCandle(1, $order['id'], ['time' => 70, 'low' => 95, 'high' => 110, 'close' => 100]);
        $this->assertEqualsWithDelta(1000 - $quantity * 100 * 0.002, $store->snapshot(1)['balance'], 0.000001);
        $state = $store->advanceCandle(1, $order['id'], ['time' => 130, 'low' => 75, 'high' => 110, 'close' => 80]);
        $this->assertEqualsWithDelta(-$quantity * (20 + 100 * 0.002 + 80 * 0.006), $state['realized_profit'], 0.000001);
        $this->assertEqualsWithDelta(1000 + $state['realized_profit'], $store->snapshot(1)['balance'], 0.000001);
    }

    public function test_active_order_stop_must_stay_within_original_risk(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 100]]);
        $store->advance(1, $order['id'], 95);
        $store->updateStopLoss(1, 85);
        $this->assertEquals(85, $store->snapshot(1)['orders'][0]['state']['stop_loss']);
        $this->expectException(InvalidArgumentException::class);
        $store->updateStopLoss(1, 79);
    }

    public function test_pending_order_is_resized_when_stop_changes(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 50]], '1m', 'bybit', 10, 0.002, 0.006);
        $store->updateStopLoss(1, 90);
        $updated = $store->snapshot(1)['orders'][0];
        $this->assertSame($order['id'], $updated['id']);
        $this->assertEqualsWithDelta(4.64, $updated['state']['entries'][0]['quantity'], 0.0000001);
        $this->assertSame(10, $updated['state']['last_candle_time']);
    }

    public function test_partially_filled_order_keeps_quantities_and_limits_stop_risk(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 50], ['price' => 90, 'volume' => 50]]);
        $before = $store->advance(1, $order['id'], 95);
        $this->assertSame('filled', $before['entries'][0]['status']);
        $this->assertSame('pending', $before['entries'][1]['status']);
        $store->updateStopLoss(1, 85);
        $after = $store->snapshot(1)['orders'][0]['state'];
        $this->assertEquals($before['entries'][0]['quantity'], $after['entries'][0]['quantity']);
        $this->assertEquals($before['entries'][1]['quantity'], $after['entries'][1]['quantity']);
        $this->expectException(InvalidArgumentException::class);
        $store->updateStopLoss(1, 79);
    }

    public function test_score_adjusts_pending_volume_and_zero_prevents_fill(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->create(1, 1, 'BTCUSDT', 'buy', 10, 10, 110, 80, 120, [['price' => 100, 'volume' => 100]], '1m', 'bybit', 10, 0, 0, 4);
        $this->assertEqualsWithDelta(4, $order['state']['entries'][0]['quantity'], 0.000001);
        $store->applyScore(1, 1, 10, 6);
        $this->assertEqualsWithDelta(5.5, $store->snapshot(1)['orders'][0]['state']['entries'][0]['quantity'], 0.000001);
        $store->applyScore(1, 1, 10, 0);
        $paused = $store->advanceCandle(1, $order['id'], ['time' => 70, 'low' => 95, 'high' => 110, 'close' => 100]);
        $this->assertSame('pending', $paused['entries'][0]['status']);
        $store->applyScore(1, 1, 10, 5);
        $this->assertEqualsWithDelta(5, $store->snapshot(1)['orders'][0]['state']['entries'][0]['quantity'], 0.000001);
    }

    public function test_quantity_is_truncated_when_score_changes(): void
    {
        $store = app(SimulatedOrderStore::class);
        $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 100]], '1m', 'bybit', 10, 0.002, 0.006);
        $store->applyScore(1, 1, 10, 4);
        $this->assertEquals(3.86, $store->snapshot(1)['orders'][0]['state']['entries'][0]['quantity']);
    }

    public function test_quantity_below_one_hundredth_cannot_fill(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->create(1, 1, 'BTCUSDT', 'buy', 0.1, null, 110, 80, 120, [['price' => 100, 'volume' => 10]]);
        $this->assertEquals(0, $order['state']['entries'][0]['quantity']);
        $this->assertTrue($order['state']['entries'][0]['score_disabled']);
        $state = $store->advance(1, $order['id'], 95);
        $this->assertSame('pending', $state['entries'][0]['status']);
    }

    public function test_exact_hundredth_is_not_lost_to_floating_point_error(): void
    {
        $order = app(SimulatedOrderStore::class)->create(1, 1, 'BTCUSDT', 'buy', 2.3, null, 110, 80, 120, [['price' => 100, 'volume' => 100]]);
        $this->assertEquals(1.15, $order['state']['entries'][0]['quantity']);
    }

    public function test_score_increase_can_exceed_default_but_not_directional_limit(): void
    {
        $store = app(SimulatedOrderStore::class);
        $store->create(1, 1, 'BTCUSDT', 'buy', 20, null, 110, 80, 120, [['price' => 100, 'volume' => 100]]);
        $store->create(1, 2, 'BTCUSDT', 'buy', 8, 8, 110, 80, 120, [['price' => 100, 'volume' => 100]], null, null, null, 0, 0, 10);
        $this->assertEquals(10, $store->snapshot(1)['orders'][1]['risk_percent']);
    }

    public function test_lower_score_does_not_change_filled_quantity(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->create(1, 1, 'BTCUSDT', 'buy', 10, null, 110, 80, 120, [['price' => 100, 'volume' => 50], ['price' => 90, 'volume' => 50]]);
        $filled = $store->advance(1, $order['id'], 95);
        $store->applyScore(1, 1, 10, 1);
        $state = $store->snapshot(1)['orders'][0]['state'];
        $this->assertEquals($filled['entries'][0]['quantity'], $state['entries'][0]['quantity']);
        $this->assertTrue($state['entries'][1]['score_disabled']);
        $store->applyScore(1, 1, 10, 5);
        $restored = $store->snapshot(1)['orders'][0]['state'];
        $this->assertEqualsWithDelta($filled['entries'][1]['quantity'], $restored['entries'][1]['quantity'], 0.000001);
    }
}
