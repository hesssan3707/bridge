<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('chart_trend_zone_formations', 'active')) {
            Schema::table('chart_trend_zone_formations', function (Blueprint $table) {
                $table->boolean('active')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('chart_trend_zone_formations', 'active')) {
            Schema::table('chart_trend_zone_formations', function (Blueprint $table) {
                $table->dropColumn('active');
            });
        }
    }
};
