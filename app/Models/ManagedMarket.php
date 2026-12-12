<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManagedMarket extends Model
{
    protected $table = 'markets';

    protected $fillable = [
        'symbol',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /** @return array<int, string> */
    public static function activeSymbols(): array
    {
        return static::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->pluck('symbol')
            ->all();
    }
}
