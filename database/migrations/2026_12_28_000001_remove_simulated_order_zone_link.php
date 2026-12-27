<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('chart_simulated_orders', 'trend_line_id')) return;
        foreach (DB::table('chart_simulated_orders')->select('trend_line_id', 'state')->cursor() as $order) {
            $state = json_decode($order->state, true);
            if ($order->trend_line_id !== null || !is_array($state) || empty($state['independent'])) {
                throw new RuntimeException('Legacy simulated orders exist; removing their zone link would lose data.');
            }
        }
        Schema::table('chart_simulated_orders', function (Blueprint $table) {
            $table->dropForeign(DB::getDriverName() === 'sqlite' ? ['trend_line_id'] : 'chart_order_zone_fk');
            $table->dropUnique('chart_simulated_orders_trend_line_id_unique');
            $table->dropColumn('trend_line_id');
        });
    }

    public function down(): void
    {
        Schema::table('chart_simulated_orders', function (Blueprint $table) {
            $table->foreignId('trend_line_id')->nullable()->unique();
            $table->foreign('trend_line_id', 'chart_order_zone_fk')->references('id')->on('strategy_trend_lines')->nullOnDelete();
        });
    }
};
