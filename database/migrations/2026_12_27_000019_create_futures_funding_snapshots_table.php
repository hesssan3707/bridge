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
CREATE TABLE `futures_funding_snapshots` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exchange` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `symbol` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `funding_rate` decimal(20,10) DEFAULT NULL,
  `open_interest` decimal(32,10) DEFAULT NULL,
  `total_market_value` decimal(32,10) DEFAULT NULL,
  `metric_time` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `futures_funding_snapshots_exchange_symbol_metric_time_index` (`exchange`,`symbol`,`metric_time`),
  KEY `futures_funding_snapshots_metric_time_index` (`metric_time`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            Schema::dropIfExists('futures_funding_snapshots');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


