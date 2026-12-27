<?php

namespace Tests\Feature;

use App\Http\Controllers\ThreeTrendLineController;
use App\Models\User;
use App\Services\ThreeTrendLines\ChartShapeMonitoring;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ChartShapeMonitoringTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.monitor_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('monitor_test');
        Schema::create('strategy_trend_lines', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->integer('strategy_id'); $table->string('symbol'); $table->string('shape_type');
        });
        Schema::create('chart_shape_monitoring_contexts', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->string('symbol'); $table->integer('strategy'); $table->string('exchange'); $table->string('timeframe');
            $table->timestamps();
        });
    }

    public function test_monitor_uses_recorded_exchange_and_timeframe_without_orders(): void
    {
        DB::table('strategy_trend_lines')->insert(['user_id' => 1, 'strategy_id' => 1, 'symbol' => 'BTCUSDT', 'shape_type' => 'trendline']);
        DB::table('chart_shape_monitoring_contexts')->insert([
            ['user_id' => 1, 'strategy' => 1, 'symbol' => 'BTCUSDT', 'exchange' => 'bybit', 'timeframe' => '1m'],
            ['user_id' => 1, 'strategy' => 1, 'symbol' => 'BTCUSDT', 'exchange' => 'binance', 'timeframe' => '5m'],
            ['user_id' => 1, 'strategy' => 1, 'symbol' => 'ETHUSDT', 'exchange' => 'bybit', 'timeframe' => '1m'],
            ['user_id' => 2, 'strategy' => 1, 'symbol' => 'BTCUSDT', 'exchange' => 'bybit', 'timeframe' => '1m'],
        ]);
        $seen = [];
        $controller = \Mockery::mock(ThreeTrendLineController::class);
        $controller->shouldReceive('analysis')->twice()->andReturnUsing(function (Request $request) use (&$seen) {
            $seen[] = [$request->user()->id, $request->input('symbol'), $request->input('timeframe'), $request->attributes->get('chart_monitor_exchange')];
            return response()->json(['data' => []]);
        });
        $this->app->instance(ThreeTrendLineController::class, $controller);
        $user = new User(); $user->id = 1;
        $this->assertSame([], app(ChartShapeMonitoring::class)->run($user));
        $this->assertSame([[1, 'BTCUSDT', '1m', 'bybit'], [1, 'BTCUSDT', '5m', 'binance']], $seen);
    }

    public function test_monitor_waits_until_chart_has_been_inactive(): void
    {
        $this->travelTo(now()->startOfSecond());
        DB::table('strategy_trend_lines')->insert(['user_id' => 1, 'strategy_id' => 1, 'symbol' => 'BTCUSDT', 'shape_type' => 'trendline']);
        DB::table('chart_shape_monitoring_contexts')->insert([
            'user_id' => 1, 'strategy' => 1, 'symbol' => 'BTCUSDT', 'exchange' => 'bybit', 'timeframe' => '1m', 'updated_at' => now(),
        ]);
        $controller = \Mockery::mock(ThreeTrendLineController::class);
        $controller->shouldReceive('analysis')->twice()->andReturn(response()->json(['data' => []]));
        $this->app->instance(ThreeTrendLineController::class, $controller);
        $user = new User(); $user->id = 1;
        $this->assertSame([], app(ChartShapeMonitoring::class)->run($user));
        $this->travel(21)->seconds();
        $this->assertSame([], app(ChartShapeMonitoring::class)->run($user));
        $this->assertSame([], app(ChartShapeMonitoring::class)->run($user));
    }

    public function test_scheduled_commands_process_each_registered_user(): void
    {
        Schema::create('users', function (Blueprint $table) { $table->id(); });
        Schema::create('chart_simulated_accounts', function (Blueprint $table) { $table->id(); $table->integer('user_id'); });
        DB::table('users')->insert([['id' => 1], ['id' => 2], ['id' => 3]]);
        DB::table('chart_simulated_accounts')->insert([['user_id' => 1], ['user_id' => 2]]);
        DB::table('chart_shape_monitoring_contexts')->insert([
            ['user_id' => 1, 'strategy' => 1, 'symbol' => 'BTCUSDT', 'exchange' => 'bybit', 'timeframe' => '1m'],
            ['user_id' => 2, 'strategy' => 1, 'symbol' => 'BTCUSDT', 'exchange' => 'bybit', 'timeframe' => '1m'],
        ]);
        $monitored = [];
        $reconciled = [];
        $monitor = \Mockery::mock(ChartShapeMonitoring::class);
        $monitor->shouldReceive('run')->twice()->andReturnUsing(function ($user) use (&$monitored) { $monitored[] = $user->id; return []; });
        $reconciliation = \Mockery::mock(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class);
        $reconciliation->shouldReceive('run')->twice()->andReturnUsing(function ($user) use (&$reconciled) { $reconciled[] = $user->id; return []; });
        $this->app->instance(ChartShapeMonitoring::class, $monitor);
        $this->app->instance(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class, $reconciliation);
        $this->artisan('chart:monitor-shapes')->assertSuccessful();
        $this->artisan('chart:reconcile-simulated-orders')->assertSuccessful();
        $this->assertEqualsCanonicalizing([1, 2], $monitored);
        $this->assertEqualsCanonicalizing([1, 2], $reconciled);
    }
}
