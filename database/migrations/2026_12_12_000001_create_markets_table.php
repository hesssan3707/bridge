<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULT_MARKETS = [
        'BTCUSDT', 'ETHUSDT', 'BNBUSDT', 'TRXUSDT', 'CAKEUSDT', 'ATOMUSDT', 'SOLUSDT',
        'ADAUSDT', 'DOTUSDT', 'DOGEUSDT', 'XRPUSDT', 'LTCUSDT', 'LINKUSDT',
    ];

    public function up(): void
    {
        Schema::create('markets', function (Blueprint $table): void {
            $table->id();
            $table->string('symbol', 20)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        $now = now();
        DB::table('markets')->insert(array_map(static fn (string $symbol): array => [
            'symbol' => $symbol,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], self::DEFAULT_MARKETS));
    }

    public function down(): void
    {
        Schema::dropIfExists('markets');
    }
};
