<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            DB::unprepared(<<<'SQL'
CREATE TABLE `strategy_trend_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `symbol` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ETHUSDT',
  `timeframe` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `shape_type` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'trendline',
  `start_time` bigint unsigned NOT NULL,
  `start_price` decimal(24,10) NOT NULL,
  `end_time` bigint unsigned NOT NULL,
  `end_price` decimal(24,10) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `auto_extend` tinyint(1) NOT NULL DEFAULT '1',
  `strategy_id` int unsigned NOT NULL DEFAULT '1',
  `third_break_confirmed` tinyint(1) DEFAULT NULL,
  `third_break_confirmed_at` bigint unsigned DEFAULT NULL,
  `third_break_timeframe` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `initial_zone_start_time` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `strategy_trend_lines_user_id_symbol_timeframe_index` (`user_id`,`symbol`,`timeframe`),
  KEY `strategy_trend_lines_symbol_timeframe_start_time_end_time_index` (`symbol`,`timeframe`,`start_time`,`end_time`),
  KEY `strategy_trend_lines_user_id_symbol_strategy_id_index` (`user_id`,`symbol`,`strategy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            Schema::dropIfExists('strategy_trend_lines');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


