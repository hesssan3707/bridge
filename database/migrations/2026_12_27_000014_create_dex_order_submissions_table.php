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
CREATE TABLE `dex_order_submissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_exchange_id` bigint unsigned NOT NULL,
  `provider` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_fingerprint` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `client_order_id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parameter_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parameters` json NOT NULL,
  `state` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `transaction_hash` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `exchange_order_id` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `exchange_status` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dex_submission_identity_unique` (`provider`,`account_fingerprint`,`client_order_id`),
  KEY `dex_order_submissions_user_exchange_id_state_index` (`user_exchange_id`,`state`)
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
            Schema::dropIfExists('dex_order_submissions');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


