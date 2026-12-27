<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_trade_zone_exits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trend_line_id')->constrained('strategy_trend_lines')->cascadeOnDelete();
            $table->string('exchange');
            $table->string('timeframe', 10);
            $table->string('geometry_hash', 64);
            $table->unsignedBigInteger('exited_at');
            $table->string('direction', 4)->nullable();
            $table->timestamps();
            $table->unique(['trend_line_id', 'exchange', 'timeframe']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_trade_zone_exits');
    }
};
