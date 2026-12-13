<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candle_sync_states', function (Blueprint $table): void {
            $table->timestamp('audit_next')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('candle_sync_states', function (Blueprint $table): void {
            $table->dropColumn('audit_next');
        });
    }
};
