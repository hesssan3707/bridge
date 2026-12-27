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
CREATE TABLE `prices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `market` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `exchange` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'bybit',
  `timeframe` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'binance',
  `price` decimal(18,8) NOT NULL,
  `open` decimal(18,8) DEFAULT NULL,
  `high` decimal(18,8) DEFAULT NULL,
  `low` decimal(18,8) DEFAULT NULL,
  `timestamp` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `is_confirmed` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `prices_market_timeframe_timestamp_index` (`market`,`timeframe`,`timestamp`),
  KEY `prices_exchange_candle_index` (`exchange`,`market`,`timeframe`,`timestamp`),
  KEY `prices_confirmation_index` (`exchange`,`market`,`timeframe`,`is_confirmed`,`timestamp`)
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
            Schema::dropIfExists('prices');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


