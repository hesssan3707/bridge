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
CREATE TABLE `tickets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `title` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `category` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'issue',
  `reply` text COLLATE utf8mb4_unicode_ci,
  `replied_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tickets_user_id_title_description_unique` (`user_id`,`title`,`description`(50)),
  KEY `tickets_user_id_index` (`user_id`),
  KEY `tickets_status_index` (`status`),
  KEY `tickets_replied_by_foreign` (`replied_by`)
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
            Schema::dropIfExists('tickets');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


