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
CREATE TABLE `user_bans` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT '0',
  `trade_id` bigint unsigned DEFAULT NULL,
  `ban_type` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `price_below` decimal(20,8) DEFAULT NULL,
  `price_above` decimal(20,8) DEFAULT NULL,
  `lifted_by_price` tinyint(1) NOT NULL DEFAULT '0',
  `starts_at` datetime NOT NULL,
  `ends_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_bans_user_id_is_demo_ends_at_index` (`user_id`,`is_demo`,`ends_at`),
  KEY `user_bans_user_id_is_demo_ban_type_index` (`user_id`,`is_demo`,`ban_type`)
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
            Schema::dropIfExists('user_bans');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


