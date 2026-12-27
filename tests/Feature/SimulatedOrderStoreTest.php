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
        Schema::create('chart_simulated_accounts', function (Blueprint $table) {
            $table->id(); $table->integer('user_id')->unique(); $table->decimal('balance', 24, 8); $table->timestamps();
        });
        Schema::create('chart_simulated_orders', function (Blueprint $table) {
            $table->id(); $table->integer('account_id');
            $table->string('symbol'); $table->string('side'); $table->string('status');
            $table->decimal('risk_percent'); $table->decimal('risk_amount'); $table->decimal('last_price'); $table->longText('state'); $table->timestamps();
        });
        Schema::create('prices', function (Blueprint $table) { $table->id(); $table->string('exchange'); $table->string('market'); $table->string('timeframe'); $table->dateTime('timestamp'); $table->decimal('open'); $table->decimal('high'); $table->decimal('low'); $table->decimal('price'); $table->string('source'); $table->boolean('is_confirmed'); $table->timestamps(); });
    }

    private function seedFreshCandle(string $exchange = 'bybit'): void
    {
        DB::table('prices')->insert(['exchange'=>$exchange,'market'=>'BTCUSDT','timeframe'=>'1m','timestamp'=>gmdate('Y-m-d H:i:s', intdiv(now()->timestamp, 60) * 60 - 60),'open'=>110,'high'=>115,'low'=>105,'price'=>110,'source'=>'test','is_confirmed'=>true]);
    }

    public function test_independent_order_has_one_entry(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, 5, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $this->assertCount(1, $order['state']['entries']);
        $this->assertSame(100.0, $order['state']['entries'][0]['price']);
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame('pending', $state['entries'][0]['status']);
        $this->assertSame(60, $state['last_candle_time']);
    }

    public function test_wrong_side_pauses_buy_and_sell_within_three_minutes_and_requires_user_action(): void
    {
        $store = app(SimulatedOrderStore::class);
        foreach (['buy', 'sell'] as $index => $side) {
            $user = $index + 1;
            $order = $store->createIndependent($user, 'BTCUSDT', $side, 5, null, $side === 'buy' ? 110 : 90, 100, $side === 'buy' ? 90 : 110, $side === 'buy' ? 120 : 80, 600, 1200, '5m', 'bybit', 300, 0, 0, ['score' => 5]);
            $safe = $store->advanceIndependentCandle($user, $order['id'], ['time' => 300, 'open' => 100, 'high' => 101, 'low' => 99, 'close' => 100], [], [], []);
            $this->assertArrayNotHasKey('wrong_side', $safe);
            $paused = $store->advanceIndependentCandle($user, $order['id'], ['time' => 360, 'open' => 100, 'high' => 101, 'low' => 99, 'close' => 100], [], [], []);
            $this->assertSame(360, $paused['wrong_side']['time']);
            $this->assertSame('pending', $paused['entries'][0]['status']);
            $stillPaused = $store->advanceIndependentCandle($user, $order['id'], ['time' => 420, 'open' => 100, 'high' => 101, 'low' => 99, 'close' => 100], [], [], []);
            $this->assertSame(360, $stillPaused['last_candle_time']);
            $store->resumeWrongSide($user, $order['id'], 360);
            $resumed = $store->advanceIndependentCandle($user, $order['id'], ['time' => 420, 'open' => $side === 'buy' ? 110 : 90, 'high' => 110, 'low' => 90, 'close' => $side === 'buy' ? 110 : 90], [], [], []);
            $this->assertArrayNotHasKey('wrong_side', $resumed);
            $this->assertSame(420, $resumed['last_candle_time']);
        }
    }

    public function test_wrong_side_at_start_pauses_before_filling(): void
    {
        $store = app(SimulatedOrderStore::class);
        foreach (['buy', 'sell'] as $index => $side) {
            $user = $index + 1;
            $order = $store->createIndependent($user, 'BTCUSDT', $side, 5, null, $side === 'buy' ? 110 : 90, 100, $side === 'buy' ? 90 : 110, $side === 'buy' ? 120 : 80, 600, 1200, '1m', 'bybit', 600, 0, 0, ['score' => 5]);
            $state = $store->advanceIndependentCandle($user, $order['id'], ['time' => 600, 'open' => $side === 'buy' ? 99 : 101, 'high' => 105, 'low' => 95, 'close' => 100], [], [], []);
            $this->assertArrayHasKey('wrong_side', $state);
            $this->assertSame('pending', $state['entries'][0]['status']);
        }
    }

    public function test_entry_from_the_allowed_side_can_fill(): void
    {
        $store = app(SimulatedOrderStore::class);
        foreach (['buy', 'sell'] as $index => $side) {
            $user = $index + 1;
            $order = $store->createIndependent($user, 'BTCUSDT', $side, 5, null, $side === 'buy' ? 110 : 90, 100, $side === 'buy' ? 90 : 110, $side === 'buy' ? 120 : 80, 600, 1200, '1m', 'bybit', 600, 0, 0, ['score' => 5]);
            $state = $store->advanceIndependentCandle($user, $order['id'], ['time' => 600, 'open' => $side === 'buy' ? 101 : 99, 'high' => 105, 'low' => 95, 'close' => 100], [], [], []);
            $this->assertArrayNotHasKey('wrong_side', $state);
            $this->assertSame('filled', $state['entries'][0]['status']);
        }
    }

    public function test_order_pause_can_only_be_resumed_by_its_owner_with_current_warning(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'sell', 5, null, 90, 100, 110, 80, 600, 1200, '1m', 'bybit', 420, 0, 0, ['score' => 5]);
        $store->advanceIndependentCandle(1, $order['id'], ['time' => 420, 'open' => 99, 'high' => 101, 'low' => 99, 'close' => 100], [], [], []);
        try { $store->resumeWrongSide(2, $order['id'], 420); $this->fail('Another user must not resume this order.'); } catch (InvalidArgumentException $exception) { $this->assertStringContainsString('not found', $exception->getMessage()); }
        try { $store->resumeWrongSide(1, $order['id'], 360); $this->fail('An outdated warning must not resume this order.'); } catch (InvalidArgumentException $exception) { $this->assertStringContainsString('changed', $exception->getMessage()); }
        $this->assertArrayHasKey('wrong_side', $store->snapshot(1)['orders'][0]['state']);
    }

    public function test_independent_orders_share_risk_and_remain_scoped_to_the_owner(): void
    {
        $store = app(SimulatedOrderStore::class);
        $store->createIndependent(1, 'BTCUSDT', 'buy', 20, 20, 110, 100, 90, 120, 600, 1200, '1m', 'bybit', 420, 0, 0, ['score' => 5]);
        $this->assertCount(1, $store->snapshot(1)['orders']);
        $this->assertCount(0, $store->snapshot(2)['orders']);
        $this->expectException(InvalidArgumentException::class);
        $store->createIndependent(1, 'BTCUSDT', 'sell', 11, 11, 90, 100, 110, 80, 600, 1200, '1m', 'bybit', 420, 0, 0, ['score' => 5]);
    }

    public function test_zero_score_independent_order_is_saved_disabled(): void
    {
        $order = app(SimulatedOrderStore::class)->createIndependent(1, 'BTCUSDT', 'sell', 5, null, 90, 100, 110, 80, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 0]);
        $this->assertTrue($order['state']['entries'][0]['score_disabled']);
        $this->assertEquals(0, $order['state']['entries'][0]['quantity']);
        $this->assertGreaterThan(0, $order['state']['entries'][0]['score_base_quantity']);
    }

    public function test_drawing_priority_changes_on_edit_but_not_score_refresh(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(60));
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $this->assertEquals(60000, $order['state']['drawing_updated_at']);
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(120));
        $expected = ['symbol' => 'BTCUSDT', 'timeframe' => '1m', 'exchange' => 'bybit', 'strategy' => 1, 'side' => 'buy', 'entry' => 100, 'stop_loss' => 90, 'take_profit' => 120];
        $rescored = $store->refreshIndependentScore(1, $order['id'], 0, $expected, ['score' => 2]);
        $this->assertEquals(60000, $rescored['drawing_updated_at']);
        $updated = $store->updateIndependent(1, $order['id'], 101, 90, 120, 60, 300, ['score' => 2]);
        $this->assertEquals(120000, $updated['drawing_updated_at']);
        $this->travelBack();
    }

    public function test_independent_order_is_rescored_atomically_before_each_candle(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $first = $store->advanceIndependentCandle(1, $order['id'], ['time' => 120, 'low' => 95, 'high' => 115, 'close' => 105], [], [], [['event_at' => 120, 'impact' => 'high']]);
        $this->assertEquals(0, $first['score']);
        $this->assertSame('pending', $first['entries'][0]['status']);
        $this->assertTrue($first['entries'][0]['score_disabled']);
        $this->assertSame(120, $first['score_candle_time']);
        $second = $store->advanceIndependentCandle(1, $order['id'], ['time' => 180, 'low' => 95, 'high' => 115, 'close' => 105], [], [], []);
        $this->assertGreaterThan(0, $second['score']);
        $this->assertSame('filled', $second['entries'][0]['status']);
        $this->assertSame(180, $second['score_candle_time']);
    }

    public function test_score_refresh_updates_reserved_risk_and_quantity_without_authorizing_candle_execution(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $expected = ['symbol' => 'BTCUSDT', 'timeframe' => '1m', 'exchange' => 'bybit', 'strategy' => 1, 'side' => 'buy', 'entry' => 100, 'stop_loss' => 90, 'take_profit' => 120];
        $disabled = $store->refreshIndependentScore(1, $order['id'], 0, $expected, ['score' => 0]);
        $this->assertTrue($disabled['entries'][0]['score_disabled']);
        $this->assertEquals(0, $disabled['entries'][0]['quantity']);
        $this->assertEquals(0, DB::table('chart_simulated_orders')->where('id', $order['id'])->value('risk_percent'));
        $enabled = $store->refreshIndependentScore(1, $order['id'], 1, $expected, ['score' => 2.5]);
        $this->assertFalse($enabled['entries'][0]['score_disabled']);
        $this->assertEquals(2.5, $enabled['entries'][0]['quantity']);
        $this->assertEquals(2.5, DB::table('chart_simulated_orders')->where('id', $order['id'])->value('risk_percent'));
        $this->assertNull($enabled['score_candle_time']);
        try {
            $store->refreshIndependentScore(1, $order['id'], 0, $expected, ['score' => 5]);
            $this->fail('An older score must not replace a newer one.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('changed', $exception->getMessage());
        }
    }

    public function test_independent_score_refresh_preserves_filled_volume_and_respects_opposite_risk(): void
    {
        $store = app(SimulatedOrderStore::class);
        $filled = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $state = $store->advanceIndependentCandle(1, $filled['id'], ['time' => 120, 'low' => 95, 'high' => 115, 'close' => 105], [], [], []);
        $quantity = $state['entries'][0]['quantity'];
        $expected = ['symbol' => 'BTCUSDT', 'timeframe' => '1m', 'exchange' => 'bybit', 'strategy' => 1, 'side' => 'buy', 'entry' => 100, 'stop_loss' => 90, 'take_profit' => 120];
        $state = $store->refreshIndependentScore(1, $filled['id'], $state['score_revision'], $expected, ['score' => 0]);
        $this->assertSame('filled', $state['entries'][0]['status']);
        $this->assertEquals($quantity, $state['entries'][0]['quantity']);
        $this->assertGreaterThan(0, DB::table('chart_simulated_orders')->where('id', $filled['id'])->value('risk_percent'));
        $store->createIndependent(1, 'BTCUSDT', 'sell', 24, 24, 90, 100, 120, 80, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $pending = $store->createIndependent(1, 'BTCUSDT', 'buy', 1, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 0]);
        $updated = $store->refreshIndependentScore(1, $pending['id'], 0, $expected, ['score' => 5]);
        $this->assertGreaterThan(0, $updated['entries'][0]['quantity']);
        $this->assertLessThanOrEqual(30, (float) DB::table('chart_simulated_orders')->where('status', 'open')->sum('risk_percent'));
    }

    public function test_zero_score_order_expires_only_when_its_width_enters_history(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 240, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $news = [['event_at' => 120, 'impact' => 'high']];
        $first = $store->advanceIndependentCandle(1, $order['id'], ['time' => 120, 'low' => 95, 'high' => 115, 'close' => 105], [], [], $news);
        $this->assertSame('pending', $first['entries'][0]['status']);
        $this->assertTrue(DB::table('chart_simulated_orders')->where('id', $order['id'])->exists());
        $last = $store->advanceIndependentCandle(1, $order['id'], ['time' => 180, 'low' => 95, 'high' => 115, 'close' => 105], [], [], $news);
        $this->assertSame('expired', $last['status']);
        $this->assertSame('cancelled', $last['entries'][0]['status']);
        $this->assertDatabaseHas('chart_simulated_orders', ['id' => $order['id'], 'status' => 'expired', 'risk_amount' => 0]);
        $this->assertSame('expired', $store->snapshot(1)['history'][0]['status']);
        $this->assertEquals(1000, $store->snapshot(1)['balance']);
    }

    public function test_pending_order_consumes_elapsed_width_and_rescores_remaining_start(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 80, 120, 180, 360, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $trendZones = [['direction'=>'buy', 'start_time'=>60, 'end_time'=>210, 'lower_start'=>90, 'lower_end'=>90, 'upper_start'=>110, 'upper_end'=>110]];
        $before = $store->advanceIndependentCandle(1, $order['id'], ['time'=>120, 'low'=>95, 'high'=>105, 'close'=>101], [], $trendZones, []);
        $this->assertSame('pending', $before['entries'][0]['status']);
        $this->assertSame(180, $before['start_time']);
        $first = $store->advanceIndependentCandle(1, $order['id'], ['time'=>180, 'low'=>90, 'high'=>99, 'close'=>98], [], $trendZones, []);
        $this->assertSame(240, $first['start_time']);
        $this->assertSame(240, $first['consumed_until']);
        $this->assertEquals(1, $first['score']);
        $this->assertSame('pending', $first['entries'][0]['status']);
        try {
            $store->updateIndependent(1, $order['id'], 100, 80, 120, 180, 360, ['score'=>1], 'buy', 240);
            $this->fail('Consumed width must not be restored by editing.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('cannot be moved', $exception->getMessage());
        }
        $second = $store->advanceIndependentCandle(1, $order['id'], ['time'=>240, 'low'=>90, 'high'=>99, 'close'=>98], [], [], []);
        $this->assertSame(300, $second['start_time']);
        $last = $store->advanceIndependentCandle(1, $order['id'], ['time'=>300, 'low'=>90, 'high'=>99, 'close'=>98], [], [], []);
        $this->assertSame('expired', $last['status']);
        $this->assertDatabaseHas('chart_simulated_orders', ['id' => $order['id'], 'status' => 'expired']);
    }

    public function test_filled_order_does_not_consume_or_expire(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 80, 120, 120, 180, '1m', 'bybit', 60, 0, 0, ['score'=>5]);
        $state = $store->advanceIndependentCandle(1, $order['id'], ['time'=>120, 'low'=>99, 'high'=>101, 'close'=>100], [], [], []);
        $this->assertSame('filled', $state['entries'][0]['status']);
        $this->assertSame(120, $state['start_time']);
        $this->assertTrue(DB::table('chart_simulated_orders')->where('id', $order['id'])->exists());
    }

    public function test_consumption_uses_one_minute_for_higher_timeframe_and_is_idempotent(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 80, 120, 600, 780, '5m', 'bybit', 300, 0, 0, ['score'=>5]);
        $candle = ['time'=>600, 'low'=>90, 'high'=>99, 'close'=>98];
        $first = $store->advanceIndependentCandle(1, $order['id'], $candle, [], [], []);
        $this->assertSame(660, $first['start_time']);
        $repeat = $store->advanceIndependentCandle(1, $order['id'], $candle, [], [], []);
        $this->assertSame(660, $repeat['start_time']);
        $this->assertSame($first['score_revision'], $repeat['score_revision']);
        $second = $store->advanceIndependentCandle(1, $order['id'], ['time'=>660, 'low'=>90, 'high'=>99, 'close'=>98], [], [], []);
        $this->assertSame(720, $second['start_time']);
        $last = $store->advanceIndependentCandle(1, $order['id'], ['time'=>720, 'low'=>90, 'high'=>99, 'close'=>98], [], [], []);
        $this->assertSame('expired', $last['status']);
    }

    public function test_higher_timeframe_order_executes_closed_one_minute_candles(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(780));
        $this->seedFreshCandle();
        Schema::create('economic_news', function (Blueprint $table) { $table->id(); $table->string('event'); $table->string('impact'); $table->dateTime('event_at'); });
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 80, 120, 600, 1200, '5m', 'bybit', 600, 0, 0, ['score'=>5]);
        $chart = \Mockery::mock(\App\Http\Controllers\FuturesController::class);
        $chart->shouldReceive('marketChartData')->once()->andReturnUsing(function ($request) {
            $this->assertSame('1m', $request->input('timeframe'));
            return response()->json(['data'=>['exchange'=>'bybit','timeframe'=>'1m','has_more'=>false,'candles'=>[
                ['time'=>600,'low'=>90,'high'=>99,'close'=>98], ['time'=>660,'low'=>99,'high'=>101,'close'=>100], ['time'=>720,'low'=>99,'high'=>101,'close'=>100], ['time'=>780,'low'=>99,'high'=>125,'close'=>120],
            ]]]);
        });
        $this->app->instance(\App\Http\Controllers\FuturesController::class, $chart);
        $analysis = \Mockery::mock(\App\Http\Controllers\ThreeTrendLineController::class);
        $analysis->shouldReceive('analysis')->once()->andReturnUsing(function ($request) {
            $this->assertSame('5m', $request->input('timeframe'));
            return response()->json(['data'=>['strategies'=>[['order_trade_zones'=>[], 'trend_line_zones'=>[]]]]]);
        });
        $this->app->instance(\App\Http\Controllers\ThreeTrendLineController::class, $analysis);
        $user = new \App\Models\User(); $user->id = 1;
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame('filled', $state['entries'][0]['status']);
        $this->assertSame('open', $state['status']);
        $this->assertSame(720, $state['last_candle_time']);
        $this->assertSame('5m', $state['timeframe']);
        $this->assertSame('1m', $state['tracking_timeframe']);
        $this->travelBack();
    }

    public function test_existing_higher_timeframe_cursor_does_not_replay_already_processed_minutes(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(660));
        $this->seedFreshCandle();
        Schema::create('economic_news', function (Blueprint $table) { $table->id(); $table->string('event'); $table->string('impact'); $table->dateTime('event_at'); });
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 80, 120, 300, 1200, '5m', 'bybit', 300, 0, 0, ['score'=>5]);
        $state = $order['state'];
        unset($state['tracking_timeframe'], $state['first_candle_pending']);
        DB::table('chart_simulated_orders')->where('id', $order['id'])->update(['state'=>json_encode($state)]);
        $chart = \Mockery::mock(\App\Http\Controllers\FuturesController::class);
        $chart->shouldReceive('marketChartData')->once()->andReturn(response()->json(['data'=>['exchange'=>'bybit','timeframe'=>'1m','has_more'=>false,'candles'=>[
            ['time'=>480,'low'=>99,'high'=>101,'close'=>100], ['time'=>540,'low'=>99,'high'=>101,'close'=>100], ['time'=>600,'low'=>90,'high'=>99,'close'=>98],
        ]]]));
        $this->app->instance(\App\Http\Controllers\FuturesController::class, $chart);
        $analysis = \Mockery::mock(\App\Http\Controllers\ThreeTrendLineController::class);
        $analysis->shouldReceive('analysis')->once()->andReturn(response()->json(['data'=>['strategies'=>[['order_trade_zones'=>[], 'trend_line_zones'=>[]]]]]));
        $this->app->instance(\App\Http\Controllers\ThreeTrendLineController::class, $analysis);
        $user = new \App\Models\User(); $user->id = 1;
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame('pending', $state['entries'][0]['status']);
        $this->assertSame(600, $state['last_candle_time']);
        $this->assertSame(660, $state['start_time']);
        $this->assertSame('1m', $state['tracking_timeframe']);
        $this->travelBack();
    }

    public function test_unprocessed_higher_timeframe_order_starts_from_creation_minute(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(730));
        Schema::create('economic_news', function (Blueprint $table) { $table->id(); $table->string('event'); $table->string('impact'); $table->dateTime('event_at'); });
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 80, 120, 600, 1200, '5m', 'bybit', 600, 0, 0, ['score'=>5]);
        $state = $order['state'];
        unset($state['tracking_timeframe']);
        DB::table('chart_simulated_orders')->where('id', $order['id'])->update(['state'=>json_encode($state)]);
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(780));
        $this->seedFreshCandle();
        $chart = \Mockery::mock(\App\Http\Controllers\FuturesController::class);
        $chart->shouldReceive('marketChartData')->once()->andReturn(response()->json(['data'=>['exchange'=>'bybit','timeframe'=>'1m','has_more'=>false,'candles'=>[
            ['time'=>600,'low'=>99,'high'=>101,'close'=>100], ['time'=>660,'low'=>99,'high'=>101,'close'=>100], ['time'=>720,'low'=>90,'high'=>99,'close'=>98],
        ]]]));
        $this->app->instance(\App\Http\Controllers\FuturesController::class, $chart);
        $analysis = \Mockery::mock(\App\Http\Controllers\ThreeTrendLineController::class);
        $analysis->shouldReceive('analysis')->once()->andReturn(response()->json(['data'=>['strategies'=>[['order_trade_zones'=>[], 'trend_line_zones'=>[]]]]]));
        $this->app->instance(\App\Http\Controllers\ThreeTrendLineController::class, $analysis);
        $user = new \App\Models\User(); $user->id = 1;
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame('pending', $state['entries'][0]['status']);
        $this->assertSame(720, $state['last_candle_time']);
        $this->assertSame(780, $state['start_time']);
        $this->travelBack();
    }

    public function test_higher_timeframe_zone_consumption_is_visible_only_after_its_candle_closes(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 80, 120, 600, 1800, '5m', 'bybit', 600, 0, 0, ['score'=>5]);
        $zones = [['id'=>1, 'direction'=>'buy', 'start_time'=>600, 'end_time'=>1800, 'lower'=>90, 'upper'=>110, 'base_score'=>5,
            'consumption_events'=>[['time'=>600, 'lower'=>90, 'upper'=>99]]]];
        $first = $store->advanceIndependentCandle(1, $order['id'], ['time'=>660, 'low'=>90, 'high'=>99, 'close'=>98], $zones, [], []);
        $this->assertEquals(6, $first['score']);
        $this->assertSame(1, $first['score_revision']);
        $last = $store->advanceIndependentCandle(1, $order['id'], ['time'=>840, 'low'=>90, 'high'=>99, 'close'=>98], $zones, [], []);
        $this->assertEquals(1, $last['score']);
        $this->assertSame(2, $last['score_revision']);
    }

    public function test_independent_order_requires_the_candle_to_touch_its_entry(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 80, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $state = $store->advanceIndependentCandle(1, $order['id'], ['time' => 120, 'low' => 90, 'high' => 99, 'close' => 98], [], [], []);
        $this->assertSame('pending', $state['entries'][0]['status']);
        $state = $store->advanceIndependentCandle(1, $order['id'], ['time' => 180, 'low' => 99, 'high' => 100, 'close' => 99], [], [], []);
        $this->assertSame('filled', $state['entries'][0]['status']);
    }

    public function test_independent_order_edit_recalculates_size_and_invalidates_old_candle_score(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $updated = $store->updateIndependent(1, $order['id'], 100, 80, 120, 60, 360, ['score' => 5]);
        $this->assertSame(360, $updated['end_time']);
        $this->assertEquals(2.5, $updated['entries'][0]['quantity']);
        $this->assertNull($updated['score_candle_time']);
        $this->expectException(InvalidArgumentException::class);
        $store->updateIndependent(2, $order['id'], 100, 80, 120, 60, 360, ['score' => 5]);
    }

    public function test_pending_independent_order_can_change_direction(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $updated = $store->updateIndependent(1, $order['id'], 100, 110, 80, 60, 300, ['score' => 3], 'sell');
        $this->assertSame('sell', $updated['side']);
        $this->assertSame('sell', DB::table('chart_simulated_orders')->where('id', $order['id'])->value('side'));
        $this->assertNull($updated['score_candle_time']);
        $this->assertGreaterThan(0, $updated['entries'][0]['quantity']);
    }

    public function test_order_move_cannot_start_before_creation_or_current_candle_whichever_is_earlier(): void
    {
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 180, 300, '1m', 'bybit', 120, 0, 0, ['score' => 5]);
        $moved = $store->updateIndependent(1, $order['id'], 101, 91, 121, 120, 240, ['score' => 5], 'buy', 120);
        $this->assertSame(120, $moved['start_time']);
        $this->assertSame(180, $moved['initial_start_time']);
        $moved = $store->updateIndependent(1, $order['id'], 101, 91, 121, 180, 300, ['score' => 5], 'buy', 240);
        $this->assertSame(180, $moved['start_time']);
        $this->expectException(InvalidArgumentException::class);
        $store->updateIndependent(1, $order['id'], 101, 91, 121, 179, 299, ['score' => 5], 'buy', 240);
    }

    public function test_background_reconciliation_scores_and_fills_independent_order_once(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(240));
        $this->seedFreshCandle();
        Schema::create('economic_news', function (Blueprint $table) { $table->id(); $table->string('event'); $table->string('impact'); $table->dateTime('event_at'); });
        $store = app(SimulatedOrderStore::class);
        $order = $store->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $chart = \Mockery::mock(\App\Http\Controllers\FuturesController::class);
        $chart->shouldReceive('marketChartData')->twice()->andReturn(response()->json(['data' => [
            'exchange' => 'bybit', 'timeframe' => '1m', 'has_more' => false,
            'candles' => [['time' => 60, 'low' => 105, 'high' => 115, 'close' => 110], ['time' => 120, 'low' => 99, 'high' => 110, 'close' => 105]],
        ]]));
        $this->app->instance(\App\Http\Controllers\FuturesController::class, $chart);
        $analysis = \Mockery::mock(\App\Http\Controllers\ThreeTrendLineController::class);
        $analysis->shouldReceive('analysis')->once()->andReturn(response()->json(['data' => ['strategies' => [['order_trade_zones' => [], 'trend_line_zones' => []]]]]));
        $this->app->instance(\App\Http\Controllers\ThreeTrendLineController::class, $analysis);
        $user = new \App\Models\User();
        $user->id = 1;
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame('filled', $state['entries'][0]['status']);
        $this->assertSame(120, $state['last_candle_time']);
        $this->assertSame(120, $state['score_candle_time']);
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $this->travelBack();
    }

    public function test_reconciliation_scores_against_zone_before_the_touching_candle(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(240));
        $this->seedFreshCandle();
        Schema::create('economic_news', function (Blueprint $table) { $table->id(); $table->string('event'); $table->string('impact'); $table->dateTime('event_at'); });
        DB::table('economic_news')->insert(['event' => 'test', 'impact' => 'high', 'event_at' => \Carbon\Carbon::createFromTimestampUTC(120)]);
        $order = app(SimulatedOrderStore::class)->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $candles = [
            ['time' => 60, 'open' => 120, 'low' => 105, 'high' => 121, 'close' => 108],
            ['time' => 120, 'open' => 108, 'low' => 99, 'high' => 110, 'close' => 105],
        ];
        $shape = ['id' => 1, 'shape_type' => 'trade_zone', 'start_price' => 90, 'end_price' => 110, 'start_time' => 60, 'end_time' => 300];
        $zones = app(\App\Services\ThreeTrendLines\OrderTradeZones::class)->evaluate(['shapes' => [$shape], 'candles' => $candles]);
        $chart = \Mockery::mock(\App\Http\Controllers\FuturesController::class);
        $chart->shouldReceive('marketChartData')->once()->andReturn(response()->json(['data' => ['exchange' => 'bybit', 'timeframe' => '1m', 'has_more' => false, 'candles' => $candles]]));
        $this->app->instance(\App\Http\Controllers\FuturesController::class, $chart);
        $analysis = \Mockery::mock(\App\Http\Controllers\ThreeTrendLineController::class);
        $analysis->shouldReceive('analysis')->once()->andReturn(response()->json(['data' => ['strategies' => [['order_trade_zones' => $zones, 'trend_line_zones' => []]]]]));
        $this->app->instance(\App\Http\Controllers\ThreeTrendLineController::class, $analysis);
        $user = new \App\Models\User(); $user->id = 1;
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame('filled', $state['entries'][0]['status']);
        $this->assertGreaterThan(0, $state['entries'][0]['quantity']);
        $this->travelBack();
    }

    public function test_background_reconciliation_reactivates_zero_score_order_before_touch(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(120));
        $this->seedFreshCandle();
        Schema::create('economic_news', function (Blueprint $table) { $table->id(); $table->string('event'); $table->string('impact'); $table->dateTime('event_at'); });
        DB::table('economic_news')->insert(['event' => 'test', 'impact' => 'high', 'event_at' => \Carbon\Carbon::createFromTimestampUTC(60)]);
        $order = app(SimulatedOrderStore::class)->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $candles = [['time' => 60, 'low' => 99, 'high' => 110, 'close' => 105], ['time' => 120, 'low' => 99, 'high' => 110, 'close' => 105]];
        $chart = \Mockery::mock(\App\Http\Controllers\FuturesController::class);
        $chart->shouldReceive('marketChartData')->twice()->andReturn(response()->json(['data' => ['exchange' => 'bybit', 'timeframe' => '1m', 'has_more' => false, 'candles' => $candles]]));
        $this->app->instance(\App\Http\Controllers\FuturesController::class, $chart);
        $analysis = \Mockery::mock(\App\Http\Controllers\ThreeTrendLineController::class);
        $analysis->shouldReceive('analysis')->twice()->andReturn(response()->json(['data' => ['strategies' => [['order_trade_zones' => [], 'trend_line_zones' => []]]]]));
        $this->app->instance(\App\Http\Controllers\ThreeTrendLineController::class, $analysis);
        $user = new \App\Models\User(); $user->id = 1;
        $service = app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class);
        $this->assertSame([], $service->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertTrue($state['entries'][0]['score_disabled']);
        $this->assertSame('pending', $state['entries'][0]['status']);
        DB::table('economic_news')->delete();
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(180));
        $this->seedFreshCandle();
        $this->assertSame([], $service->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame('filled', $state['entries'][0]['status']);
        $this->assertGreaterThan(0, $state['entries'][0]['quantity']);
        $this->travelBack();
    }

    public function test_registration_candle_is_processed_only_once_after_closing(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(119));
        $this->seedFreshCandle();
        Schema::create('economic_news', function (Blueprint $table) { $table->id(); $table->string('event'); $table->string('impact'); $table->dateTime('event_at'); });
        $order = app(SimulatedOrderStore::class)->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $chart = \Mockery::mock(\App\Http\Controllers\FuturesController::class);
        $chart->shouldReceive('marketChartData')->times(3)->andReturn(response()->json(['data' => ['exchange' => 'bybit', 'timeframe' => '1m', 'has_more' => false, 'candles' => [['time' => 60, 'low' => 99, 'high' => 110, 'close' => 105]]]]));
        $this->app->instance(\App\Http\Controllers\FuturesController::class, $chart);
        $analysis = \Mockery::mock(\App\Http\Controllers\ThreeTrendLineController::class);
        $analysis->shouldReceive('analysis')->once()->andReturn(response()->json(['data' => ['strategies' => [['order_trade_zones' => [], 'trend_line_zones' => []]]]]));
        $this->app->instance(\App\Http\Controllers\ThreeTrendLineController::class, $analysis);
        $user = new \App\Models\User(); $user->id = 1;
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame('pending', $state['entries'][0]['status']);
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(120));
        $this->seedFreshCandle();
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame('filled', $state['entries'][0]['status']);
        $this->assertSame(60, $state['score_candle_time']);
        $this->assertArrayNotHasKey('first_candle_pending', $state);
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $this->travelBack();
    }

    public function test_missing_candle_is_recovered_before_processing_the_order(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(300));
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            if (str_contains($request->url(), '/orderBooks')) return \Illuminate\Support\Facades\Http::response(['code' => 200, 'order_books' => [['symbol' => 'BTC', 'market_id' => 7, 'market_type' => 'perp', 'status' => 'active']]]);
            return \Illuminate\Support\Facades\Http::response(['code' => 200, 'c' => [['t' => 120000, 'o' => 110, 'h' => 115, 'l' => 105, 'c' => 110]]]);
        });
        $this->seedFreshCandle('lighter');
        Schema::create('economic_news', function (Blueprint $table) { $table->id(); $table->string('event'); $table->string('impact'); $table->dateTime('event_at'); });
        $order = app(SimulatedOrderStore::class)->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'lighter', 60, 0, 0, ['score' => 5]);
        $candles = [['time' => 60, 'low' => 105, 'high' => 115, 'close' => 110], ['time' => 180, 'low' => 105, 'high' => 115, 'close' => 110]];
        $chart = \Mockery::mock(\App\Http\Controllers\FuturesController::class);
        $chart->shouldReceive('marketChartData')->once()->andReturn(response()->json(['data' => ['exchange' => 'lighter', 'timeframe' => '1m', 'has_more' => false, 'candles' => $candles]]));
        $this->app->instance(\App\Http\Controllers\FuturesController::class, $chart);
        $analysis = \Mockery::mock(\App\Http\Controllers\ThreeTrendLineController::class);
        $analysis->shouldReceive('analysis')->once()->andReturn(response()->json(['data' => ['strategies' => [['order_trade_zones' => [], 'trend_line_zones' => []]]]]));
        $this->app->instance(\App\Http\Controllers\ThreeTrendLineController::class, $analysis);
        $user = new \App\Models\User(); $user->id = 1;
        $this->assertSame([], app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame(180, $state['last_candle_time']);
        $this->assertArrayNotHasKey('candle_gap', $state);
        $this->assertSame(2, DB::table('prices')->count());
        $this->travelBack();
    }

    public function test_missing_candle_can_be_ignored_only_after_recovery_fails(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(300));
        $this->seedFreshCandle();
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['retCode' => 0, 'result' => ['list' => []]])]);
        Schema::create('economic_news', function (Blueprint $table) { $table->id(); $table->string('event'); $table->string('impact'); $table->dateTime('event_at'); });
        $order = app(SimulatedOrderStore::class)->createIndependent(1, 'BTCUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $candles = [['time' => 60, 'low' => 105, 'high' => 115, 'close' => 110], ['time' => 180, 'low' => 105, 'high' => 115, 'close' => 110]];
        $chart = \Mockery::mock(\App\Http\Controllers\FuturesController::class);
        $chart->shouldReceive('marketChartData')->twice()->andReturn(response()->json(['data' => ['exchange' => 'bybit', 'timeframe' => '1m', 'has_more' => false, 'candles' => $candles]]));
        $this->app->instance(\App\Http\Controllers\FuturesController::class, $chart);
        $analysis = \Mockery::mock(\App\Http\Controllers\ThreeTrendLineController::class);
        $analysis->shouldReceive('analysis')->once()->andReturn(response()->json(['data' => ['strategies' => [['order_trade_zones' => [], 'trend_line_zones' => []]]]]));
        $this->app->instance(\App\Http\Controllers\ThreeTrendLineController::class, $analysis);
        $user = new \App\Models\User(); $user->id = 1;
        $service = app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class);
        $this->assertCount(1, $service->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame(120, $state['candle_gap']['time']);
        $this->assertSame(60, $state['last_candle_time']);
        $service->ignoreGap(1, $order['id'], 120);
        $this->assertSame([], $service->run($user));
        $state = json_decode(DB::table('chart_simulated_orders')->where('id', $order['id'])->value('state'), true);
        $this->assertSame(180, $state['last_candle_time']);
        $this->assertSame([120], $state['ignored_candle_gaps']);
        $this->assertArrayNotHasKey('candle_gap', $state);
        $this->travelBack();
    }


}
