<?php

namespace Tests\Feature;

use App\Services\ThreeTrendLines\ChartTradingSessions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ChartTradingSessionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.session_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('session_test');
        Schema::create('users', function (Blueprint $table) { $table->id(); });
        Schema::create('strategy_trend_lines', function (Blueprint $table) { $table->id(); $table->integer('user_id'); });
        Schema::create('chart_simulated_accounts', function (Blueprint $table) { $table->id(); $table->integer('user_id')->unique(); $table->decimal('balance'); $table->timestamps(); });
        Schema::create('chart_simulated_orders', function (Blueprint $table) { $table->id(); $table->integer('account_id'); $table->string('status'); });
        Schema::create('chart_zone_settings', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->integer('trend_line_id'); });
        Schema::create('chart_zone_expirations', function (Blueprint $table) { $table->id(); $table->integer('trend_line_id'); });
        Schema::create('chart_trend_line_validations', function (Blueprint $table) { $table->id(); $table->integer('trend_line_id'); });
        Schema::create('chart_stop_loss_risks', function (Blueprint $table) { $table->id(); $table->integer('user_id'); });
        Schema::create('chart_trading_preferences', function (Blueprint $table) { $table->integer('user_id')->primary(); $table->boolean('orders_enabled'); $table->timestamps(); });
        Schema::create('chart_trading_session_history', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->longText('snapshot'); $table->timestamps(); });
        DB::table('users')->insert([['id' => 1], ['id' => 2]]);
    }

    public function test_start_archives_and_resets_only_the_users_data(): void
    {
        DB::table('strategy_trend_lines')->insert([['id' => 1, 'user_id' => 1], ['id' => 2, 'user_id' => 2]]);
        DB::table('chart_simulated_accounts')->insert([['id' => 1, 'user_id' => 1, 'balance' => 850], ['id' => 2, 'user_id' => 2, 'balance' => 900]]);
        DB::table('chart_simulated_orders')->insert([['account_id' => 1, 'status' => 'open'], ['account_id' => 2, 'status' => 'open']]);
        DB::table('chart_zone_settings')->insert(['user_id' => 1, 'trend_line_id' => 1]);
        $service = app(ChartTradingSessions::class);
        $service->setEnabled(1, false);
        $service->start(1);
        $history = $service->history(1);
        $this->assertCount(1, $history);
        $this->assertEquals(850, $history[0]['balance']);
        $this->assertSame(0, $history[0]['trades']);
        $snapshot = json_decode(DB::table('chart_trading_session_history')->value('snapshot'), true);
        $this->assertCount(1, $snapshot['orders']);
        $this->assertCount(1, $snapshot['shapes']);
        $this->assertCount(1, $snapshot['zone_settings']);
        $this->assertEquals(1000, DB::table('chart_simulated_accounts')->where('user_id', 1)->value('balance'));
        $this->assertSame(0, DB::table('strategy_trend_lines')->where('user_id', 1)->count());
        $this->assertSame(1, DB::table('strategy_trend_lines')->where('user_id', 2)->count());
        $this->assertSame(1, DB::table('chart_simulated_orders')->count());
        $this->assertSame([], $service->history(2));
        $this->assertFalse($service->enabled(1));
        $this->assertTrue($service->enabled(2));
    }
}
