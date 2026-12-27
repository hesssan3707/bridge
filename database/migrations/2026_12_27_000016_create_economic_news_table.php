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
CREATE TABLE `economic_news` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `country` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `event` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `impact` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `unit` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `estimate` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `previous` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actual` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `event_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `economic_news_event_key_unique` (`event_key`),
  KEY `economic_news_country_index` (`country`),
  KEY `economic_news_event_at_index` (`event_at`)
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
            Schema::dropIfExists('economic_news');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


