<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_trend_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('initial_zone_start_time')->nullable();
        });
        DB::table('strategy_trend_lines')->where('shape_type', 'trade_zone')->update([
            'initial_zone_start_time' => DB::raw('CASE WHEN start_time < end_time THEN start_time ELSE end_time END'),
        ]);
    }

    public function down(): void
    {
        Schema::table('strategy_trend_lines', function (Blueprint $table) {
            $table->dropColumn('initial_zone_start_time');
        });
    }
};
