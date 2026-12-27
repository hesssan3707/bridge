<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_shape_monitoring_contexts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('symbol', 32);
            $table->unsignedInteger('strategy');
            $table->string('exchange', 32);
            $table->string('timeframe', 10);
            $table->timestamps();
            $table->unique(['user_id', 'symbol', 'strategy', 'exchange', 'timeframe'], 'chart_shape_monitoring_context_unique');
        });
        foreach (['chart_trend_line_validations' => 'trend_line_id', 'chart_trend_zone_formations' => 'third_line_id'] as $table => $column) {
            if (!Schema::hasTable($table)) continue;
            $contexts = DB::table($table . ' as context')->join('strategy_trend_lines as shape', 'shape.id', '=', 'context.' . $column)
                ->select('shape.user_id', 'shape.symbol', 'shape.strategy_id as strategy', 'context.exchange', 'context.timeframe')->distinct()->get();
            foreach ($contexts as $context) {
                DB::table('chart_shape_monitoring_contexts')->insertOrIgnore((array) $context + ['created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_shape_monitoring_contexts');
    }
};
