<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prices', function (Blueprint $table) {
            $table->decimal('open', 18, 8)->nullable()->after('price');
            $table->decimal('high', 18, 8)->nullable()->after('open');
            $table->decimal('low', 18, 8)->nullable()->after('high');
        });
    }

    public function down(): void
    {
        Schema::table('prices', function (Blueprint $table) {
            $table->dropColumn(['open', 'high', 'low']);
        });
    }
};
