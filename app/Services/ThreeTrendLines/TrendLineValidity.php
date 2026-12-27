<?php

namespace App\Services\ThreeTrendLines;

class TrendLineValidity
{
    public function evaluate(array $line, array $candles, int $duration, int $until): array
    {
        $start = (int) $line['start'];
        $end = (int) $line['end'];
        $slope = (float) $line['slope'];
        $result = ['valid' => false, 'contacts' => 0, 'coverage' => 0.0, 'representatives' => [], 'contact_points' => [], 'first_contact' => null, 'stopped_at' => null];
        if ($duration <= 0 || $end <= $start || $slope == 0.0) return $result;

        $candles = array_values(array_filter($candles, static fn ($candle) => isset($candle['time'], $candle['high'], $candle['low']) && (int) $candle['time'] + $duration <= $until));
        usort($candles, static fn ($first, $second) => (int) $first['time'] <=> (int) $second['time']);
        $available = array_values(array_filter($candles, static fn ($candle) => (int) $candle['time'] >= $start));
        if (!$available) return $result;

        $descending = $slope < 0;
        $extremeKey = $descending ? 'high' : 'low';
        $oppositeKey = $descending ? 'low' : 'high';
        $orientation = $descending ? 1 : -1;
        $priceAt = static fn ($time) => (float) $line['price'] + ($time - $start) * $slope;
        $validPoint = static function (array $point, bool $first) use ($priceAt, $candles, $end, $orientation, $extremeKey): bool {
            if (abs($point['extreme'] - $priceAt($point['time'])) > $point['tolerance']) return false;
            if ($first) {
                foreach ($candles as $previous) {
                    $previousTime = (int) $previous['time'];
                    if ($previousTime >= $point['time'] || $previousTime < $point['time'] - 0.1 * ($end - $point['time'])) continue;
                    if ($orientation * ((float) $previous[$extremeKey] - $point['extreme']) >= $point['tolerance']) return false;
                }
            }
            return true;
        };
        $ignored = array_fill_keys(array_map('intval', $line['ignored_contacts'] ?? []), true);
        $candidates = [];
        $candidate = null;
        $opposite = null;
        $firstValidStart = null;

        foreach ($available as $candle) {
            $time = (int) $candle['time'];
            $price = $priceAt($time);
            $extreme = (float) $candle[$extremeKey];
            $other = (float) $candle[$oppositeKey];
            $currentOpposite = $candidate === null ? $other : ($descending ? min($opposite, $other) : max($opposite, $other));
            $tolerance = abs(($candidate['extreme'] ?? $extreme) - $currentOpposite) * 0.07;
            if (($descending && $other > $price + $tolerance) || (!$descending && $other < $price - $tolerance)) {
                $result['stopped_at'] = $time;
                break;
            }
            if (isset($ignored[$time]) && $price >= (float) $candle['low'] && $price <= (float) $candle['high']) {
                if ($candidate !== null) $opposite = $descending ? min($opposite, $other) : max($opposite, $other);
                continue;
            }
            if ($candidate === null) {
                $candidate = ['time' => $time, 'extreme' => $extreme, 'high' => (float) $candle['high'], 'low' => (float) $candle['low']];
                $opposite = $other;
                continue;
            }
            $opposite = $descending ? min($opposite, $other) : max($opposite, $other);
            $tolerance = abs($candidate['extreme'] - $opposite) * 0.07;
            $nearLine = abs($extreme - $price) <= $tolerance;
            $effectiveStart = $firstValidStart ?? $candidate['time'];
            $distance = ($time - $candidate['time']) * 100;
            $length = max(1, $end - $effectiveStart);
            $separated = $distance >= 10 * $length;
            if ($nearLine && $separated) {
                $candidate['tolerance'] = $tolerance;
                if ($firstValidStart === null && $validPoint($candidate, !$candidates)) $firstValidStart = $candidate['time'];
                $candidates[] = $candidate;
                $candidate = ['time' => $time, 'extreme' => $extreme, 'high' => (float) $candle['high'], 'low' => (float) $candle['low']];
                $opposite = $other;
            } elseif ($distance <= 5 * $length && abs($extreme - $price) <= abs($candidate['extreme'] - $priceAt($candidate['time']))) {
                $candidate = ['time' => $time, 'extreme' => $extreme, 'high' => (float) $candle['high'], 'low' => (float) $candle['low']];
                $opposite = $other;
            }
        }
        if ($candidate === null) return $result;
        $candidate['tolerance'] = abs($candidate['extreme'] - $opposite) * 0.07;
        $candidates[] = $candidate;

        foreach ($candidates as $index => $point) {
            $price = $priceAt($point['time']);
            $valid = $validPoint($point, $index === 0);
            $actualContact = $price >= $point['low'] && $price <= $point['high'];
            $isIgnored = isset($ignored[$point['time']]);
            $result['contact_points'][] = ['time' => $point['time'], 'price' => $price, 'valid' => $valid, 'ignored' => !$valid && $isIgnored, 'actual_contact' => $actualContact];
            if ($valid) {
                $result['representatives'][] = ['time' => $point['time'], 'index' => $index, 'distance' => abs($point['extreme'] - $price)];
                $result['first_contact'] ??= $point['time'];
            }
            if (!$valid && !$isIgnored && $actualContact) $result['has_invalid_contacts'] = true;
        }
        $result['contacts'] = count($result['representatives']);
        $result['valid'] = $result['stopped_at'] === null && $result['contacts'] >= 2 && empty($result['has_invalid_contacts']);
        if ($result['contacts'] >= 2) {
            $result['coverage'] = (end($result['representatives'])['time'] - $result['representatives'][0]['time']) / max(1, $end - $result['representatives'][0]['time']);
        }

        return $result;
    }
}
