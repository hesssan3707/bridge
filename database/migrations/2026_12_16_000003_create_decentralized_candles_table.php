<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('decentralized_candles', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 16);
            $table->string('market', 32);
            $table->string('timeframe', 8);
            $table->unsignedBigInteger('open_time');
            foreach (['open', 'high', 'low', 'close'] as $field) $table->decimal($field, 36, 18);
            $table->timestamps();
            $table->unique(['provider', 'market', 'timeframe', 'open_time'], 'dex_candles_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('decentralized_candles');
    }
};
