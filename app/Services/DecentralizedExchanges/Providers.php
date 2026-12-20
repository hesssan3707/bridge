<?php

namespace App\Services\DecentralizedExchanges;

use Illuminate\Support\Facades\DB;

class Providers
{
    public const NAMES = ['lighter' => 'Lighter', 'aster' => 'Aster'];

    public static function enabled(string $provider): bool
    {
        return isset(self::NAMES[$provider]) && ! DB::table('disabled_exchanges')->where('name', 'dex:'.$provider)->exists();
    }
}
