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
            $table->integer('end_time'); $table->decimal('end_price'); $table->timestamps();
            $table->decimal('stop_loss_price', 24, 10)->nullable(); $table->decimal('take_profit_price', 24, 10)->nullable();
            $table->boolean('third_break_confirmed')->nullable(); $table->unsignedBigInteger('third_break_confirmed_at')->nullable(); $table->string('third_break_timeframe')->nullable();
            $table->decimal('manual_entry_one', 24, 10)->nullable(); $table->decimal('manual_entry_two', 24, 10)->nullable();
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
    }

    private function chartRequest(array $parameters): Request
    {
        $request = Request::create('/', 'GET', $parameters);
        $request->setUserResolver(fn () => $this->user);
        return $request;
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

    public function test_third_line_break_decision_can_be_changed_and_is_scoped_to_owner(): void
    {
        $controller = new ThreeTrendLineController();
        $shape = ['symbol' => 'ETHUSDT', 'strategy' => 1, 'shape_type' => 'trendline', 'start_time' => 10, 'start_price' => 100, 'end_time' => 20, 'end_price' => 110];
        $id = $controller->store($this->chartRequest($shape))->getData(true)['id'];
        $controller->confirmBreak($this->chartRequest(['strategy' => 1, 'timeframe' => '5m', 'confirmed' => true]), $id);
        $line = DB::table('strategy_trend_lines')->where('id', $id)->first();
        $this->assertEquals(1, $line->third_break_confirmed);
        $this->assertSame('5m', $line->third_break_timeframe);
        $this->assertNotNull($line->third_break_confirmed_at);
        $controller->confirmBreak($this->chartRequest(['strategy' => 1, 'timeframe' => '5m', 'confirmed' => false]), $id);
        $line = DB::table('strategy_trend_lines')->where('id', $id)->first();
        $this->assertEquals(0, $line->third_break_confirmed);
        $this->assertNull($line->third_break_confirmed_at);
        DB::table('strategy_trend_lines')->where('id', $id)->update(['user_id' => 2]);
        $this->expectException(HttpException::class);
        $controller->confirmBreak($this->chartRequest(['strategy' => 1, 'timeframe' => '5m', 'confirmed' => true]), $id);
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

    public function test_break_in_another_timeframe_deletes_the_third_line_globally(): void
    {
        $this->app->instance(ChartAnalysis::class, new ChartAnalysis([1 => new StrategyOne()]));
        $ids = [];
        foreach ([[0, 80, 600, 92], [200, 87, 600, 107], [440, 108, 800, 144]] as [$start, $price, $end, $endPrice]) {
            $ids[] = DB::table('strategy_trend_lines')->insertGetId([
                'user_id' => 1, 'strategy_id' => 1, 'symbol' => 'ETHUSDT', 'timeframe' => 'all',
                'shape_type' => 'trendline', 'auto_extend' => true, 'start_time' => $start,
                'start_price' => $price, 'end_time' => $end, 'end_price' => $endPrice,
            ]);
        }
        $candles = [
            ['time' => 0, 'open' => 81, 'high' => 82, 'low' => 80, 'close' => 81],
            ['time' => 60, 'open' => 85, 'high' => 86, 'low' => 84, 'close' => 85],
            ['time' => 90, 'open' => 88, 'high' => 89, 'low' => 87, 'close' => 88],
            ['time' => 120, 'open' => 89, 'high' => 90, 'low' => 88, 'close' => 89],
            ['time' => 180, 'open' => 84, 'high' => 85, 'low' => 83.6, 'close' => 84.5],
            ['time' => 240, 'open' => 90, 'high' => 91, 'low' => 89, 'close' => 90],
            ['time' => 260, 'open' => 100, 'high' => 101, 'low' => 99, 'close' => 100],
            ['time' => 280, 'open' => 100, 'high' => 101, 'low' => 99, 'close' => 100],
            ['time' => 300, 'open' => 97, 'high' => 98, 'low' => 96, 'close' => 97],
            ['time' => 320, 'open' => 97, 'high' => 98, 'low' => 96, 'close' => 97],
            ['time' => 360, 'open' => 96, 'high' => 97, 'low' => 95, 'close' => 96],
            ['time' => 380, 'open' => 111, 'high' => 112, 'low' => 110, 'close' => 111],
            ['time' => 440, 'open' => 109, 'high' => 110, 'low' => 108, 'close' => 109],
            ['time' => 500, 'open' => 118, 'high' => 119, 'low' => 117, 'close' => 118],
            ['time' => 560, 'open' => 126, 'high' => 127, 'low' => 125, 'close' => 126],
            ['time' => 600, 'open' => 131, 'high' => 132, 'low' => 130, 'close' => 131],
            ['time' => 620, 'open' => 133, 'high' => 134, 'low' => 132, 'close' => 133],
            ['time' => 680, 'open' => 133, 'high' => 134, 'low' => 132, 'close' => 133],
            ['time' => 740, 'open' => 143, 'high' => 144, 'low' => 142, 'close' => 143],
            ['time' => 800, 'open' => 140, 'high' => 142, 'low' => 130, 'close' => 132],
            ['time' => 860, 'open' => 100, 'high' => 102, 'low' => 98, 'close' => 99],
        ];
        $mock = \Mockery::mock(FuturesController::class);
        $mock->shouldReceive('marketChartData')->andReturnUsing(static fn (Request $request) => response()->json(['data' => [
            'exchange' => 'bybit', 'timeframes' => ['1m', '5m'], 'timeframe' => $request->input('timeframe'),
            'candles' => $request->input('timeframe') === '1m' ? $candles : [], 'has_more' => false,
        ]]));
        $this->app->instance(FuturesController::class, $mock);
        $response = (new ThreeTrendLineController())->analysis($this->chartRequest(['symbol' => 'ETHUSDT', 'timeframe' => '5m', 'strategy' => 1]), app(ChartAnalysis::class))->getData(true)['data'];
        $this->assertSame([$ids[2]], $response['deleted_trend_line_ids']);
        $this->assertSame(0, DB::table('strategy_trend_lines')->where('id', $ids[2])->count());
        $this->assertSame(2, DB::table('strategy_trend_lines')->count());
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
