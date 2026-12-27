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
CREATE TABLE `chart_simulated_orders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint unsigned NOT NULL,
  `trend_line_id` bigint unsigned DEFAULT NULL,
  `symbol` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `side` varchar(4) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `risk_percent` decimal(8,4) NOT NULL,
  `risk_amount` decimal(24,8) NOT NULL,
  `last_price` decimal(24,10) NOT NULL,
  `state` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `chart_simulated_orders_trend_line_id_unique` (`trend_line_id`),
  KEY `chart_simulated_orders_account_id_side_status_index` (`account_id`,`side`,`status`),
  CONSTRAINT `chart_order_account_fk` FOREIGN KEY (`account_id`) REFERENCES `chart_simulated_accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chart_order_zone_fk` FOREIGN KEY (`trend_line_id`) REFERENCES `strategy_trend_lines` (`id`) ON DELETE SET NULL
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
            Schema::dropIfExists('chart_simulated_orders');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};


