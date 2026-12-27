<?php

namespace Tests\Feature;

use App\Http\Controllers\FuturesController;
use App\Models\User;
use App\Services\ThreeTrendLines\SimulatedCandleReconciliation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CandleOutageTest extends TestCase
{
    public function test_stale_feed_pauses_order_until_candles_return(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestampUTC(1201));
        Schema::create('chart_simulated_accounts', function (Blueprint $table) { $table->id(); $table->integer('user_id'); });
        Schema::create('chart_simulated_orders', function (Blueprint $table) { $table->id(); $table->integer('account_id'); $table->string('symbol'); $table->string('status'); $table->text('state'); $table->timestamps(); });
        Schema::create('prices', function (Blueprint $table) { $table->id(); $table->string('exchange'); $table->string('market'); $table->string('timeframe'); $table->timestamp('timestamp'); $table->double('open'); $table->double('high'); $table->double('low'); $table->boolean('is_confirmed'); $table->timestamp('updated_at')->nullable(); });
        DB::table('chart_simulated_accounts')->insert(['id'=>1,'user_id'=>1]);
        DB::table('chart_simulated_orders')->insert(['id'=>1,'account_id'=>1,'symbol'=>'BTCUSDT','status'=>'open','state'=>json_encode(['independent'=>true,'timeframe'=>'1m','exchange'=>'bybit','last_candle_time'=>1140]),'created_at'=>now(),'updated_at'=>now()]);
        DB::table('prices')->insert(['exchange'=>'bybit','market'=>'BTCUSDT','timeframe'=>'1m','timestamp'=>gmdate('Y-m-d H:i:s',1080),'open'=>1,'high'=>2,'low'=>1,'is_confirmed'=>true]);
        $user = new User(); $user->id=1;
        $service=app(SimulatedCandleReconciliation::class);
        $this->assertCount(1,$service->run($user));
        $this->assertSame(1140,json_decode(DB::table('chart_simulated_orders')->where('id',1)->value('state'),true)['candle_outage']['since']);
        DB::table('prices')->insert(['exchange'=>'bybit','market'=>'BTCUSDT','timeframe'=>'1m','timestamp'=>gmdate('Y-m-d H:i:s',1200),'open'=>1,'high'=>2,'low'=>1,'is_confirmed'=>false,'updated_at'=>now()]);
        $chart=\Mockery::mock(FuturesController::class);
        $chart->shouldReceive('marketChartData')->once()->andReturn(response()->json(['data'=>['exchange'=>'bybit','timeframe'=>'1m','candles'=>[['time'=>1140]],'has_more'=>false]]));
        $this->app->instance(FuturesController::class,$chart);
        $this->assertSame([],$service->run($user));
        $this->assertArrayNotHasKey('candle_outage',json_decode(DB::table('chart_simulated_orders')->where('id',1)->value('state'),true));
        $this->travelBack();
    }
}
