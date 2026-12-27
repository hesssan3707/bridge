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

class ArchiveHistoryTest extends TestCase
{
    public function test_archive_keeps_latest_5000_candles_per_market_and_timeframe(): void
    {
        foreach (['prices', 'archived_prices'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id(); $table->string('exchange'); $table->string('market'); $table->string('timeframe'); $table->string('source');
                $table->timestamp('timestamp'); $table->double('open'); $table->double('high'); $table->double('low'); $table->double('price');
                $table->boolean('is_confirmed'); $table->timestamps();
            });
        }
        $rows = [];
        foreach (range(1, 5002) as $number) $rows[] = ['exchange'=>'bybit','market'=>'BTCUSDT','timeframe'=>'1m','source'=>'test','timestamp'=>gmdate('Y-m-d H:i:s',$number * 60),'open'=>1,'high'=>2,'low'=>1,'price'=>2,'is_confirmed'=>true];
        foreach (array_chunk($rows, 100) as $batch) DB::table('prices')->insert($batch);
        DB::table('prices')->insert(['exchange'=>'bybit','market'=>'ETHUSDT','timeframe'=>'1m','source'=>'test','timestamp'=>gmdate('Y-m-d H:i:s',60),'open'=>1,'high'=>2,'low'=>1,'price'=>2,'is_confirmed'=>true]);
        require base_path('routes/console.php');
        \Illuminate\Support\Facades\Artisan::call('prices:archive-candles');
        $this->assertSame(5000, DB::table('prices')->where('market','BTCUSDT')->count());
        $this->assertSame(2, DB::table('archived_prices')->where('market','BTCUSDT')->count());
        $this->assertSame(gmdate('Y-m-d H:i:s',180), DB::table('prices')->where('market','BTCUSDT')->min('timestamp'));
        $this->assertSame(1, DB::table('prices')->where('market','ETHUSDT')->count());
    }

    public function test_archive_and_live_candles_merge_in_order_with_live_precedence(): void
    {
        Schema::create('markets', function (Blueprint $table) { $table->id(); $table->string('symbol'); $table->boolean('is_active'); });
        Schema::create('economic_news', function (Blueprint $table) { $table->id(); $table->string('country'); $table->string('event'); $table->string('impact'); $table->string('estimate')->nullable(); $table->string('previous')->nullable(); $table->timestamp('event_at'); });
        Schema::create('archived_prices', function (Blueprint $table) { $table->id(); $table->string('exchange'); $table->string('market'); $table->string('timeframe'); $table->timestamp('timestamp'); $table->double('open'); $table->double('high'); $table->double('low'); $table->double('price'); });
        DB::table('markets')->insert(['symbol' => 'BTCUSDT', 'is_active' => true]);
        foreach ([60, 120, 180] as $time) DB::table('archived_prices')->insert(['exchange'=>'bybit','market'=>'BTCUSDT','timeframe'=>'5m','timestamp'=>gmdate('Y-m-d H:i:s',$time),'open'=>1,'high'=>2,'low'=>1,'price'=>1]);
        $chart = \Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->once()->andReturn(response()->json(['data'=>['exchange'=>'bybit','timeframe'=>'5m','has_more'=>false,'candles'=>[['time'=>120,'open'=>1,'high'=>2,'low'=>1,'close'=>2],['time'=>240,'open'=>1,'high'=>2,'low'=>1,'close'=>2]]]]));
        $this->app->instance(FuturesController::class, $chart);
        $user = new User(); $user->id = 1; $user->email = 'hesssan3506@gmail.com';
        $request = Request::create('/', 'GET', ['symbol'=>'BTCUSDT','timeframe'=>'5m']); $request->setUserResolver(fn () => $user);
        $candles = (new ChartHistoryController())->data($request)->getData(true)['candles'];
        $this->assertSame([60,120,180,240], array_column($candles, 'time'));
        $this->assertSame(2, $candles[1]['close']);
    }
}
