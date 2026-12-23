<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_stop_loss_risks', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('trend_line_id');
            $table->unsignedBigInteger('user_id');
            $table->string('symbol');
            $table->string('exchange', 30);
            $table->unsignedInteger('strategy_id');
            $table->unsignedBigInteger('started_at');
            $table->unsignedBigInteger('ends_at');
            $table->unique(['trend_line_id', 'exchange']);
            $table->index(['user_id', 'symbol', 'strategy_id', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_stop_loss_risks');
    }
};
