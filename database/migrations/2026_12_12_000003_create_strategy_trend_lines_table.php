<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_trend_lines', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('symbol', 20)->default('ETHUSDT');
            $table->string('timeframe', 10);
            $table->unsignedBigInteger('start_time');
            $table->decimal('start_price', 24, 10);
            $table->unsignedBigInteger('end_time');
            $table->decimal('end_price', 24, 10);
            $table->timestamps();
            $table->index(['user_id', 'symbol', 'timeframe']);
            $table->index(['symbol', 'timeframe', 'start_time', 'end_time']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_trend_lines');
    }
};
