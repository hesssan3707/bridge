<?php

namespace Tests\Feature;

use App\Http\Controllers\FuturesController;
use App\Http\Controllers\ThreeTrendLineController;
use App\Models\User;
use App\Services\ThreeTrendLines\ChartAnalysis;
use App\Services\ThreeTrendLines\Strategy;
use App\Services\ThreeTrendLines\StrategyOne;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ChartStrategyIsolationTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.chart_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('chart_test');
        Schema::create('markets', function (Blueprint $table) {
            $table->id(); $table->string('symbol'); $table->boolean('is_active');
        });
        Schema::create('strategy_trend_lines', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->integer('strategy_id')->default(1);
            $table->string('symbol'); $table->string('timeframe'); $table->string('shape_type');
            $table->boolean('auto_extend'); $table->integer('start_time'); $table->decimal('start_price');
            $table->unsignedBigInteger('initial_zone_start_time')->nullable();
            $table->integer('end_time'); $table->decimal('end_price'); $table->timestamps();
            $table->decimal('stop_loss_price', 24, 10)->nullable(); $table->decimal('take_profit_price', 24, 10)->nullable();
            $table->boolean('third_break_confirmed')->nullable(); $table->unsignedBigInteger('third_break_confirmed_at')->nullable(); $table->string('third_break_timeframe')->nullable();
            $table->decimal('manual_entry_one', 24, 10)->nullable(); $table->decimal('manual_entry_two', 24, 10)->nullable();
        });
        Schema::create('chart_trend_line_validations', function (Blueprint $table) {
            $table->id(); $table->integer('trend_line_id'); $table->string('exchange'); $table->string('timeframe');
            $table->string('geometry_hash'); $table->longText('quality'); $table->longText('input'); $table->longText('ignored_contacts'); $table->timestamps();
            $table->unique(['trend_line_id', 'exchange', 'timeframe']);
        });
        Schema::create('chart_trend_zone_formations', function (Blueprint $table) {
            $table->id(); $table->integer('first_line_id'); $table->integer('second_line_id'); $table->integer('third_line_id');
            $table->string('exchange'); $table->string('timeframe'); $table->string('direction'); $table->integer('formed_at'); $table->boolean('active')->default(true);
        });
        Schema::create('chart_trade_zone_exits', function (Blueprint $table) {
            $table->id(); $table->integer('trend_line_id'); $table->string('exchange'); $table->string('timeframe');
            $table->string('geometry_hash'); $table->integer('exited_at'); $table->string('direction')->nullable(); $table->timestamps();
            $table->unique(['trend_line_id', 'exchange', 'timeframe']);
        });
        Schema::create('chart_zone_expirations', function (Blueprint $table) {
            $table->id(); $table->integer('trend_line_id'); $table->string('exchange'); $table->string('direction');
            $table->boolean('stopped'); $table->integer('expired_at'); $table->integer('deletable_at');
        });
        Schema::create('economic_news', function (Blueprint $table) {
            $table->id(); $table->string('event'); $table->string('impact')->nullable(); $table->timestamp('event_at');
        });
        Schema::create('chart_stop_loss_risks', function (Blueprint $table) {
            $table->id(); $table->integer('trend_line_id'); $table->integer('user_id'); $table->string('symbol');
            $table->string('exchange'); $table->integer('strategy_id'); $table->integer('started_at'); $table->integer('ends_at');
            $table->unique(['trend_line_id', 'exchange']);
        });
        DB::table('markets')->insert(['symbol' => 'ETHUSDT', 'is_active' => true]);
        $this->user = new User();
        $this->user->id = 1;
        $this->user->email = 'hesssan3506@gmail.com';
        auth()->setUser($this->user);
        $strategy = new class implements Strategy {
            public function evaluate(array $context): array { return ['shape_ids' => array_column($context['shapes'], 'id')]; }
        };
        $this->app->instance(ChartAnalysis::class, new ChartAnalysis([1 => $strategy, 2 => $strategy]));
        $chart = \Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->andReturn(response()->json(['data' => ['candles' => [['time' => 10]]]]));
        $this->app->instance(FuturesController::class, $chart);
    }

    private function chartRequest(array $parameters): Request
    {
        $request = Request::create('/', 'GET', $parameters + ['timeframe' => '1m']);
        $request->setUserResolver(fn () => $this->user);
        return $request;
    }

    public function test_server_monitor_validates_shape_without_open_order(): void
    {
        Schema::create('chart_shape_monitoring_contexts', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->string('symbol'); $table->integer('strategy');
            $table->string('exchange'); $table->string('timeframe'); $table->timestamps();
            $table->unique(['user_id', 'symbol', 'strategy', 'exchange', 'timeframe']);
        });
        DB::table('strategy_trend_lines')->insert(['user_id' => 1, 'strategy_id' => 1, 'symbol' => 'ETHUSDT', 'timeframe' => 'all', 'shape_type' => 'trendline', 'auto_extend' => false, 'start_time' => 60, 'end_time' => 180, 'start_price' => 100, 'end_price' => 110]);
        DB::table('chart_shape_monitoring_contexts')->insert(['user_id' => 1, 'strategy' => 1, 'symbol' => 'ETHUSDT', 'exchange' => 'binance', 'timeframe' => '1m']);
        $chart = \Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->once()->with(\Mockery::on(fn ($request) => $request->attributes->get('chart_monitor_exchange') === 'binance'))
            ->andReturn(response()->json(['data' => ['exchange' => 'binance', 'timeframe' => '1m', 'has_more' => false, 'candles' => [
                ['time' => 60, 'open' => 101, 'high' => 102, 'low' => 100, 'close' => 101],
                ['time' => 120, 'open' => 106, 'high' => 107, 'low' => 105, 'close' => 106],
            ]]]));
        $this->app->instance(FuturesController::class, $chart);
        $this->app->instance(ChartAnalysis::class, new ChartAnalysis([1 => new StrategyOne()]));
        $this->assertSame([], app(\App\Services\ThreeTrendLines\ChartShapeMonitoring::class)->run($this->user));
        $this->assertDatabaseHas('chart_trend_line_validations', ['trend_line_id' => 1, 'exchange' => 'binance', 'timeframe' => '1m']);
    }

    public function test_order_score_is_calculated_on_the_server_for_the_requested_order(): void
    {
        $chart = \Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->once()->andReturn(response()->json(['data' => [
            'timeframe' => '1m', 'exchange' => 'bybit', 'candles' => [['time' => 10, 'close' => 100]], 'fees' => ['maker' => 0.001, 'taker' => 0.002],
        ]]));
        $this->app->instance(FuturesController::class, $chart);
        $controller = new class extends ThreeTrendLineController {
            public function analysis(Request $request, ChartAnalysis $analysis): \Illuminate\Http\JsonResponse
            {
                return response()->json(['data' => ['strategies' => [['zones' => [], 'trend_line_zones' => []]]]]);
            }
        };
        $request = Request::create('/', 'POST', [
            'symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 1, 'side' => 'buy',
            'entry' => 100, 'stop_loss' => 90, 'take_profit' => 120, 'score' => 999,
        ]);
        $request->setUserResolver(fn () => $this->user);
        $response = $controller->orderScore($request, app(ChartAnalysis::class));
        $this->assertSame(200, $response->getStatusCode());
        $details = $response->getData(true)['data'];
        $this->assertEquals(1, $details['score']);
        $this->assertEquals(2, $details['raw_ratio']);
        $this->assertLessThan(2, $details['fee_adjusted_ratio']);
    }

    public function test_order_score_refresh_persists_sizing_and_rejects_old_revisions(): void
    {
        Schema::create('users', function (Blueprint $table) { $table->id(); });
        Schema::create('chart_simulated_accounts', function (Blueprint $table) { $table->id(); $table->integer('user_id')->unique(); $table->decimal('balance', 24, 8); $table->timestamps(); });
        Schema::create('chart_simulated_orders', function (Blueprint $table) {
            $table->id(); $table->integer('account_id'); $table->integer('trend_line_id')->nullable()->unique(); $table->string('symbol'); $table->string('side'); $table->string('status');
            $table->decimal('risk_percent'); $table->decimal('risk_amount'); $table->decimal('last_price'); $table->longText('state'); $table->timestamps();
        });
        DB::table('users')->insert(['id' => 1]);
        $order = app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->createIndependent(1, 'ETHUSDT', 'buy', 5, null, 110, 100, 90, 120, 60, 300, '1m', 'bybit', 60, 0, 0, ['score' => 5]);
        $chart = \Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->twice()->andReturn(response()->json(['data' => [
            'timeframe' => '1m', 'exchange' => 'bybit', 'candles' => [['time' => 60, 'close' => 110]], 'fees' => ['maker' => 0, 'taker' => 0],
        ]]));
        $this->app->instance(FuturesController::class, $chart);
        $controller = new class extends ThreeTrendLineController {
            public function analysis(Request $request, ChartAnalysis $analysis): \Illuminate\Http\JsonResponse
            {
                return response()->json(['data' => ['strategies' => [['zones' => [], 'trend_line_zones' => []]]]]);
            }
        };
        $request = Request::create('/', 'POST', [
            'symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 1, 'side' => 'buy', 'entry' => 100,
            'stop_loss' => 90, 'take_profit' => 120, 'order_id' => $order['id'], 'score_revision' => 0,
        ]);
        $request->setUserResolver(fn () => $this->user);
        $response = $controller->orderScore($request, app(ChartAnalysis::class));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertEquals(1, $response->getData(true)['order_state']['entries'][0]['quantity']);
        $this->assertEquals(1, DB::table('chart_simulated_orders')->where('id', $order['id'])->value('risk_percent'));
        $this->assertSame(409, $controller->orderScore($request, app(ChartAnalysis::class))->getStatusCode());
    }

    public function test_order_score_rejects_invalid_order_geometry(): void
    {
        $chart = \Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->once()->andReturn(response()->json(['data' => [
            'timeframe' => '1m', 'exchange' => 'bybit', 'candles' => [['time' => 10, 'close' => 100]], 'fees' => ['maker' => 0.001, 'taker' => 0.002],
        ]]));
        $this->app->instance(FuturesController::class, $chart);
        $controller = new class extends ThreeTrendLineController {
            public function analysis(Request $request, ChartAnalysis $analysis): \Illuminate\Http\JsonResponse
            {
                return response()->json(['data' => ['strategies' => [['zones' => [], 'trend_line_zones' => []]]]]);
            }
        };
        $request = Request::create('/', 'POST', [
            'symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 1, 'side' => 'buy',
            'entry' => 100, 'stop_loss' => 110, 'take_profit' => 120,
        ]);
        $request->setUserResolver(fn () => $this->user);
        $this->assertSame(422, $controller->orderScore($request, app(ChartAnalysis::class))->getStatusCode());
    }

    public function test_independent_order_can_be_created_edited_and_deleted_without_a_zone(): void
    {
        Schema::create('users', function (Blueprint $table) { $table->id(); });
        Schema::create('user_account_settings', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->string('key'); $table->string('value')->nullable(); $table->string('type'); $table->boolean('is_demo'); });
        Schema::create('chart_simulated_accounts', function (Blueprint $table) { $table->id(); $table->integer('user_id')->unique(); $table->decimal('balance', 24, 8); $table->timestamps(); });
        Schema::create('chart_simulated_orders', function (Blueprint $table) {
            $table->id(); $table->integer('account_id'); $table->integer('trend_line_id')->nullable()->unique(); $table->string('symbol'); $table->string('side'); $table->string('status');
            $table->decimal('risk_percent'); $table->decimal('risk_amount'); $table->decimal('last_price'); $table->longText('state'); $table->timestamps();
        });
        DB::table('users')->insert(['id' => 1]);
        $this->user->setRelation('defaultExchange', null);
        $chart = \Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->times(5)->andReturn(response()->json(['data' => [
            'exchange' => 'bybit', 'timeframe' => '1m', 'candles' => [['time' => 60, 'close' => 110]], 'fees' => ['maker' => 0, 'taker' => 0],
        ]]));
        $this->app->instance(FuturesController::class, $chart);
        $controller = new class extends ThreeTrendLineController {
            public int $scoredCandle = 60;
            public function orderScore(Request $request, ChartAnalysis $analysis): \Illuminate\Http\JsonResponse
            {
                return response()->json(['exchange' => 'bybit', 'candle_time' => $this->scoredCandle, 'data' => ['score' => 5]]);
            }
        };
        $payload = ['symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 1, 'side' => 'buy', 'entry' => 100, 'stop_loss' => 90, 'take_profit' => 120, 'start_time' => 60, 'end_time' => 180, 'risk' => 5];
        $request = Request::create('/', 'POST', $payload);
        $request->setUserResolver(fn () => $this->user);
        $created = $controller->createIndependentOrder($request, app(ChartAnalysis::class));
        $this->assertSame(201, $created->getStatusCode());
        $controller->scoredCandle = 1;
        try {
            $controller->createIndependentOrder($request, app(ChartAnalysis::class));
            $this->fail('Order scored against a different candle must be rejected.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $controller->scoredCandle = 60;
        $historical = Request::create('/', 'POST', array_merge($payload, ['start_time' => 59]));
        $historical->setUserResolver(fn () => $this->user);
        try {
            $controller->createIndependentOrder($historical, app(ChartAnalysis::class));
            $this->fail('Historical order must be rejected.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $id = $created->getData(true)['data']['id'];
        $this->assertNull(DB::table('chart_simulated_orders')->where('id', $id)->value('trend_line_id'));
        $edit = Request::create('/', 'PUT', array_merge($payload, ['stop_loss' => 80, 'end_time' => 240]));
        $edit->setUserResolver(fn () => $this->user);
        $updated = $controller->updateIndependentOrder($edit, $id, app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertSame(240, $updated['end_time']);
        $this->assertEquals(2.5, $updated['entries'][0]['quantity']);
        $reverse = Request::create('/', 'PUT', array_merge($payload, ['side' => 'sell', 'stop_loss' => 110, 'take_profit' => 80]));
        $reverse->setUserResolver(fn () => $this->user);
        $reversed = $controller->updateIndependentOrder($reverse, $id, app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertSame('sell', $reversed['side']);
        $this->assertSame('sell', DB::table('chart_simulated_orders')->where('id', $id)->value('side'));
        $this->assertSame(200, $controller->deleteIndependentOrder($request, $id)->getStatusCode());
        $this->assertSame('cancelled', DB::table('chart_simulated_orders')->where('id', $id)->value('status'));
        $this->assertSame('cancelled', app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->snapshot(1)['history'][0]['status']);
        $second = $controller->createIndependentOrder($request, app(ChartAnalysis::class))->getData(true)['data']['id'];
        $filled = app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->advanceIndependentCandle(1, $second, ['time' => 120, 'low' => 95, 'high' => 115, 'close' => 105], [], [], []);
        $this->assertSame('filled', $filled['entries'][0]['status']);
        $this->assertSame(200, $controller->deleteIndependentOrder($request, $second)->getStatusCode());
        $closed = DB::table('chart_simulated_orders')->where('id', $second)->first();
        $this->assertSame('closed', $closed->status);
        $this->assertSame('market', json_decode($closed->state, true)['close_reason']);
        $this->assertGreaterThan(1000, (float) DB::table('chart_simulated_accounts')->where('user_id', 1)->value('balance'));
    }

    public function test_line_validation_snapshot_is_reused_and_ignored_contact_can_be_restored(): void
    {
        $shape = ['id' => 7, 'shape_type' => 'trendline', 'start_time' => 1, 'end_time' => 101, 'start_price' => 100, 'end_price' => 90];
        $candles = [
            ['time' => 1, 'high' => 100, 'low' => 90],
            ['time' => 11, 'high' => 99, 'low' => 90],
            ['time' => 12, 'high' => 100, 'low' => 98],
            ['time' => 21, 'high' => 98, 'low' => 90],
            ['time' => 31, 'high' => 97, 'low' => 90],
        ];
        $snapshots = new \App\Services\ThreeTrendLines\TrendLineSnapshots();
        $original = $snapshots->get([$shape], $candles, 'bybit', '1m', 1)[7];
        $this->assertFalse($original['valid']);
        $this->assertFalse($original['contact_points'][1]['valid']);
        $this->assertEquals($original, $snapshots->get([$shape], [], 'bybit', '1m', 1)[7]);
        $ignored = $snapshots->toggle(7, 'bybit', '1m', 12);
        $this->assertTrue($ignored['valid']);
        $this->assertTrue(collect($ignored['contact_points'])->firstWhere('time', 12)['ignored']);
        $revalidated = $snapshots->get([$shape], $candles, 'bybit', '1m', 1, true)[7];
        $this->assertTrue($revalidated['valid']);
        $this->assertTrue(collect($revalidated['contact_points'])->firstWhere('time', 12)['ignored']);
        $legacyHash = hash('sha256', json_encode([5, 1, 101, 100.0, 90.0]));
        DB::table('chart_trend_line_validations')->where('trend_line_id', 7)->update(['geometry_hash' => $legacyHash]);
        $upgraded = $snapshots->get([$shape], [], 'bybit', '1m', 1)[7];
        $this->assertTrue($upgraded['valid']);
        $this->assertTrue(end($upgraded['contact_points'])['ignored']);
        $restored = $snapshots->toggle(7, 'bybit', '1m', 12);
        $this->assertFalse($restored['valid']);
    }

    public function test_requested_timeframe_revalidation_uses_new_candles_only_for_selected_timeframe(): void
    {
        $id = DB::table('strategy_trend_lines')->insertGetId([
            'user_id' => 1, 'strategy_id' => 1, 'symbol' => 'ETHUSDT', 'timeframe' => 'all',
            'shape_type' => 'trendline', 'auto_extend' => false, 'start_time' => 1, 'end_time' => 101,
            'start_price' => 100, 'end_price' => 90,
        ]);
        $candles = [
            ['time' => 1, 'open' => 99, 'high' => 100, 'low' => 90, 'close' => 95],
            ['time' => 8, 'open' => 95, 'high' => 99.3, 'low' => 90, 'close' => 95],
            ['time' => 15, 'open' => 95, 'high' => 98.6, 'low' => 90, 'close' => 95],
            ['time' => 22, 'open' => 95, 'high' => 97.9, 'low' => 90, 'close' => 95],
        ];
        $mock = \Mockery::mock(FuturesController::class);
        $mock->shouldReceive('marketChartData')->andReturnUsing(static function (Request $request) use (&$candles) {
            return response()->json(['data' => ['exchange' => 'bybit', 'timeframes' => ['1m', '5m'], 'timeframe' => $request->input('timeframe'), 'candles' => $candles, 'has_more' => false]]);
        });
        $this->app->instance(FuturesController::class, $mock);
        $controller = new ThreeTrendLineController();
        $parameters = ['symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 1];
        $controller->analysis($this->chartRequest($parameters), app(ChartAnalysis::class));
        $controller->analysis($this->chartRequest(array_replace($parameters, ['timeframe' => '5m'])), app(ChartAnalysis::class));
        $candles[3] = ['time' => 22, 'open' => 100, 'high' => 101, 'low' => 99, 'close' => 100];
        $controller->analysis($this->chartRequest($parameters), app(ChartAnalysis::class));
        $readQuality = static fn ($frame) => json_decode(DB::table('chart_trend_line_validations')->where('trend_line_id', $id)->where('timeframe', $frame)->value('quality'), true);
        $this->assertNull($readQuality('1m')['stopped_at']);
        $controller->analysis($this->chartRequest($parameters + ['revalidate_lines' => 1]), app(ChartAnalysis::class));
        $this->assertSame(22, $readQuality('1m')['stopped_at']);
        $this->assertNull($readQuality('5m')['stopped_at']);
        $controller->analysis($this->chartRequest(array_replace($parameters, ['timeframe' => '5m', 'revalidate_lines' => 1])), app(ChartAnalysis::class));
        $this->assertSame(22, $readQuality('5m')['stopped_at']);
    }

    public function test_non_contact_candidate_is_visible_without_invalidating_line_after_snapshot_upgrade(): void
    {
        $shape = ['id' => 7, 'shape_type' => 'trendline', 'start_time' => 1, 'end_time' => 101, 'start_price' => 100, 'end_price' => 90];
        $candles = [
            ['time' => 1, 'high' => 99, 'low' => 98],
            ['time' => 6, 'high' => 98, 'low' => 90],
            ['time' => 11, 'high' => 99, 'low' => 90],
            ['time' => 21, 'high' => 98, 'low' => 90],
        ];
        $snapshots = new \App\Services\ThreeTrendLines\TrendLineSnapshots();
        $snapshots->get([$shape], $candles, 'bybit', '1m', 1);
        $oldHash = hash('sha256', json_encode([2, 1, 101, 100.0, 90.0]));
        DB::table('chart_trend_line_validations')->where('trend_line_id', 7)->update(['geometry_hash' => $oldHash]);
        $upgraded = $snapshots->get([$shape], [], 'bybit', '1m', 1)[7];
        $this->assertTrue($upgraded['valid']);
        $this->assertFalse($upgraded['contact_points'][0]['valid']);
        $this->assertFalse($upgraded['contact_points'][0]['actual_contact']);
        $ignored = $snapshots->toggle(7, 'bybit', '1m', 1);
        $this->assertTrue($ignored['valid']);
        $this->assertTrue(collect($ignored['contact_points'])->firstWhere('time', 1)['ignored']);
        $restored = $snapshots->toggle(7, 'bybit', '1m', 1);
        $this->assertTrue($restored['valid']);
        $this->assertFalse($restored['contact_points'][0]['actual_contact']);
        $this->assertFalse($restored['contact_points'][0]['ignored']);
    }

    public function test_old_manual_entry_route_is_not_available(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('chart.lines.manual-entry'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('chart.zones.settings'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('chart.zones.settings.save'));
    }

    public function test_trade_zone_is_trimmed_to_latest_candle(): void
    {
        $id = (new ThreeTrendLineController())->store($this->chartRequest([
            'symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone',
            'start_time' => 9, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110,
        ]))->getData(true)['id'];
        $line = DB::table('strategy_trend_lines')->where('id', $id)->first();
        $this->assertEquals(10, $line->start_time);
        $this->assertEquals(20, $line->end_time);
        $this->assertEquals(100, $line->start_price);
    }

    public function test_zone_creation_and_edit_enforce_nesting_and_partial_overlap(): void
    {
        $controller = new ThreeTrendLineController();
        $base = ['symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 100];
        $outer = $controller->store($this->chartRequest($base + ['start_price' => 10, 'end_price' => 100]))->getData(true)['id'];
        $first = $controller->store($this->chartRequest($base + ['start_price' => 20, 'end_price' => 40]))->getData(true)['id'];
        $second = $controller->store($this->chartRequest($base + ['start_price' => 50, 'end_price' => 80]))->getData(true)['id'];
        try {
            $controller->store($this->chartRequest($base + ['start_price' => 25, 'end_price' => 35]));
            $this->fail('A third nesting level must be rejected.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        try {
            $controller->update($this->chartRequest($base + ['start_price' => 35, 'end_price' => 60]), $second);
            $this->fail('A partially overlapping edit must be rejected.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertEquals(50, DB::table('strategy_trend_lines')->where('id', $second)->value('start_price'));
        $this->assertSame(3, DB::table('strategy_trend_lines')->whereIn('id', [$outer, $first, $second])->count());
    }

    public function test_zone_entirely_in_history_is_rejected(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('A trade zone must extend beyond the latest candle.');
        (new ThreeTrendLineController())->store($this->chartRequest([
            'symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone',
            'start_time' => 8, 'start_price' => 100, 'end_time' => 9, 'end_price' => 110,
        ]));
    }

    public function test_zone_cannot_be_moved_into_history(): void
    {
        $controller = new ThreeTrendLineController();
        $shape = ['symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $id = $controller->store($this->chartRequest($shape))->getData(true)['id'];
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Trade zones cannot be moved further into the past.');
        $controller->update($this->chartRequest(array_merge($shape, ['start_time' => 9, 'end_time' => 19])), $id);
    }

    public function test_zone_can_return_to_its_original_start_after_moving_forward(): void
    {
        $controller = new ThreeTrendLineController();
        $shape = ['symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $id = $controller->store($this->chartRequest($shape))->getData(true)['id'];
        $controller->update($this->chartRequest(array_merge($shape, ['start_time' => 20, 'end_time' => 30])), $id);
        $controller->update($this->chartRequest($shape), $id);
        $this->assertEquals(10, DB::table('strategy_trend_lines')->where('id', $id)->value('initial_zone_start_time'));
        $this->expectException(HttpException::class);
        $controller->update($this->chartRequest(array_merge($shape, ['start_time' => 9])), $id);
    }

    public function test_editing_and_deleting_a_zone_do_not_modify_orders(): void
    {
        Schema::create('chart_simulated_orders', function (Blueprint $table) {
            $table->id(); $table->integer('trend_line_id')->nullable(); $table->string('status'); $table->text('state');
        });
        DB::table('chart_simulated_orders')->insert(['id' => 99, 'trend_line_id' => null, 'status' => 'open', 'state' => '{}']);
        $controller = new ThreeTrendLineController();
        $shape = ['symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $id = $controller->store($this->chartRequest($shape))->getData(true)['id'];
        $result = $controller->update($this->chartRequest(array_merge($shape, ['start_price' => 200, 'end_price' => 210])), $id)->getData(true);
        $this->assertArrayNotHasKey('zone_settings', $result);
        $controller->destroy($this->chartRequest(['strategy' => 1]), $id);
        $this->assertDatabaseHas('chart_simulated_orders', ['id' => 99, 'status' => 'open', 'state' => '{}']);
    }

    public function test_zone_geometry_does_not_save_legacy_stop_and_target(): void
    {
        $controller = new ThreeTrendLineController();
        $shape = ['symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $id = $controller->store($this->chartRequest($shape))->getData(true)['id'];
        $controller->update($this->chartRequest(array_merge($shape, ['end_price' => 120, 'stop_loss_price' => 80, 'take_profit_price' => 140])), $id);
        $line = DB::table('strategy_trend_lines')->where('id', $id)->first();
        $this->assertEquals(120, $line->end_price);
        $this->assertNull($line->stop_loss_price);
        $this->assertNull($line->take_profit_price);
    }

    public function test_chart_synchronization_does_not_create_orders_from_trade_zones(): void
    {
        Schema::create('users', function (Blueprint $table) { $table->id(); });
        Schema::create('user_account_settings', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->string('key'); $table->string('value')->nullable(); $table->string('type'); $table->boolean('is_demo'); });
        Schema::create('chart_simulated_accounts', function (Blueprint $table) { $table->id(); $table->integer('user_id')->unique(); $table->decimal('balance', 24, 8); $table->timestamps(); });
        Schema::create('chart_simulated_orders', function (Blueprint $table) {
            $table->id(); $table->integer('account_id'); $table->integer('trend_line_id')->nullable()->unique(); $table->string('symbol'); $table->string('side'); $table->string('status');
            $table->decimal('risk_percent'); $table->decimal('risk_amount'); $table->decimal('last_price'); $table->longText('state'); $table->timestamps();
        });
        DB::table('users')->insert(['id' => 1]);
        DB::table('user_account_settings')->insert(['user_id' => 1, 'key' => 'default_risk', 'value' => '5', 'type' => 'decimal', 'is_demo' => false]);
        $this->user->setRelation('defaultExchange', null);
        DB::table('strategy_trend_lines')->insert(['user_id' => 1, 'strategy_id' => 1, 'symbol' => 'ETHUSDT', 'timeframe' => 'all', 'shape_type' => 'trade_zone', 'auto_extend' => true, 'start_time' => 300, 'end_time' => 600, 'start_price' => 110, 'end_price' => 100]);
        $this->app->instance(ChartAnalysis::class, new ChartAnalysis([1 => new StrategyOne()]));
        $candles = [['time' => 300, 'open' => 120, 'high' => 122, 'low' => 115, 'close' => 120]];
        $chart = \Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->andReturnUsing(static function () use (&$candles) {
            return response()->json(['data' => ['exchange' => 'bybit', 'timeframe' => '1m', 'candles' => $candles, 'has_more' => false]]);
        });
        $this->app->instance(FuturesController::class, $chart);
        $controller = new ThreeTrendLineController();
        $request = $this->chartRequest(['symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 1]);
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(400));
        $first = $controller->synchronizeSimulatedOrders($request)->getData(true);
        $this->assertSame([], $first['orders']);
        $candles[0]['low'] = 109;
        $first = $controller->synchronizeSimulatedOrders($request)->getData(true);
        $this->assertSame([], $first['orders']);
        $candles[] = ['time' => 360, 'open' => 119, 'high' => 119, 'low' => 104, 'close' => 105];
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(500));
        $partial = $controller->synchronizeSimulatedOrders($request)->getData(true);
        $this->assertSame([], $partial['orders']);
        $candles[] = ['time' => 420, 'open' => 105, 'high' => 110, 'low' => 89, 'close' => 95];
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(550));
        $second = $controller->synchronizeSimulatedOrders($request)->getData(true);
        $this->assertSame([], $second['warnings']);
        $this->assertCount(0, $second['orders']);
        $this->assertEqualsWithDelta(1000, $second['balance'], 0.000001);
        $this->travelBack();
    }

    public function test_shapes_and_analysis_are_scoped_to_selected_strategy(): void
    {
        $controller = new ThreeTrendLineController();
        $shape = ['symbol' => 'ETHUSDT', 'shape_type' => 'trendline', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $first = $controller->store($this->chartRequest($shape + ['strategy' => 1]))->getData(true)['id'];
        $second = $controller->store($this->chartRequest($shape + ['strategy' => 2]))->getData(true)['id'];
        $lines = $controller->index($this->chartRequest(['symbol' => 'ETHUSDT', 'strategy' => 2]))->getData(true)['lines'];
        $this->assertSame([$second], array_column($lines, 'id'));
        $mock = \Mockery::mock(FuturesController::class);
        $mock->shouldReceive('marketChartData')->andReturn(response()->json(['data' => ['exchange' => 'bybit', 'timeframes' => ['1m'], 'timeframe' => '1m', 'candles' => [], 'has_more' => false]]));
        $this->app->instance(FuturesController::class, $mock);
        $result = $controller->analysis($this->chartRequest(['symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 2]), app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertSame([$second], $result['strategies'][0]['shape_ids']);
        $this->expectException(HttpException::class);
        $controller->destroy($this->chartRequest(['strategy' => 2]), $first);
    }

    public function test_dashed_lines_can_be_edited_and_are_excluded_from_strategy_analysis(): void
    {
        $controller = new ThreeTrendLineController();
        $shape = ['symbol' => 'ETHUSDT', 'strategy' => 2, 'shape_type' => 'dashed_line', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $id = $controller->store($this->chartRequest($shape))->getData(true)['id'];
        $controller->update($this->chartRequest(array_merge($shape, ['end_price' => 120])), $id);
        $lines = $controller->index($this->chartRequest(['symbol' => 'ETHUSDT', 'strategy' => 2]))->getData(true)['lines'];
        $this->assertSame('dashed_line', $lines[0]['shape_type']);
        $this->assertEquals(120, $lines[0]['end_price']);

        $mock = \Mockery::mock(FuturesController::class);
        $mock->shouldReceive('marketChartData')->andReturn(response()->json(['data' => ['exchange' => 'bybit', 'timeframes' => ['1m'], 'timeframe' => '1m', 'candles' => [], 'has_more' => false]]));
        $this->app->instance(FuturesController::class, $mock);
        $result = $controller->analysis($this->chartRequest(['symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 2]), app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertSame([], $result['strategies'][0]['shape_ids']);
        $controller->destroy($this->chartRequest(['strategy' => 2]), $id);
        $this->assertSame(0, DB::table('strategy_trend_lines')->count());
    }

    public function test_order_zone_exit_does_not_discard_remaining_area(): void
    {
        $this->app->instance(ChartAnalysis::class, new ChartAnalysis([1 => new StrategyOne()]));
        $id = DB::table('strategy_trend_lines')->insertGetId([
            'user_id' => 1, 'strategy_id' => 1, 'symbol' => 'ETHUSDT', 'timeframe' => 'all',
            'shape_type' => 'trade_zone', 'auto_extend' => true, 'start_time' => 60, 'end_time' => 600,
            'start_price' => 110, 'end_price' => 90,
        ]);
        $first = [
            ['time' => 60, 'open' => 120, 'high' => 121, 'low' => 105, 'close' => 108],
            ['time' => 120, 'open' => 108, 'high' => 115, 'low' => 107, 'close' => 112],
        ];
        $second = [['time' => 180, 'open' => 115, 'high' => 116, 'low' => 111, 'close' => 115]];
        $chart = \Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->twice()->andReturn(
            response()->json(['data' => ['exchange' => 'bybit', 'timeframe' => '1m', 'candles' => $first, 'has_more' => false]]),
            response()->json(['data' => ['exchange' => 'bybit', 'timeframe' => '1m', 'candles' => $second, 'has_more' => false]])
        );
        $this->app->instance(FuturesController::class, $chart);
        $controller = new ThreeTrendLineController();
        $request = $this->chartRequest(['symbol' => 'ETHUSDT', 'strategy' => 1]);
        $firstResult = $controller->analysis($request, app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertEquals(105, $firstResult['strategies'][0]['order_trade_zones'][0]['remaining_upper']);
        $this->assertSame(0, DB::table('chart_trade_zone_exits')->where('trend_line_id', $id)->count());
        $result = $controller->analysis($request, app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertTrue($result['strategies'][0]['order_trade_zones'][0]['history_incomplete']);
    }

    public function test_hypothetical_price_parameter_does_not_change_analysis(): void
    {
        $this->app->instance(ChartAnalysis::class, new ChartAnalysis([1 => new StrategyOne()]));
        DB::table('strategy_trend_lines')->insert([
            'user_id' => 1, 'strategy_id' => 1, 'symbol' => 'ETHUSDT', 'timeframe' => 'all',
            'shape_type' => 'trade_zone', 'auto_extend' => true, 'start_time' => 10, 'end_time' => 20,
            'start_price' => 110, 'end_price' => 90,
        ]);
        $mock = \Mockery::mock(FuturesController::class);
        $mock->shouldReceive('marketChartData')->andReturn(response()->json(['data' => ['exchange' => 'bybit', 'timeframes' => ['1m'], 'timeframe' => '1m', 'candles' => [['time' => 10, 'open' => 120, 'high' => 121, 'low' => 115, 'close' => 118]], 'has_more' => false]]));
        $this->app->instance(FuturesController::class, $mock);
        $controller = new ThreeTrendLineController();
        $parameters = ['symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 1];
        $real = $controller->analysis($this->chartRequest($parameters), app(ChartAnalysis::class))->getData(true)['data'];
        $simulated = $controller->analysis($this->chartRequest($parameters + ['simulation_price' => 105]), app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertNull($real['overall']['signal']);
        $this->assertNull($simulated['overall']['signal']);
        $this->assertArrayNotHasKey('simulation_price', $simulated);
        $this->assertSame(0, DB::table('chart_zone_expirations')->count());
        $this->assertSame(0, DB::table('chart_stop_loss_risks')->count());
    }

    public function test_new_closed_candle_revalidates_only_its_timeframe(): void
    {
        $shape = ['id' => 7, 'shape_type' => 'trendline', 'start_time' => 100, 'end_time' => 1300, 'start_price' => 100, 'end_price' => 88];
        $candles = [
            ['time' => 100, 'high' => 100, 'low' => 90],
            ['time' => 400, 'high' => 97, 'low' => 90],
            ['time' => 700, 'high' => 94, 'low' => 90],
        ];
        $snapshots = new \App\Services\ThreeTrendLines\TrendLineSnapshots();
        $this->assertTrue($snapshots->get([$shape], $candles, 'bybit', '1m', 60)[7]['valid']);
        $this->assertTrue($snapshots->get([$shape], $candles, 'bybit', '5m', 300)[7]['valid']);
        $candles[] = ['time' => 1360, 'high' => 100, 'low' => 99];
        $lower = $snapshots->get([$shape], $candles, 'bybit', '1m', 60)[7];
        $this->assertFalse($lower['valid']);
        $this->assertTrue($lower['broken']);
        $this->assertSame(1360, $lower['stopped_at']);
        $higher = json_decode(DB::table('chart_trend_line_validations')->where('trend_line_id', 7)->where('timeframe', '5m')->value('quality'), true);
        $this->assertTrue($higher['valid']);
        $this->assertFalse($higher['broken']);
    }
    public function test_zone_analysis_does_not_calculate_global_order_risk_or_legacy_levels(): void
    {
        $this->app->instance(ChartAnalysis::class, new ChartAnalysis([1 => new StrategyOne()]));
        DB::table('strategy_trend_lines')->insert([
            'user_id' => 1, 'strategy_id' => 1, 'symbol' => 'ETHUSDT', 'timeframe' => 'all',
            'shape_type' => 'trade_zone', 'auto_extend' => true, 'start_time' => 60, 'end_time' => 600,
            'start_price' => 110, 'end_price' => 90, 'stop_loss_price' => 109, 'take_profit_price' => 111,
        ]);
        $mock = \Mockery::mock(FuturesController::class);
        $mock->shouldReceive('marketChartData')->andReturn(response()->json(['data' => [
            'exchange' => 'bybit', 'timeframe' => '1m', 'has_more' => false,
            'candles' => [['time' => 60, 'open' => 120, 'high' => 121, 'low' => 105, 'close' => 108]],
        ]]));
        $this->app->instance(FuturesController::class, $mock);
        $data = (new ThreeTrendLineController())->analysis(
            $this->chartRequest(['symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 1]),
            app(ChartAnalysis::class)
        )->getData(true)['data'];

        $this->assertArrayNotHasKey('risk', $data['overall']);
        $this->assertArrayNotHasKey('stop_loss', $data['strategies'][0]['zones'][0]);
        $this->assertArrayNotHasKey('take_profit', $data['strategies'][0]['zones'][0]);
        $this->assertEquals(105, $data['strategies'][0]['order_trade_zones'][0]['remaining_upper']);
        $this->assertSame(0, DB::table('chart_zone_expirations')->count());
        $this->assertSame(0, DB::table('chart_stop_loss_risks')->count());
    }
}
