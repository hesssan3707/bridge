<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('strategy_trend_lines', 'shape_type')) {
            Schema::table('strategy_trend_lines', function (Blueprint $table) {
                $table->string('shape_type', 24)->default('trendline')->after('timeframe');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('strategy_trend_lines', 'shape_type')) {
            Schema::table('strategy_trend_lines', function (Blueprint $table) {
                $table->dropColumn('shape_type');
            });
        }
    }
};
