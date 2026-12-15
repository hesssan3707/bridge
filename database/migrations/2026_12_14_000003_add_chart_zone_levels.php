<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_trend_lines', function (Blueprint $table) {
            $table->decimal('stop_loss_price', 24, 10)->nullable();
            $table->decimal('take_profit_price', 24, 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('strategy_trend_lines', function (Blueprint $table) {
            $table->dropColumn(['stop_loss_price', 'take_profit_price']);
        });
    }
};
