<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RemoveSimulatedOrderZoneLinkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.order_schema_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('order_schema_test');
        Schema::create('strategy_trend_lines', function (Blueprint $table) { $table->id(); });
        Schema::create('chart_simulated_orders', function (Blueprint $table) {
            $table->id(); $table->foreignId('trend_line_id')->nullable()->unique(); $table->text('state');
            $table->foreign('trend_line_id', 'chart_order_zone_fk')->references('id')->on('strategy_trend_lines')->nullOnDelete();
        });
    }

    public function test_removes_link_without_losing_independent_orders(): void
    {
        DB::table('chart_simulated_orders')->insert(['id' => 1, 'state' => '{"independent":true}']);
        $migration = require (getenv('ORDER_MIGRATION_PATH') ?: database_path('migrations/2026_12_28_000001_remove_simulated_order_zone_link.php'));
        $migration->up();
        $this->assertFalse(Schema::hasColumn('chart_simulated_orders', 'trend_line_id'));
        $this->assertSame('{"independent":true}', DB::table('chart_simulated_orders')->where('id', 1)->value('state'));
    }

    public function test_refuses_to_remove_link_when_old_orders_exist(): void
    {
        DB::table('strategy_trend_lines')->insert(['id' => 1]);
        DB::table('chart_simulated_orders')->insert(['id' => 1, 'trend_line_id' => 1, 'state' => '{}']);
        $migration = require (getenv('ORDER_MIGRATION_PATH') ?: database_path('migrations/2026_12_28_000001_remove_simulated_order_zone_link.php'));
        try { $migration->up(); $this->fail('Legacy order must prevent schema removal.'); }
        catch (\RuntimeException $exception) { $this->assertStringContainsString('Legacy simulated orders', $exception->getMessage()); }
        $this->assertTrue(Schema::hasColumn('chart_simulated_orders', 'trend_line_id'));
        $this->assertEquals(1, DB::table('chart_simulated_orders')->where('id', 1)->value('trend_line_id'));
    }
}
