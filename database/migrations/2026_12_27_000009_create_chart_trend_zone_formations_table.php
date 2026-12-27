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
CREATE TABLE `chart_trend_zone_formations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `first_line_id` bigint unsigned NOT NULL,
  `second_line_id` bigint unsigned NOT NULL,
  `third_line_id` bigint unsigned NOT NULL,
  `exchange` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `timeframe` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `direction` varchar(4) COLLATE utf8mb4_unicode_ci NOT NULL,
  `formed_at` bigint unsigned NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `chart_trend_zone_formation_unique` (`first_line_id`,`second_line_id`,`third_line_id`,`exchange`,`timeframe`,`direction`),
  KEY `chart_trend_zone_formations_second_line_id_foreign` (`second_line_id`),
  KEY `chart_trend_zone_formations_third_line_id_foreign` (`third_line_id`),
  CONSTRAINT `chart_trend_zone_formations_first_line_id_foreign` FOREIGN KEY (`first_line_id`) REFERENCES `strategy_trend_lines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chart_trend_zone_formations_second_line_id_foreign` FOREIGN KEY (`second_line_id`) REFERENCES `strategy_trend_lines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chart_trend_zone_formations_third_line_id_foreign` FOREIGN KEY (`third_line_id`) REFERENCES `strategy_trend_lines` (`id`) ON DELETE CASCADE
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
            Schema::dropIfExists('chart_trend_zone_formations');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


