<?php

namespace App\Services\ThreeTrendLines;

class TrendLineValidity
{
    public function evaluate(array $line, array $candles, int $duration, int $until): array
    {
        $start = (int) $line['start'];
        $end = (int) $line['end'];
        if ($duration <= 0 || $end <= $start) {
            return ['valid' => false, 'contacts' => 0, 'coverage' => 0.0];
        }

        $orientation = $line['slope'] > 0 ? 1 : -1;
        $groups = [];
        $nonContactCandles = 3;
        $stoppedAt = null;
        foreach ($candles as $candle) {
            $time = (int) $candle['time'];
            if ($time < $start || $time > $end || $time + $duration > $until) {
                continue;
            }
            if (!isset($candle['high'], $candle['low'], $candle['close'])) {
                continue;
            }
            $height = (float) $candle['high'] - (float) $candle['low'];
            if ($height <= 0) {
                continue;
            }
            $price = (float) $line['price'] + ($time - $start) * (float) $line['slope'];
            if ($orientation * ((float) $candle['close'] - $price) < -$height * 0.1) {
                $stoppedAt = $time;
                break;
            }
            $tolerance = $height * 0.25;
            if ($price >= (float) $candle['low'] - $tolerance && $price <= (float) $candle['high'] + $tolerance) {
                if ($nonContactCandles >= 3) {
                    $groups[] = $time;
                }
                $nonContactCandles = 0;
            } else {
                $nonContactCandles++;
            }
        }

        $coverage = count($groups) >= 2 ? (end($groups) - $groups[0]) / ($end - $start) : 0.0;
        return ['valid' => count($groups) >= 2 && $coverage >= 0.2, 'contacts' => count($groups), 'coverage' => $coverage, 'stopped_at' => $stoppedAt];
    }
}
