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
CREATE TABLE `futures_order_dispatches` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_exchange_id` bigint unsigned NOT NULL,
  `is_demo` tinyint(1) NOT NULL,
  `symbol` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `client_order_id` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `local_order_id` bigint unsigned DEFAULT NULL,
  `exchange_order_id` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `order_parameters` json NOT NULL,
  `local_attributes` json NOT NULL,
  `state` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `futures_dispatch_client_unique` (`user_exchange_id`,`is_demo`,`client_order_id`),
  KEY `futures_dispatch_unresolved_index` (`user_exchange_id`,`is_demo`,`symbol`,`state`)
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
            Schema::dropIfExists('futures_order_dispatches');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


