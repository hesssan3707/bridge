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
CREATE TABLE `user_exchanges` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `exchange_name` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `api_key` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `api_secret` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `demo_api_key` text COLLATE utf8mb4_unicode_ci,
  `demo_api_secret` text COLLATE utf8mb4_unicode_ci,
  `is_demo_active` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '0',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `status` enum('pending','approved','rejected','deactivated') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `activation_requested_at` timestamp NULL DEFAULT NULL,
  `activated_at` timestamp NULL DEFAULT NULL,
  `activated_by` bigint unsigned DEFAULT NULL,
  `deactivated_at` timestamp NULL DEFAULT NULL,
  `deactivated_by` bigint unsigned DEFAULT NULL,
  `user_reason` text COLLATE utf8mb4_unicode_ci,
  `admin_notes` text COLLATE utf8mb4_unicode_ci,
  `validation_results` json DEFAULT NULL,
  `last_validation_at` timestamp NULL DEFAULT NULL,
  `spot_access` tinyint(1) DEFAULT NULL,
  `futures_access` tinyint(1) DEFAULT NULL,
  `ip_access` tinyint(1) DEFAULT NULL,
  `validation_message` text COLLATE utf8mb4_unicode_ci,
  `demo_validation_results` json DEFAULT NULL,
  `demo_last_validation_at` timestamp NULL DEFAULT NULL,
  `demo_spot_access` tinyint(1) DEFAULT NULL,
  `demo_futures_access` tinyint(1) DEFAULT NULL,
  `demo_ip_access` tinyint(1) DEFAULT NULL,
  `demo_validation_message` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `api_passphrase` text COLLATE utf8mb4_unicode_ci,
  `demo_api_passphrase` text COLLATE utf8mb4_unicode_ci,
  `maker_fee` decimal(10,8) NOT NULL DEFAULT '0.00020000',
  `taker_fee` decimal(10,8) NOT NULL DEFAULT '0.00060000',
  `dex_credentials` longtext COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_exchanges_user_id_exchange_name_unique` (`user_id`,`exchange_name`),
  KEY `user_exchanges_activated_by_foreign` (`activated_by`),
  KEY `user_exchanges_deactivated_by_foreign` (`deactivated_by`),
  KEY `user_exchanges_user_id_is_active_index` (`user_id`,`is_active`),
  KEY `user_exchanges_user_id_is_default_index` (`user_id`,`is_default`),
  KEY `user_exchanges_status_index` (`status`)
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
            Schema::dropIfExists('user_exchanges');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


