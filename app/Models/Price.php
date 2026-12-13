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
    ];

    protected $casts = [
        'timestamp' => 'datetime',
    ];

    public function getTimestampAttribute($value): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value, in_array($this->attributes['exchange'] ?? 'bybit', ['bybit', 'weex'], true) ? 'UTC' : null);
    }
}
