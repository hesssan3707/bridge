<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('prices', 'is_confirmed')) {
            Schema::table('prices', fn (Blueprint $table) => $table->boolean('is_confirmed')->default(false));
        }
        if (!Schema::hasIndex('prices', 'prices_confirmation_index')) {
            Schema::table('prices', fn (Blueprint $table) => $table->index(['is_confirmed', 'timestamp'], 'prices_confirmation_index'));
        }
        if (!Schema::hasTable('archived_prices')) Schema::create('archived_prices', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->unsignedBigInteger('id')->primary();
            $table->string('market');
            $table->string('exchange', 32);
            $table->string('timeframe');
            $table->string('source', 20);
            $table->decimal('price', 18, 8);
            $table->decimal('open', 18, 8)->nullable();
            $table->decimal('high', 18, 8)->nullable();
            $table->decimal('low', 18, 8)->nullable();
            $table->timestamp('timestamp');
            $table->boolean('is_confirmed')->default(false);
            $table->timestamps();
        });
        if (DB::getDriverName() === 'mysql') DB::statement('ALTER TABLE archived_prices ENGINE=InnoDB');
        if (!Schema::hasIndex('archived_prices', 'archived_prices_confirmation_index')) {
            Schema::table('archived_prices', fn (Blueprint $table) => $table->index(['is_confirmed', 'timestamp'], 'archived_prices_confirmation_index'));
        }
        if (!Schema::hasTable('candle_reconciliation_progress')) Schema::create('candle_reconciliation_progress', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('exchange', 32);
            $table->string('market', 64);
            $table->string('timeframe', 10);
            $table->bigInteger('target');
            $table->bigInteger('next_end');
            $table->unique(['exchange', 'market', 'timeframe'], 'candle_reconciliation_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candle_reconciliation_progress');
        Schema::dropIfExists('archived_prices');
        Schema::table('prices', function (Blueprint $table): void {
            $table->dropIndex('prices_confirmation_index');
            $table->dropColumn('is_confirmed');
        });
    }
};
