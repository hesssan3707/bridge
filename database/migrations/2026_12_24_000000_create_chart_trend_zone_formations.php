<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_trend_zone_formations', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('first_line_id')->constrained('strategy_trend_lines')->cascadeOnDelete();
            $table->foreignId('second_line_id')->constrained('strategy_trend_lines')->cascadeOnDelete();
            $table->foreignId('third_line_id')->constrained('strategy_trend_lines')->cascadeOnDelete();
            $table->string('exchange', 32);
            $table->string('timeframe', 10);
            $table->string('direction', 4);
            $table->unsignedBigInteger('formed_at');
            $table->unique(['first_line_id', 'second_line_id', 'third_line_id', 'exchange', 'timeframe', 'direction'], 'chart_trend_zone_formation_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_trend_zone_formations');
    }
};
