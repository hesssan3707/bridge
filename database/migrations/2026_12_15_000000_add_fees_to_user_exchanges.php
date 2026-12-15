<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('user_exchanges', function (Blueprint $table) {
            $table->decimal('maker_fee', 10, 8)->default(0.002);
            $table->decimal('taker_fee', 10, 8)->default(0.006);
        });
    }

    public function down(): void
    {
        Schema::table('user_exchanges', function (Blueprint $table) {
            $table->dropColumn(['maker_fee', 'taker_fee']);
        });
    }
};
