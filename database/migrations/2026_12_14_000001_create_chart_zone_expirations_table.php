<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_zone_expirations', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('trend_line_id')->constrained('strategy_trend_lines')->cascadeOnDelete();
            $table->string('exchange', 30);
            $table->string('direction', 4);
            $table->boolean('stopped');
            $table->unsignedBigInteger('expired_at');
            $table->unsignedBigInteger('deletable_at');
            $table->unique(['trend_line_id', 'exchange']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_zone_expirations');
    }
};
