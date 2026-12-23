<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') return;

        foreach ([
            ['chart_zone_expirations', 'chart_expiration_zone_fk'],
            ['chart_trend_line_validations', 'chart_validation_zone_fk'],
        ] as [$table, $name]) {
            DB::table($table)->whereNotExists(function ($query) use ($table) {
                $query->selectRaw('1')->from('strategy_trend_lines')->whereColumn('strategy_trend_lines.id', "{$table}.trend_line_id");
            })->delete();
            $existing = DB::selectOne('SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME = ?', [$table, 'trend_line_id', 'strategy_trend_lines']);
            if (!$existing) DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` FOREIGN KEY (`trend_line_id`) REFERENCES `strategy_trend_lines` (`id`) ON DELETE CASCADE");
        }
    }

    public function down(): void
    {
    }
};
