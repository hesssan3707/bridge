<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_exchanges', function (Blueprint $table) {
            $table->text('api_passphrase')->nullable();
            $table->text('demo_api_passphrase')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_exchanges', function (Blueprint $table) {
            $table->dropColumn(['api_passphrase', 'demo_api_passphrase']);
        });
    }
};
