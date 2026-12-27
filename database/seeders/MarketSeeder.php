<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MarketSeeder extends Seeder
{
    public function run(): void
    {
        $symbols = [
            'BTCUSDT', 'ETHUSDT', 'BNBUSDT', 'TRXUSDT', 'CAKEUSDT', 'ATOMUSDT', 'SOLUSDT',
            'ADAUSDT', 'DOTUSDT', 'DOGEUSDT', 'XRPUSDT', 'LTCUSDT', 'LINKUSDT',
        ];
        $now = now();
        DB::table('markets')->insertOrIgnore(array_map(static fn (string $symbol): array => [
            'symbol' => $symbol, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $symbols));
    }
}

