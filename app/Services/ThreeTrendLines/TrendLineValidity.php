<?php

namespace App\Services\ThreeTrendLines;

class TrendLineValidity
{
    public function __construct(private ?SwingPoints $swings = null, private float $toleranceRatio = 0.1)
    {
    }

    public function evaluate(array $line, array $candles, int $duration, int $until): array
    {
        $start = (int) $line['start'];
        $end = (int) $line['end'];
        $slope = (float) $line['slope'];
        $result = ['valid' => false, 'contacts' => 0, 'coverage' => 0.0, 'spacing_valid' => false, 'structure_valid' => false, 'swing_available' => false, 'tolerance' => null, 'median_step' => null, 'representatives' => [], 'swing_count' => 0, 'stopped_at' => null];
        if ($duration <= 0 || $end <= $start || $slope == 0.0) return $result;
        $available = array_values(array_filter($candles, static fn ($candle) => isset($candle['time'], $candle['high'], $candle['low']) && (int) $candle['time'] >= $start && (int) $candle['time'] <= $end && (int) $candle['time'] + $duration <= $until));
        $points = ($this->swings ?? new SwingPoints())->detect($available);
        $steps = [];
        for ($index = 1; $index < count($points); $index++) {
            if ($points[$index]['type'] !== $points[$index - 1]['type']) {
                $step = abs($points[$index]['price'] - $points[$index - 1]['price']);
                if ($step > 0) $steps[] = $step;
            }
        }
        $tolerance = null;
        if ($steps) {
            sort($steps, SORT_NUMERIC);
            $middle = intdiv(count($steps), 2);
            $median = count($steps) % 2 ? $steps[$middle] : ($steps[$middle - 1] + $steps[$middle]) / 2;
            $tolerance = max(0, $this->toleranceRatio) * $median;
            $result['swing_available'] = true;
            $result['median_step'] = $median;
            $result['tolerance'] = $tolerance;
        }
        $length = ($end - $start) / $duration;
        $groups = [];
        $lastContactTime = null;
        foreach ($available as $index => $candle) {
            $time = (int) $candle['time'];
            $price = (float) $line['price'] + ($time - $start) * $slope;
            $low = (float) $candle['low'];
            $high = (float) $candle['high'];
            $distance = $price < $low ? $low - $price : ($price > $high ? $price - $high : 0.0);
            $sideAllowed = $slope > 0 ? $price <= $high : $price >= $low;
            if (!$sideAllowed || $distance > ($tolerance ?? max(0, $high - $low) * 0.25)) continue;
            $point = ['time' => $time, 'index' => $index, 'distance' => $distance];
            if ($lastContactTime === null || ($time - $lastContactTime) / $duration >= 0.07 * $length) {
                $groups[] = $point;
            } elseif ($distance < $groups[count($groups) - 1]['distance']) {
                $groups[count($groups) - 1] = $point;
            }
            $lastContactTime = $time;
        }
        $result['contacts'] = count($groups);
        $result['representatives'] = $groups;
        if (count($groups) >= 2) {
            $result['coverage'] = ($groups[count($groups) - 1]['time'] - $groups[0]['time']) / ($duration * $length);
            $result['spacing_valid'] = true;
            for ($index = 1; $index < count($groups); $index++) {
                if (($groups[$index]['time'] - $groups[$index - 1]['time']) / $duration < 0.15 * $length) $result['spacing_valid'] = false;
            }
        }
        $major = array_values(array_filter($points, static fn ($point) => $point['type'] === ($slope > 0 ? 'low' : 'high')));
        $result['swing_count'] = count($major);
        $result['structure_valid'] = count($major) >= 2;
        foreach ($major as $index => $point) {
            $price = (float) $line['price'] + ($point['time'] - $start) * $slope;
            if ($tolerance === null || abs($price - $point['price']) > $tolerance || ($index > 0 && ($slope > 0 ? $point['price'] <= $major[$index - 1]['price'] : $point['price'] >= $major[$index - 1]['price']))) {
                $result['structure_valid'] = false;
            }
        }
        $result['valid'] = $result['contacts'] >= 2 && $result['spacing_valid'];
        return $result;
    }
}
