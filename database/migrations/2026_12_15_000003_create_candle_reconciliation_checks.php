<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('candle_reconciliation_checks')) {
            Schema::create('candle_reconciliation_checks', function (Blueprint $table): void {
                $table->id();
                $table->string('exchange', 20);
                $table->string('market', 64);
                $table->string('timeframe', 10);
                $table->bigInteger('last_success');
            });
        } else {
            Schema::table('candle_reconciliation_checks', function (Blueprint $table): void {
                $table->string('exchange', 20)->change();
                $table->string('market', 64)->change();
                $table->string('timeframe', 10)->change();
            });
        }
        if (!Schema::hasIndex('candle_reconciliation_checks', ['exchange', 'market', 'timeframe'], 'unique')) {
            Schema::table('candle_reconciliation_checks', fn (Blueprint $table) => $table->unique(['exchange', 'market', 'timeframe']));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('candle_reconciliation_checks');
    }
};
