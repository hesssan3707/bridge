<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') return;

        foreach ([
            ['chart_simulated_accounts', 'user_id', 'users', 'CASCADE', 'chart_account_user_fk'],
            ['chart_simulated_orders', 'account_id', 'chart_simulated_accounts', 'CASCADE', 'chart_order_account_fk'],
            ['chart_simulated_orders', 'trend_line_id', 'strategy_trend_lines', 'SET NULL', 'chart_order_zone_fk'],
        ] as [$table, $column, $parent, $action, $name]) {
            $existing = DB::selectOne('SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ?', [$table, $column, $parent, 'id']);
            if ($existing) continue;

            $orphans = DB::table("{$table} as child")->leftJoin("{$parent} as parent", "child.{$column}", '=', 'parent.id')
                ->whereNotNull("child.{$column}")->whereNull('parent.id')->exists();
            if ($orphans) throw new RuntimeException("Cannot restore {$name}: orphaned records require review.");

            DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` FOREIGN KEY (`{$column}`) REFERENCES `{$parent}` (`id`) ON DELETE {$action}");
        }
    }

    public function down(): void
    {
    }
};
