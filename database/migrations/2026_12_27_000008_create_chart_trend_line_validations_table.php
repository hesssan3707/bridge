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
CREATE TABLE `chart_trend_line_validations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `trend_line_id` bigint unsigned NOT NULL,
  `exchange` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `timeframe` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `geometry_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `quality` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `input` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `ignored_contacts` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `chart_line_validation_unique` (`trend_line_id`,`exchange`,`timeframe`),
  CONSTRAINT `chart_validation_zone_fk` FOREIGN KEY (`trend_line_id`) REFERENCES `strategy_trend_lines` (`id`) ON DELETE CASCADE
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
            Schema::dropIfExists('chart_trend_line_validations');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


