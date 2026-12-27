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
CREATE TABLE `orders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_exchange_id` bigint unsigned NOT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT '0',
  `order_id` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `order_link_id` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `symbol` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ETHUSDT',
  `entry_price` decimal(10,4) NOT NULL,
  `tp` decimal(10,4) NOT NULL,
  `sl` decimal(10,4) NOT NULL,
  `steps` int NOT NULL DEFAULT '1',
  `expire_minutes` int DEFAULT NULL,
  `status` enum('pending','filled','canceled','cancelled','expired','closed') COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `is_locked` tinyint(1) NOT NULL DEFAULT '0',
  `side` enum('buy','sell') COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(12,8) NOT NULL,
  `balance_at_creation` decimal(16,4) DEFAULT NULL,
  `initial_risk_percent` decimal(5,2) DEFAULT NULL,
  `filled_quantity` decimal(12,8) DEFAULT NULL,
  `average_price` decimal(10,4) DEFAULT NULL,
  `entry_low` decimal(10,4) DEFAULT NULL,
  `entry_high` decimal(10,4) DEFAULT NULL,
  `cancel_price` decimal(10,4) DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `filled_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `orders_user_exchange_id_status_index` (`user_exchange_id`,`status`),
  KEY `orders_order_id_index` (`order_id`),
  KEY `orders_symbol_index` (`symbol`),
  KEY `orders_status_index` (`status`),
  KEY `orders_user_exchange_id_is_demo_index` (`user_exchange_id`,`is_demo`)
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
            Schema::dropIfExists('orders');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


