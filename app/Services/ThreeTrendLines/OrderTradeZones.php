<?php

namespace App\Services\ThreeTrendLines;

class OrderTradeZones
{
    public static function geometryHash(array $shape): string
    {
        return hash('sha256', json_encode([(int) $shape['start_time'], (int) $shape['end_time'],
            (float) $shape['start_price'], (float) $shape['end_price'], (bool) ($shape['auto_extend'] ?? false)]));
    }

    public function evaluate(array $context): array
    {
        $candles = $context['candles'] ?? [];
        if (preg_match('/^(\d+)([mhdw])$/i', $context['timeframe'] ?? '', $matches)) {
            $duration = (int) $matches[1] * ['m' => 60, 'h' => 3600, 'd' => 86400, 'w' => 604800][strtolower($matches[2])];
            $candles = array_values(array_filter($candles, static fn ($candle) => (int) $candle['time'] + $duration <= ($context['now'] ?? time())));
        }
        $latest = $candles ? end($candles) : null;
        $zones = [];
        foreach ($context['shapes'] ?? [] as $shape) {
            if (($shape['shape_type'] ?? null) !== 'trade_zone') continue;
            $lower = min((float) $shape['start_price'], (float) $shape['end_price']);
            $upper = max((float) $shape['start_price'], (float) $shape['end_price']);
            $touched = false;
            $exited = false;
            $direction = null;
            $remainingLower = $lower;
            $remainingUpper = $upper;
            $previousClose = null;
            $exitedAt = null;
            $geometryHash = self::geometryHash($shape);
            $consumptionEvents = [];
            $historyIncomplete = $candles && (int) $candles[0]['time'] > (int) $shape['start_time'];
            foreach ($candles as $candle) {
                if ($candle['time'] < $shape['start_time']) {
                    $previousClose = $candle['close'];
                    continue;
                }
                if (empty($shape['auto_extend']) && $candle['time'] > $shape['end_time']) break;
                $wasTouched = $touched;
                if (!$touched && $candle['low'] <= $upper && $candle['high'] >= $lower) {
                    $origin = $candle['open'] > $upper || $candle['open'] < $lower ? $candle['open'] : $previousClose;
                    $direction = $origin > $upper ? 'buy' : ($origin !== null && $origin < $lower ? 'sell' : null);
                    $touched = true;
                }
                $oldLower = $remainingLower;
                $oldUpper = $remainingUpper;
                if ($touched && $direction === 'buy') $remainingUpper = min($remainingUpper, max($lower, (float) $candle['low']));
                if ($touched && $direction === 'sell') $remainingLower = max($remainingLower, min($upper, (float) $candle['high']));
                if ((!$wasTouched && $touched) || $oldLower !== $remainingLower || $oldUpper !== $remainingUpper) {
                    $consumptionEvents[] = ['time' => (int) $candle['time'], 'lower' => $remainingLower, 'upper' => $remainingUpper];
                }
                $previousClose = $candle['close'];
            }
            $preview = !$touched && $latest ? ($latest['close'] > $upper ? 'buy' : ($latest['close'] < $lower ? 'sell' : null)) : null;
            $zones[] = ['id' => $shape['id'], 'direction' => $direction, 'preview_direction' => $preview,
                'lower' => $lower, 'upper' => $upper, 'start_time' => (int) $shape['start_time'],
                'remaining_lower' => $remainingLower, 'remaining_upper' => $remainingUpper,
                'end_time' => empty($shape['auto_extend']) ? (int) $shape['end_time'] : null,
                'touched' => $touched, 'exited' => $exited, 'exited_at' => $exitedAt, 'geometry_hash' => $geometryHash,
                'history_incomplete' => (bool) $historyIncomplete, 'consumption_events' => $consumptionEvents, 'base_score' => 5, 'overlap_bonus' => 0];
        }
        foreach ($zones as $index => $zone) {
            foreach ($zones as $otherIndex => $other) {
                if ($index === $otherIndex || $other['exited'] || $zone['exited']) continue;
                if ($zone['lower'] >= $other['lower'] && $zone['upper'] <= $other['upper']
                    && ($zone['upper'] - $zone['lower']) < ($other['upper'] - $other['lower'])
                    && $zone['start_time'] >= $other['start_time']
                    && ($other['end_time'] === null || ($zone['end_time'] !== null && $zone['end_time'] <= $other['end_time']))) {
                    $zones[$index]['overlap_bonus'] = 0.5;
                    break;
                }
            }
        }
        return $zones;
    }

    public function beforeCandle(array $zones, int $time): array
    {
        foreach ($zones as &$zone) {
            if (!array_key_exists('consumption_events', $zone)) continue;
            $zone['remaining_lower'] = $zone['lower'];
            $zone['remaining_upper'] = $zone['upper'];
            $zone['touched'] = false;
            foreach ($zone['consumption_events'] as $event) {
                if ($event['time'] >= $time) break;
                $zone['remaining_lower'] = $event['lower'];
                $zone['remaining_upper'] = $event['upper'];
                $zone['touched'] = true;
            }
        }
        unset($zone);
        return $zones;
    }
}
