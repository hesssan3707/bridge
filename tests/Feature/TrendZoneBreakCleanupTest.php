<?php

namespace Tests\Feature;

use App\Services\ThreeTrendLines\TrendZoneBreakCleanup;
use App\Services\ThreeTrendLines\TrendLineSnapshots;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TrendZoneBreakCleanupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.trend_cleanup' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        DB::setDefaultConnection('trend_cleanup');
        Schema::create('strategy_trend_lines', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->integer('strategy_id'); $table->string('symbol');
            $table->string('shape_type'); $table->integer('start_time'); $table->integer('end_time');
            $table->float('start_price'); $table->float('end_price');
        });
        Schema::create('chart_trend_zone_formations', function (Blueprint $table) {
            $table->id(); $table->foreignId('first_line_id')->constrained('strategy_trend_lines')->cascadeOnDelete();
            $table->foreignId('second_line_id')->constrained('strategy_trend_lines')->cascadeOnDelete();
            $table->foreignId('third_line_id')->constrained('strategy_trend_lines')->cascadeOnDelete();
            $table->string('exchange'); $table->string('timeframe'); $table->string('direction'); $table->integer('formed_at'); $table->boolean('active');
        });
        Schema::create('chart_trend_line_validations', function (Blueprint $table) {
            $table->id(); $table->foreignId('trend_line_id')->constrained('strategy_trend_lines')->cascadeOnDelete();
            $table->string('exchange'); $table->string('timeframe'); $table->string('geometry_hash'); $table->text('quality');
        });
        foreach ([1, 2, 3] as $id) {
            DB::table('strategy_trend_lines')->insert(['id' => $id, 'user_id' => 1, 'strategy_id' => 1, 'symbol' => 'BTCUSDT', 'shape_type' => 'trendline', 'start_time' => 100, 'end_time' => 200, 'start_price' => 10, 'end_price' => 20]);
        }
        DB::table('chart_trend_zone_formations')->insert(['first_line_id' => 1, 'second_line_id' => 2, 'third_line_id' => 3, 'exchange' => 'bybit', 'timeframe' => '1m', 'direction' => 'sell', 'formed_at' => 250, 'active' => false]);
        DB::table('chart_trend_line_validations')->insert(['trend_line_id' => 2, 'exchange' => 'bybit', 'timeframe' => '1m', 'geometry_hash' => TrendLineSnapshots::geometryHash(100, 200, 10.0, 20.0), 'quality' => json_encode(['valid' => false, 'stopped_at' => 240])]);
    }

    public function test_closed_break_after_formation_deletes_third_line_even_after_zone_expiry(): void
    {
        $this->assertSame([3], app(TrendZoneBreakCleanup::class)->run(1, 'BTCUSDT', 1, 'bybit', '1m'));
        $this->assertDatabaseMissing('strategy_trend_lines', ['id' => 3]);
        $this->assertDatabaseCount('chart_trend_zone_formations', 0);
        $this->assertDatabaseHas('strategy_trend_lines', ['id' => 2]);
    }

    public function test_wrong_context_and_stale_geometry_do_not_delete_line(): void
    {
        $service = app(TrendZoneBreakCleanup::class);
        $this->assertSame([], $service->run(1, 'BTCUSDT', 1, 'bybit', '5m'));
        $this->assertSame([], $service->run(2, 'BTCUSDT', 1, 'bybit', '1m'));
        DB::table('strategy_trend_lines')->where('id', 2)->update(['end_price' => 21]);
        $this->assertSame([], $service->run(1, 'BTCUSDT', 1, 'bybit', '1m'));
        $this->assertDatabaseHas('strategy_trend_lines', ['id' => 3]);
    }

    public function test_break_before_formation_does_not_delete_line(): void
    {
        DB::table('chart_trend_zone_formations')->update(['formed_at' => 300]);
        $this->assertSame([], app(TrendZoneBreakCleanup::class)->run(1, 'BTCUSDT', 1, 'bybit', '1m'));
    }

    public function test_invalid_contact_without_a_confirmed_break_does_not_delete_line(): void
    {
        DB::table('chart_trend_line_validations')->update(['quality' => json_encode(['valid' => false, 'has_invalid_contacts' => true])]);
        $this->assertSame([], app(TrendZoneBreakCleanup::class)->run(1, 'BTCUSDT', 1, 'bybit', '1m'));
        $this->assertDatabaseHas('strategy_trend_lines', ['id' => 3]);
    }
}
