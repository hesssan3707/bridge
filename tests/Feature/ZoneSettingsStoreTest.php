<?php

namespace Tests\Feature;

use App\Services\ThreeTrendLines\ZoneSettingsStore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class ZoneSettingsStoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.zone_settings_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('zone_settings_test');
        Schema::create('users', function (Blueprint $table) { $table->id(); });
        Schema::create('strategy_trend_lines', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->integer('strategy_id'); $table->string('shape_type');
            $table->decimal('start_price'); $table->decimal('end_price');
        });
        Schema::create('chart_zone_settings', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->integer('trend_line_id')->unique();
            $table->string('direction'); $table->decimal('risk_percent'); $table->text('entries'); $table->timestamps();
        });
        Schema::create('chart_zone_expirations', function (Blueprint $table) { $table->id(); $table->integer('trend_line_id'); $table->string('exchange'); });
        Schema::create('chart_simulated_orders', function (Blueprint $table) { $table->id(); $table->integer('trend_line_id'); $table->string('status'); });
        DB::table('users')->insert(['id' => 1]);
        DB::table('strategy_trend_lines')->insert([
            ['id' => 1, 'user_id' => 1, 'strategy_id' => 1, 'shape_type' => 'trade_zone', 'start_price' => 90, 'end_price' => 110],
            ['id' => 2, 'user_id' => 1, 'strategy_id' => 1, 'shape_type' => 'trade_zone', 'start_price' => 90, 'end_price' => 110],
        ]);
    }

    public function test_saves_partial_allocation_and_updates_existing_settings(): void
    {
        $store = app(ZoneSettingsStore::class);
        $store->save(1, 1, 1, 'buy', 'bybit', null, 10, [['price' => 100, 'volume' => 25]]);
        $store->save(1, 1, 1, 'buy', 'bybit', null, 8, [['price' => 99, 'volume' => 50]]);
        $row = DB::table('chart_zone_settings')->where('trend_line_id', 1)->first();
        $this->assertEquals(8, $row->risk_percent);
        $this->assertEquals([['price' => 99, 'volume' => 50]], json_decode($row->entries, true));
        $this->assertSame(1, DB::table('chart_zone_settings')->count());
    }

    public function test_total_directional_risk_is_limited(): void
    {
        $store = app(ZoneSettingsStore::class);
        $store->save(1, 1, 1, 'buy', 'bybit', null, 20, [['price' => 100, 'volume' => 50]]);
        $this->expectException(InvalidArgumentException::class);
        $store->save(1, 2, 1, 'buy', 'bybit', null, 11, [['price' => 100, 'volume' => 50]]);
    }

    public function test_deleted_zones_do_not_consume_directional_risk(): void
    {
        DB::table('chart_zone_settings')->insert([
            'user_id' => 1, 'trend_line_id' => 99, 'direction' => 'buy', 'risk_percent' => 30,
            'entries' => json_encode([['price' => 100, 'volume' => 100]]),
        ]);
        $settings = app(ZoneSettingsStore::class)->save(1, 1, 1, 'buy', 'bybit', null, 10, [['price' => 100, 'volume' => 100]]);
        $this->assertEquals(10, $settings['risk']);
    }

    public function test_active_order_prevents_editing(): void
    {
        DB::table('chart_simulated_orders')->insert(['trend_line_id' => 1, 'status' => 'open']);
        $this->expectException(InvalidArgumentException::class);
        app(ZoneSettingsStore::class)->save(1, 1, 1, 'buy', 'bybit', null, 10, [['price' => 100, 'volume' => 50]]);
    }

    public function test_entry_count_is_checked_against_the_locked_zone_height(): void
    {
        DB::table('strategy_trend_lines')->where('id', 1)->update(['start_price' => 100, 'end_price' => 100.1]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Too many entries');
        app(ZoneSettingsStore::class)->save(1, 1, 1, 'buy', 'bybit', null, 5, [
            ['price' => 100.02, 'volume' => 50], ['price' => 100.08, 'volume' => 50],
        ], 1, true);
    }

    public function test_disabled_orders_cannot_save_entries(): void
    {
        Schema::create('chart_trading_preferences', function (Blueprint $table) { $table->integer('user_id')->primary(); $table->boolean('orders_enabled'); });
        DB::table('chart_trading_preferences')->insert(['user_id' => 1, 'orders_enabled' => false]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Orders are disabled.');
        app(ZoneSettingsStore::class)->save(1, 1, 1, 'buy', 'bybit', null, 5, [['price' => 100, 'volume' => 100]]);
    }
}
