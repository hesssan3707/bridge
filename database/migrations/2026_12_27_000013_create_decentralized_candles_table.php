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
CREATE TABLE `decentralized_candles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `provider` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `market` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `timeframe` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `open_time` bigint unsigned NOT NULL,
  `open` decimal(36,18) NOT NULL,
  `high` decimal(36,18) NOT NULL,
  `low` decimal(36,18) NOT NULL,
  `close` decimal(36,18) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dex_candles_unique` (`provider`,`market`,`timeframe`,`open_time`)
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
            Schema::dropIfExists('decentralized_candles');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


