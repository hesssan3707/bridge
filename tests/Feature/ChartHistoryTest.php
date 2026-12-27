<?php

namespace Tests\Feature;

use App\Http\Controllers\ChartHistoryController;
use App\Http\Controllers\FuturesController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ChartHistoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $table) { $table->id(); });
        Schema::create('markets', function (Blueprint $table) { $table->id(); $table->string('symbol'); $table->boolean('is_active'); });
        Schema::create('economic_news', function (Blueprint $table) {
            $table->id(); $table->string('country'); $table->string('event'); $table->string('impact');
            $table->string('estimate')->nullable(); $table->string('previous')->nullable(); $table->timestamp('event_at');
        });
        Schema::create('chart_history_sessions', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->string('name'); $table->string('symbol');
            $table->string('exchange'); $table->string('timeframe'); $table->longText('candles');
            $table->longText('news'); $table->longText('state'); $table->timestamps();
        });
        DB::table('users')->insert(['id' => 1]);
        DB::table('markets')->insert(['symbol' => 'BTCUSDT', 'is_active' => true]);
    }

    private function historyRequest(array $data = [], int $userId = 1): Request
    {
        $user = new User(); $user->id = $userId; $user->email = 'hesssan3506@gmail.com';
        $request = Request::create('/', 'POST', $data); $request->setUserResolver(fn () => $user);
        return $request;
    }

    public function test_session_snapshots_all_pages_and_restores_saved_state(): void
    {
        $chart = \Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->twice()->andReturnUsing(function (Request $request) {
            $time = $request->input('before') ? 100 : 200;
            return response()->json(['data' => ['exchange' => 'bybit', 'timeframe' => '5m', 'has_more' => $time === 200,
                'candles' => [['time' => $time, 'open' => 1, 'high' => 2, 'low' => 1, 'close' => 2]]]]);
        });
        $this->app->instance(FuturesController::class, $chart);
        $controller = new ChartHistoryController();
        $id = $controller->store($this->historyRequest(['name' => 'test', 'symbol' => 'BTCUSDT', 'timeframe' => '5m']))->getData(true)['id'];
        $state = ['position' => 0, 'speed' => 3, 'shapes' => [['type' => 'trendline', 'start' => ['time' => 100, 'price' => 1], 'end' => ['time' => 200, 'price' => 2]]]];
        $controller->update($this->historyRequest(['state' => $state]), $id);
        $result = $controller->show($this->historyRequest(), $id)->getData(true);
        $this->assertSame([100, 200], array_column($result['candles'], 'time'));
        $this->assertSame($state, $result['state']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $controller->show($this->historyRequest([], 2), $id);
    }

    public function test_fourth_session_is_rejected_before_loading_candles(): void
    {
        foreach (range(1, 3) as $number) {
            DB::table('chart_history_sessions')->insert([
                'user_id' => 1, 'name' => (string) $number, 'symbol' => 'BTCUSDT', 'exchange' => 'bybit',
                'timeframe' => '5m', 'candles' => '[]', 'news' => '[]', 'state' => '{}',
            ]);
        }
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        (new ChartHistoryController())->store($this->historyRequest(['name' => 'fourth', 'symbol' => 'BTCUSDT', 'timeframe' => '5m']));
    }

    public function test_saving_uses_the_snapshot_currently_visible_to_the_user(): void
    {
        $snapshot = ['exchange' => 'bybit', 'candles' => [['time' => 100, 'open' => 1, 'high' => 2, 'low' => 1, 'close' => 2]], 'news' => []];
        $controller = new ChartHistoryController();
        $id = $controller->store($this->historyRequest(['name' => 'test', 'symbol' => 'BTCUSDT', 'timeframe' => '5m', 'snapshot' => $snapshot]))->getData(true)['id'];
        $this->assertSame($snapshot['candles'], $controller->show($this->historyRequest(), $id)->getData(true)['candles']);
    }
}
