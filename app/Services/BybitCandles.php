<?php

namespace App\Services;

use App\Models\ManagedMarket;
use App\Models\Price;
use Illuminate\Support\Facades\DB;

class BybitCandles
{
    public const DURATIONS = ['1m'=>60, '5m'=>300, '15m'=>900, '1h'=>3600, '4h'=>14400, '1d'=>86400];
    private array $last = [];

    public function record(array $event): void
    {
        $bar = $event['bar'];
        $market = $event['symbol'];
        $exchange = $event['exchange'] ?? 'bybit';
        if (!in_array($exchange, ['bybit', 'weex', 'aster', 'lighter'], true)) return;
        $key = $exchange . ':' . $market;
        $minute = intdiv((int) $bar['start'], 1000);
        $current = intdiv(time(), 60) * 60;
        if ($minute !== $current || $event['ts'] <= ($this->last[$key] ?? 0)) {
            return;
        }
        foreach (['open','high','low','close'] as $field) {
            if (!is_numeric($bar[$field] ?? null) || !is_finite((float) $bar[$field]) || $bar[$field] <= 0) {
                return;
            }
        }
        if ($bar['low'] > min($bar['open'], $bar['close']) || $bar['high'] < max($bar['open'], $bar['close'])) {
            return;
        }
        DB::transaction(function () use ($market, $minute, $bar, $exchange) {
            if (!ManagedMarket::where('symbol', $market)->where('is_active', true)->lockForUpdate()->first()
                || DB::table('disabled_exchanges')->where('name', in_array($exchange, ['aster', 'lighter'], true) ? 'dex:'.$exchange : $exchange)->exists() || time() >= $minute + 60) {
                return;
            }
            foreach (self::DURATIONS as $frame => $seconds) {
                $start = intdiv($minute, $seconds) * $seconds;
                $keys = ['exchange'=>$exchange, 'market'=>$market, 'timeframe'=>$frame, 'timestamp'=>gmdate('Y-m-d H:i:s', $start)];
                $row = Price::firstOrNew($keys);
                $merge = $frame !== '1m' && $row->exists && $row->open !== null;
                if ($frame !== '1m' && !$merge && $minute !== $start) {
                    continue;
                }
                $row->fill([
                    'open'=>$merge ? $row->open : $bar['open'],
                    'high'=>$merge ? max($row->high, $bar['high']) : $bar['high'],
                    'low'=>$merge ? min($row->low, $bar['low']) : $bar['low'],
                    'price'=>$bar['close'], 'source'=>$exchange . '-ws', 'is_confirmed'=>false,
                ]);
                if ($row->isDirty()) {
                    $row->save();
                } elseif ($frame === '1m' && (!$row->updated_at || $row->updated_at->timestamp <= time() - 10)) {
                    $row->touch();
                }
            }
        }, 5);
        $this->last[$key] = $event['ts'];
    }
}
