<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_trend_lines', function (Blueprint $table) {
            $table->unsignedInteger('strategy_id')->default(1);
            $table->index(['user_id', 'symbol', 'strategy_id']);
        });
    }

    public function down(): void
    {
        Schema::table('strategy_trend_lines', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'symbol', 'strategy_id']);
            $table->dropColumn('strategy_id');
        });
    }
};
