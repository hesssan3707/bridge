<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RemoveLegacyTradeZoneDataTest extends TestCase
{
    public function test_migration_removes_old_zone_data_and_can_restore_its_schema(): void
    {
        config(['database.connections.legacy_cleanup_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('legacy_cleanup_test');
        Schema::create('users', function (Blueprint $table) { $table->id(); });
        Schema::create('strategy_trend_lines', function (Blueprint $table) {
            $table->id();
            $table->decimal('stop_loss_price')->nullable();
            $table->decimal('take_profit_price')->nullable();
            $table->decimal('manual_entry_one')->nullable();
            $table->decimal('manual_entry_two')->nullable();
        });
        foreach (['chart_zone_settings', 'chart_zone_expirations', 'chart_stop_loss_risks', 'chart_trade_zone_exits'] as $name) {
            Schema::create($name, function (Blueprint $table) { $table->id(); });
        }
        DB::table('strategy_trend_lines')->insert(['id' => 7, 'stop_loss_price' => 90]);
        $migration = require database_path('migrations/2026_12_25_000004_remove_legacy_trade_zone_data.php');
        $migration->up();

        $this->assertDatabaseHas('strategy_trend_lines', ['id' => 7]);
        $this->assertFalse(Schema::hasColumn('strategy_trend_lines', 'stop_loss_price'));
        $this->assertFalse(Schema::hasTable('chart_zone_settings'));
        $this->assertFalse(Schema::hasTable('chart_zone_expirations'));
        $this->assertFalse(Schema::hasTable('chart_stop_loss_risks'));
        $this->assertFalse(Schema::hasTable('chart_trade_zone_exits'));

        $migration->down();
        $this->assertTrue(Schema::hasColumn('strategy_trend_lines', 'stop_loss_price'));
        $this->assertTrue(Schema::hasColumn('strategy_trend_lines', 'manual_entry_one'));
        $this->assertTrue(Schema::hasTable('chart_zone_settings'));
        $this->assertTrue(Schema::hasTable('chart_zone_expirations'));
        $this->assertTrue(Schema::hasTable('chart_stop_loss_risks'));
        $this->assertTrue(Schema::hasTable('chart_trade_zone_exits'));
    }
}
