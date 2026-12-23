<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('user_periods', function (Blueprint $table) {
                $table->dateTime('started_at')->change();
                $table->dateTime('ended_at')->nullable()->change();
            });
        } else {
            DB::statement('ALTER TABLE `user_periods` MODIFY COLUMN `started_at` DATETIME NOT NULL');
            DB::statement('ALTER TABLE `user_periods` MODIFY COLUMN `ended_at` DATETIME NULL DEFAULT NULL');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('user_periods', function (Blueprint $table) {
                $table->timestamp('started_at')->change();
                $table->timestamp('ended_at')->nullable()->change();
            });
        } else {
            DB::statement('ALTER TABLE `user_periods` MODIFY COLUMN `started_at` TIMESTAMP NOT NULL');
            DB::statement('ALTER TABLE `user_periods` MODIFY COLUMN `ended_at` TIMESTAMP NULL DEFAULT NULL');
        }
    }
};
