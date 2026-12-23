<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') return;

        foreach ([
            'strategy_trend_lines',
            'chart_zone_expirations',
            'chart_stop_loss_risks',
            'chart_trend_line_validations',
            'chart_simulated_accounts',
            'chart_simulated_orders',
            'chart_zone_settings',
            'chart_trading_preferences',
            'chart_trading_session_history',
        ] as $table) {
            if (!Schema::hasTable($table)) {
                throw new RuntimeException("Required chart table {$table} is missing.");
            }
            $status = DB::selectOne('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
            if (strcasecmp((string) ($status->ENGINE ?? ''), 'InnoDB') !== 0) {
                DB::statement("ALTER TABLE `{$table}` ENGINE=InnoDB");
            }
        }
    }

    public function down(): void
    {
    }
};
