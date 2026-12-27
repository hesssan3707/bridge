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
CREATE TABLE `spot_orders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_exchange_id` bigint unsigned NOT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT '0',
  `order_id` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `order_link_id` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `symbol` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `base_coin` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `quote_coin` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `side` enum('Buy','Sell') COLLATE utf8mb4_unicode_ci NOT NULL,
  `order_type` enum('Market','Limit') COLLATE utf8mb4_unicode_ci NOT NULL,
  `qty` decimal(20,8) NOT NULL,
  `executed_qty` decimal(20,8) DEFAULT NULL,
  `executed_price` decimal(20,8) DEFAULT NULL,
  `commission` decimal(20,8) DEFAULT NULL,
  `commission_asset` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `price` decimal(20,8) DEFAULT NULL,
  `time_in_force` enum('GTC','IOC','FOK') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'GTC',
  `status` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'New',
  `order_created_at` timestamp NULL DEFAULT NULL,
  `filled_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `order_updated_at` timestamp NULL DEFAULT NULL,
  `raw_response` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `spot_orders_user_exchange_id_status_index` (`user_exchange_id`,`status`),
  KEY `spot_orders_order_id_index` (`order_id`),
  KEY `spot_orders_symbol_index` (`symbol`),
  KEY `spot_orders_status_index` (`status`),
  KEY `spot_orders_order_created_at_index` (`order_created_at`),
  KEY `spot_orders_user_exchange_id_is_demo_index` (`user_exchange_id`,`is_demo`)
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
            Schema::dropIfExists('spot_orders');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


