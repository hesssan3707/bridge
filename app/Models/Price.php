<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Price extends Model
{
    use HasFactory;

    protected $fillable = [
        'market',
        'exchange',
        'timeframe',
        'source',
        'price',
        'open',
        'high',
        'low',
        'timestamp',
        'is_confirmed',
    ];

    protected $casts = [
        'timestamp' => 'datetime',
        'is_confirmed' => 'boolean',
    ];

    public function getTimestampAttribute($value): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value, in_array($this->attributes['exchange'] ?? 'bybit', ['bybit', 'weex', 'lighter', 'aster'], true) ? 'UTC' : null);
    }
}
