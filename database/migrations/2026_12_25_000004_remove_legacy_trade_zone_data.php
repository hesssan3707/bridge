<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('chart_zone_settings');
        Schema::dropIfExists('chart_zone_expirations');
        Schema::dropIfExists('chart_stop_loss_risks');
        Schema::dropIfExists('chart_trade_zone_exits');
        Schema::table('strategy_trend_lines', function (Blueprint $table) {
            $table->dropColumn(['stop_loss_price', 'take_profit_price', 'manual_entry_one', 'manual_entry_two']);
        });
    }

    public function down(): void
    {
        Schema::table('strategy_trend_lines', function (Blueprint $table) {
            $table->decimal('stop_loss_price', 24, 10)->nullable();
            $table->decimal('take_profit_price', 24, 10)->nullable();
            $table->decimal('manual_entry_one', 24, 10)->nullable();
            $table->decimal('manual_entry_two', 24, 10)->nullable();
        });
        foreach ([
            '2026_12_14_000001_create_chart_zone_expirations_table.php',
            '2026_12_14_000004_create_chart_stop_loss_risks_table.php',
            '2026_12_23_000002_create_chart_zone_settings.php',
            '2026_12_25_000000_create_chart_trade_zone_exits.php',
        ] as $migration) {
            (require __DIR__ . DIRECTORY_SEPARATOR . $migration)->up();
        }
    }
};
