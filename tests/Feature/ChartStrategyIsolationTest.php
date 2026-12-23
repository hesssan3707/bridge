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
        Schema::create('chart_zone_expirations', function (Blueprint $table) {
            $table->id(); $table->integer('trend_line_id'); $table->string('exchange'); $table->string('direction');
            $table->boolean('stopped'); $table->integer('expired_at'); $table->integer('deletable_at');
        });
        Schema::create('chart_zone_settings', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->integer('trend_line_id')->unique();
            $table->string('direction'); $table->decimal('risk_percent'); $table->text('entries'); $table->timestamps();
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
        $legacyHash = hash('sha256', json_encode([4, 1, 101, 100.0, 90.0]));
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

    public function test_manual_entries_are_saved_inside_the_zone_in_two_stages(): void
    {
        $controller = new ThreeTrendLineController();
        $shape = ['symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $id = $controller->store($this->chartRequest($shape))->getData(true)['id'];
        $controller->manualEntry($this->chartRequest(['strategy' => 1, 'price' => 104]), $id);
        $controller->manualEntry($this->chartRequest(['strategy' => 1, 'price' => 106]), $id);
        $line = DB::table('strategy_trend_lines')->where('id', $id)->first();
        $this->assertEquals(104, $line->manual_entry_one);
        $this->assertEquals(106, $line->manual_entry_two);
        $this->expectException(HttpException::class);
        $controller->manualEntry($this->chartRequest(['strategy' => 1, 'price' => 107]), $id);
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

    public function test_zone_entries_follow_movement_and_height_changes(): void
    {
        $controller = new ThreeTrendLineController();
        $shape = ['symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $id = $controller->store($this->chartRequest($shape))->getData(true)['id'];
        DB::table('chart_zone_settings')->insert([
            'user_id' => 1, 'trend_line_id' => $id, 'direction' => 'buy', 'risk_percent' => 5,
            'entries' => json_encode([['price' => 102.5, 'volume' => 30], ['price' => 105, 'volume' => 20], ['price' => 110, 'volume' => 10]]),
        ]);

        $moved = array_merge($shape, ['start_price' => 200, 'end_price' => 210]);
        $result = $controller->update($this->chartRequest($moved), $id)->getData(true);
        $this->assertEquals([202.5, 205, 210], array_column($result['zone_settings']['entries'], 'price'));
        $resized = array_merge($moved, ['start_price' => 220, 'end_price' => 200]);
        $controller->update($this->chartRequest($resized), $id);
        $stored = json_decode(DB::table('chart_zone_settings')->where('trend_line_id', $id)->value('entries'), true);
        $this->assertEquals([205, 210, 220], array_column($stored, 'price'));
        $this->assertEquals([30, 20, 10], array_column($stored, 'volume'));
        $line = DB::table('strategy_trend_lines')->where('id', $id)->first();
        $this->assertEquals(220, $line->start_price);
        $this->assertEquals(200, $line->end_price);
    }

    public function test_zone_geometry_and_stop_and_target_are_saved_together(): void
    {
        $controller = new ThreeTrendLineController();
        $shape = ['symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $id = $controller->store($this->chartRequest($shape))->getData(true)['id'];
        $controller->update($this->chartRequest(array_merge($shape, ['end_price' => 120, 'stop_loss_price' => 80, 'take_profit_price' => 140])), $id);
        $line = DB::table('strategy_trend_lines')->where('id', $id)->first();
        $this->assertEquals(120, $line->end_price);
        $this->assertEquals(80, $line->stop_loss_price);
        $this->assertEquals(140, $line->take_profit_price);
    }

    public function test_chart_synchronization_creates_and_settles_internal_order(): void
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
        $this->assertCount(1, $first['orders']);
        $this->assertGreaterThan(0, $first['orders'][0]['state']['entries'][0]['quantity']);
        $candles[0]['low'] = 109;
        $first = $controller->synchronizeSimulatedOrders($request)->getData(true);
        $this->assertCount(1, $first['orders']);
        $candles[] = ['time' => 360, 'open' => 119, 'high' => 119, 'low' => 104, 'close' => 105];
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(500));
        $partial = $controller->synchronizeSimulatedOrders($request)->getData(true);
        $this->assertCount(1, $partial['orders']);
        $this->assertContains('filled', array_column($partial['orders'][0]['state']['entries'], 'status'));
        $confirmation = $controller->destroy($this->chartRequest(['strategy' => 1]), $partial['orders'][0]['trend_line_id']);
        $this->assertSame(409, $confirmation->getStatusCode());
        $this->assertTrue($confirmation->getData(true)['confirmation_required']);
        $candles[] = ['time' => 420, 'open' => 105, 'high' => 110, 'low' => 89, 'close' => 95];
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(550));
        $second = $controller->synchronizeSimulatedOrders($request)->getData(true);
        $this->assertSame([], $second['warnings']);
        $this->assertCount(0, $second['orders']);
        $this->assertEqualsWithDelta(958.5, $second['balance'], 0.000001);
        $this->travelBack();
    }

    public function test_shrinking_zone_replaces_excess_entries_with_default(): void
    {
        $strategy = new class implements Strategy {
            public function chartOptions(): array { return ['golden_zones' => true]; }
            public function evaluate(array $context): array
            {
                return ['latest_candle_time' => 10, 'zones' => array_map(static fn ($shape) => [
                    'id' => $shape['id'], 'direction' => 'buy', 'preview_direction' => null,
                    'expired' => false, 'stopped' => false, 'expired_at' => null, 'levels_ready' => false, 'entries' => [],
                    'average_candle_height' => 1, 'lower' => min($shape['start_price'], $shape['end_price']),
                    'upper' => max($shape['start_price'], $shape['end_price']), 'start_time' => $shape['start_time'],
                    'end_time' => $shape['end_time'],
                ], $context['shapes'])];
            }
        };
        $this->app->instance(ChartAnalysis::class, new ChartAnalysis([1 => $strategy]));
        $chart = \Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->andReturn(response()->json(['data' => ['exchange' => 'bybit', 'timeframe' => '1m', 'candles' => [['time' => 10, 'close' => 120]], 'has_more' => false]]));
        $this->app->instance(FuturesController::class, $chart);
        $shape = ['symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $controller = new ThreeTrendLineController();
        $id = $controller->store($this->chartRequest($shape))->getData(true)['id'];
        DB::table('chart_zone_settings')->insert(['user_id' => 1, 'trend_line_id' => $id, 'direction' => 'buy', 'risk_percent' => 5, 'entries' => json_encode([
            ['price' => 101, 'volume' => 25], ['price' => 105, 'volume' => 50], ['price' => 109, 'volume' => 25],
        ])]);
        $result = $controller->update($this->chartRequest(array_merge($shape, ['end_price' => 100.1])), $id)->getData(true);
        $this->assertEquals([['price' => 100.05, 'volume' => 100]], $result['zone_settings']['entries']);
        $this->assertEquals(5, $result['zone_settings']['risk']);
        $this->assertEquals($result['zone_settings']['entries'], json_decode(DB::table('chart_zone_settings')->where('trend_line_id', $id)->value('entries'), true));
    }

    public function test_deleting_zone_removes_its_risk_settings(): void
    {
        DB::table('strategy_trend_lines')->insert([
            'id' => 50, 'user_id' => 1, 'strategy_id' => 1, 'symbol' => 'ETHUSDT', 'timeframe' => 'all',
            'shape_type' => 'trade_zone', 'auto_extend' => true, 'start_time' => 10, 'end_time' => 20,
            'start_price' => 100, 'end_price' => 110,
        ]);
        DB::table('chart_zone_settings')->insert([
            'user_id' => 1, 'trend_line_id' => 50, 'direction' => 'buy', 'risk_percent' => 10,
            'entries' => json_encode([['price' => 105, 'volume' => 100]]),
        ]);
        (new ThreeTrendLineController())->destroy($this->chartRequest(['strategy' => 1]), 50);
        $this->assertSame(0, DB::table('chart_zone_settings')->where('trend_line_id', 50)->count());
    }

    public function test_zone_movement_rolls_back_if_saved_entry_is_outside_original_zone(): void
    {
        $controller = new ThreeTrendLineController();
        $shape = ['symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $id = $controller->store($this->chartRequest($shape))->getData(true)['id'];
        DB::table('chart_zone_settings')->insert([
            'user_id' => 1, 'trend_line_id' => $id, 'direction' => 'buy', 'risk_percent' => 5,
            'entries' => json_encode([['price' => 115, 'volume' => 50]]),
        ]);
        try {
            $controller->update($this->chartRequest(array_merge($shape, ['start_price' => 200, 'end_price' => 210])), $id);
            $this->fail('Invalid entries must prevent changing the zone.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $line = DB::table('strategy_trend_lines')->where('id', $id)->first();
        $this->assertEquals(100, $line->start_price);
        $this->assertEquals(110, $line->end_price);
        $entries = json_decode(DB::table('chart_zone_settings')->where('trend_line_id', $id)->value('entries'), true);
        $this->assertEquals(115, $entries[0]['price']);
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

    public function test_simulated_price_changes_analysis_without_persisting_expiration(): void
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
        $this->assertSame('buy', $simulated['overall']['signal']);
        $this->assertEquals(105, $simulated['simulation_price']);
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
    public function test_zone_levels_are_saved_and_both_are_required_for_a_signal(): void
    {
        $this->app->instance(ChartAnalysis::class, new ChartAnalysis([1 => new StrategyOne()]));
        $mock = \Mockery::mock(FuturesController::class);
        $mock->shouldReceive('marketChartData')->andReturn(response()->json(['data' => [
            'exchange' => 'bybit', 'timeframes' => ['1m'], 'timeframe' => '1m', 'has_more' => false,
            'candles' => [['time' => 10, 'open' => 120, 'high' => 121, 'low' => 109, 'close' => 110]],
        ]]));
        $this->app->instance(FuturesController::class, $mock);
        $id = DB::table('strategy_trend_lines')->insertGetId([
            'user_id' => 1, 'strategy_id' => 1, 'symbol' => 'ETHUSDT', 'timeframe' => 'all',
            'shape_type' => 'trade_zone', 'auto_extend' => true, 'start_time' => 10, 'start_price' => 110,
            'end_time' => 20, 'end_price' => 90,
        ]);
        $controller = new ThreeTrendLineController();
        $parameters = ['strategy' => 1, 'timeframe' => '1m', 'shape_type' => 'trade_zone', 'auto_extend' => true,
            'start_time' => 10, 'start_price' => 110, 'end_time' => 20, 'end_price' => 90, 'stop_loss_price' => 80];
        $controller->update($this->chartRequest($parameters), $id);
        $analysis = $controller->analysis($this->chartRequest(['symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 1]), app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertSame('buy', $analysis['overall']['signal']);
        $this->assertEquals(130, $analysis['strategies'][0]['zones'][0]['take_profit']);
        $controller->update($this->chartRequest($parameters + ['take_profit_price' => 150]), $id);
        $analysis = $controller->analysis($this->chartRequest(['symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 1]), app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertSame('buy', $analysis['overall']['signal']);
        $lines = $controller->index($this->chartRequest(['symbol' => 'ETHUSDT', 'strategy' => 1]))->getData(true)['lines'];
        $this->assertEquals(80.0, $lines[0]['stop_loss_price']);
        $this->assertEquals(150.0, $lines[0]['take_profit_price']);
    }

    public function test_news_and_stopped_zone_risks_survive_shape_deletion(): void
    {
        $this->app->instance(ChartAnalysis::class, new ChartAnalysis([1 => new StrategyOne()]));
        $this->travelTo(now()->startOfSecond());
        DB::table('economic_news')->insert([
            ['event' => 'High impact', 'impact' => 'High', 'event_at' => now()->utc()->subMinutes(30)],
            ['event' => 'Same time medium', 'impact' => 'Medium', 'event_at' => now()->utc()->subMinutes(30)],
            ['event' => 'Medium impact', 'impact' => 'Medium', 'event_at' => now()->utc()->addMinutes(30)],
            ['event' => 'Outside window', 'impact' => 'High', 'event_at' => now()->utc()->subMinutes(31)],
        ]);
        $mock = \Mockery::mock(FuturesController::class);
        $mock->shouldReceive('marketChartData')->andReturn(response()->json(['data' => [
            'exchange' => 'bybit', 'timeframes' => ['1m'], 'timeframe' => '1m', 'has_more' => false,
            'candles' => [
                ['time' => 10, 'open' => 120, 'high' => 121, 'low' => 109, 'close' => 110],
                ['time' => 20, 'open' => 110, 'high' => 111, 'low' => 70, 'close' => 80],
            ],
        ]]));
        $this->app->instance(FuturesController::class, $mock);
        $id = DB::table('strategy_trend_lines')->insertGetId([
            'user_id' => 1, 'strategy_id' => 1, 'symbol' => 'ETHUSDT', 'timeframe' => 'all',
            'shape_type' => 'trade_zone', 'auto_extend' => true, 'start_time' => 10, 'start_price' => 110,
            'end_time' => 20, 'end_price' => 90,
        ]);
        $controller = new ThreeTrendLineController();
        $request = $this->chartRequest(['symbol' => 'ETHUSDT', 'timeframe' => '1m', 'strategy' => 1]);
        $result = $controller->analysis($request, app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertSame(-6, $result['overall']['risk']);
        $this->assertEquals(70, $result['strategies'][0]['zones'][0]['stop_loss']);
        $this->assertEquals(130, $result['strategies'][0]['zones'][0]['take_profit']);
        DB::table('strategy_trend_lines')->where('id', $id)->delete();
        $result = $controller->analysis($request, app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertSame(-6, $result['overall']['risk']);
    }
}
