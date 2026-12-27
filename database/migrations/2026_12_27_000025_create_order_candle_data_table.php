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
CREATE TABLE `order_candle_data` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint unsigned NOT NULL,
  `exchange` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `symbol` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entry_price` decimal(16,8) DEFAULT NULL,
  `exit_price` decimal(16,8) DEFAULT NULL,
  `entry_time` timestamp NULL DEFAULT NULL,
  `exit_time` timestamp NULL DEFAULT NULL,
  `candles_m1` json DEFAULT NULL,
  `candles_m5` json DEFAULT NULL,
  `candles_m15` json DEFAULT NULL,
  `candles_h1` json DEFAULT NULL,
  `candles_h4` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_candle_data_order_id_unique` (`order_id`)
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
            Schema::dropIfExists('order_candle_data');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


