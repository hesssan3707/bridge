<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prices', function (Blueprint $table) {
            $table->string('exchange', 32)->default('bybit')->after('market');
            $table->index(['exchange', 'market', 'timeframe', 'timestamp'], 'prices_exchange_candle_index');
        });

        DB::table('prices')->where('source', 'binance')->update(['exchange' => 'binance']);

        Schema::create('candle_sync_states', function (Blueprint $table) {
            $table->id();
            $table->string('exchange', 32);
            $table->string('market');
            $table->timestamp('start_at');
            $table->timestamp('verified_from')->nullable();
            $table->timestamp('verified_through')->nullable();
            $table->timestamps();
            $table->unique(['exchange', 'market']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candle_sync_states');
        Schema::table('prices', function (Blueprint $table) {
            $table->dropIndex('prices_exchange_candle_index');
            $table->dropColumn('exchange');
        });
    }
};
