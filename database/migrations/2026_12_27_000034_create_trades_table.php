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
CREATE TABLE `trades` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_exchange_id` bigint unsigned NOT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT '0',
  `symbol` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `side` enum('Buy','Sell') COLLATE utf8mb4_unicode_ci NOT NULL,
  `order_type` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `leverage` decimal(5,2) NOT NULL,
  `qty` decimal(20,8) NOT NULL,
  `avg_entry_price` decimal(20,8) NOT NULL,
  `avg_exit_price` decimal(20,8) NOT NULL,
  `pnl` decimal(20,8) NOT NULL,
  `order_id` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `closed_by_user` tinyint(1) NOT NULL DEFAULT '0',
  `multi_step_order_ids` text COLLATE utf8mb4_unicode_ci,
  `synchronized` tinyint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `trades_user_exchange_id_closed_at_index` (`user_exchange_id`,`closed_at`),
  KEY `trades_order_id_index` (`order_id`),
  KEY `trades_symbol_index` (`symbol`),
  KEY `trades_closed_at_index` (`closed_at`),
  KEY `trades_pnl_index` (`pnl`),
  KEY `trades_user_exchange_id_is_demo_index` (`user_exchange_id`,`is_demo`)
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
            Schema::dropIfExists('trades');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


