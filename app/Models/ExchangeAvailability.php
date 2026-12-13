<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

class ExchangeAvailability
{
    public static function enabled(string $name): bool
    {
        return isset(UserExchange::$exchanges[$name])
            && !DB::table('disabled_exchanges')->where('name', $name)->exists();
    }

    public static function visible($query): void
    {
        if (!request()->is('admin/*')) {
            $query->whereNotIn($query->qualifyColumn('exchange_name'), DB::table('disabled_exchanges')->select('name'));
        }
    }
}
