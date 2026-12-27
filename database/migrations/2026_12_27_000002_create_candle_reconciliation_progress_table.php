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
CREATE TABLE `candle_reconciliation_progress` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exchange` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `market` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `timeframe` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `target` bigint NOT NULL,
  `next_end` bigint NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `candle_reconciliation_key` (`exchange`,`market`,`timeframe`)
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
            Schema::dropIfExists('candle_reconciliation_progress');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


