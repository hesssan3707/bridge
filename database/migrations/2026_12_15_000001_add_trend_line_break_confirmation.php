<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('strategy_trend_lines', function (Blueprint $table) {
            $table->boolean('third_break_confirmed')->nullable();
            $table->unsignedBigInteger('third_break_confirmed_at')->nullable();
            $table->string('third_break_timeframe', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('strategy_trend_lines', function (Blueprint $table) {
            $table->dropColumn(['third_break_confirmed', 'third_break_confirmed_at', 'third_break_timeframe']);
        });
    }
};
