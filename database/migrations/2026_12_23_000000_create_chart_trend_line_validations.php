<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chart_trend_line_validations')) {
            Schema::table('chart_trend_line_validations', function (Blueprint $table) {
                $table->string('exchange', 32)->change();
                $table->string('timeframe', 10)->change();
                $table->unique(['trend_line_id', 'exchange', 'timeframe'], 'chart_line_validation_unique');
            });
            return;
        }
        Schema::create('chart_trend_line_validations', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('trend_line_id')->constrained('strategy_trend_lines')->cascadeOnDelete();
            $table->string('exchange', 32);
            $table->string('timeframe', 10);
            $table->string('geometry_hash', 64);
            $table->longText('quality');
            $table->longText('input');
            $table->longText('ignored_contacts');
            $table->timestamps();
            $table->unique(['trend_line_id', 'exchange', 'timeframe'], 'chart_line_validation_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_trend_line_validations');
    }
};
