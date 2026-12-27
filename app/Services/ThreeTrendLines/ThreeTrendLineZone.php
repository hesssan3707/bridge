<?php

namespace App\Services\ThreeTrendLines;

class ThreeTrendLineZone implements StrategyRule
{
    public function __construct(private ?TrendLineValidity $validity = null)
    {
    }

    public function apply(array $context, array $result): array
    {
        $lines = [];
        foreach ($context['shapes'] as $shape) {
            if ($shape['shape_type'] !== 'trendline') {
                continue;
            }
            $start = (int) $shape['start_time'];
            $end = (int) $shape['end_time'];
            $startPrice = (float) $shape['start_price'];
            $endPrice = (float) $shape['end_price'];
            if ($start > $end) {
                [$start, $end] = [$end, $start];
                [$startPrice, $endPrice] = [$endPrice, $startPrice];
            }
            if ($end <= $start || $endPrice === $startPrice) {
                continue;
            }
            $lines[] = ['id' => $shape['id'], 'start' => $start, 'end' => $end, 'price' => $startPrice, 'slope' => ($endPrice - $startPrice) / ($end - $start)];
        }
        $candles = $context['candles'];
        $duration = $this->duration($context['timeframe'] ?? '');
        if (!$duration) {
            $result['trend_line_zones'] = [];
            return $result;
        }
        $candles = array_values(array_filter($candles, static fn ($candle) => (int) $candle['time'] + $duration <= ($context['now'] ?? time())));
        $latest = end($candles);
        $zones = [];
        $extensions = [];
        $deleted = [];
        $lineQuality = [];
        $processed = [];
        $validity = $this->validity ?? new TrendLineValidity();
        $contacts = [];
        foreach ($lines as $index => &$line) {
            $quality = $this->quality($line, $candles, $duration, (int) ($context['now'] ?? time()), $validity, $context['line_validations'] ?? null);
            $lineQuality[$line['id']] = ['id' => $line['id']] + $quality;
            if ($latest) $extensions[$line['id']] = max($line['end'], (int) ($quality['stopped_at'] ?? $latest['time']));
            foreach ($quality['contact_points'] ?? [] as $point) {
                $contacts[] = ['id' => $line['id']] + $point;
            }
            if (array_key_exists('first_contact', $quality)) {
                if ($quality['first_contact'] === null || $quality['first_contact'] >= $line['end']) {
                    unset($lines[$index]);
                    continue;
                }
                $line['contact_start'] = $quality['first_contact'];
            }
        }
        unset($line);
        $lines = array_values($lines);
        $result['trend_line_contacts'] = $contacts;
        for ($index = 1; $index < count($candles); $index++) {
            $previous = $candles[$index - 1];
            $candle = $candles[$index];
            foreach (['sell' => 1, 'buy' => -1] as $direction => $orientation) {
                $available = array_values(array_filter($lines, static fn ($line) => ($line['contact_start'] ?? $line['start']) <= $previous['time'] && !isset($deleted[$line['id']]) && $line['slope'] * $orientation > 0));
                usort($available, fn ($first, $second) => $orientation * ($this->price($first, $candle['time']) <=> $this->price($second, $candle['time'])));
                for ($bottomIndex = 0; $bottomIndex < count($available) - 2; $bottomIndex++) {
                for ($middleIndex = $bottomIndex + 1; $middleIndex < count($available) - 1; $middleIndex++) {
                for ($topIndex = $middleIndex + 1; $topIndex < count($available); $topIndex++) {
                [$bottom, $middle, $top] = [$available[$bottomIndex], $available[$middleIndex], $available[$topIndex]];
                $combinationKey = $direction . ':' . $bottom['id'] . ':' . $middle['id'] . ':' . $top['id'];
                if (isset($processed[$combinationKey])) {
                    continue;
                }
                $previousTime = (int) $previous['time'];
                $time = (int) $candle['time'];
                if (!(($bottom['contact_start'] ?? $bottom['start']) < ($middle['contact_start'] ?? $middle['start']) && ($middle['contact_start'] ?? $middle['start']) < ($top['contact_start'] ?? $top['start'])) ||
                    !($orientation * $bottom['slope'] < $orientation * $middle['slope'] && $orientation * $middle['slope'] < $orientation * $top['slope']) ||
                    !($orientation * $this->price($bottom, $previousTime) < $orientation * $this->price($middle, $previousTime) && $orientation * $this->price($middle, $previousTime) < $orientation * $this->price($top, $previousTime))) {
                    continue;
                }
                if (!$this->intersectsMiddle($middle, $bottom) || !$this->intersectsMiddle($top, $middle)) {
                    continue;
                }
                $qualities = [];
                foreach ([$bottom, $middle, $top] as $line) {
                    $qualities[] = $this->quality($line, $candles, $duration, $time, $validity, $context['line_validations'] ?? null);
                }
                $formation = $context['trend_zone_formations'][$combinationKey] ?? null;
                if ($formation !== null) {
                    $qualities[2] = $this->protectedQuality($top, $qualities[2], $candles, $duration, $time, (int) $formation, $validity);
                }
                $validBeforeCandle = count(array_filter($qualities, static fn ($quality) => $quality['valid'])) === 3;
                if (!$validBeforeCandle) {
                    if ($index !== count($candles) - 1) {
                        continue;
                    }
                    $qualities = [];
                    foreach ([$bottom, $middle, $top] as $line) {
                        $qualities[] = $this->quality($line, $candles, $duration, $time + $duration, $validity, $context['line_validations'] ?? null);
                    }
                    if ($formation !== null) {
                        $qualities[2] = $this->protectedQuality($top, $qualities[2], $candles, $duration, $time + $duration, (int) $formation, $validity);
                    }
                    if (count(array_filter($qualities, static fn ($quality) => $quality['valid'])) !== 3) {
                        continue;
                    }
                }
                $processed[$combinationKey] = true;
                $ahead = $duration <= 900 ? 20 : 10;
                foreach ([$bottom, $middle, $top] as $position => $line) {
                    $extension = max($line['end'], (int) $latest['time'] + ($ahead + (2 - $position) * 5) * $duration);
                    $extensions[$line['id']] = max($extensions[$line['id']] ?? 0, $extension);
                }
                $latestTime = (int) $latest['time'];
                $middleEnd = $extensions[$middle['id']];
                $expired = false;
                foreach ($candles as $later) {
                    $laterTime = (int) $later['time'];
                    if ($laterTime < $time || $laterTime > $middleEnd) {
                        continue;
                    }
                    $middlePrice = $this->price($middle, $laterTime);
                    $topPrice = $this->price($top, $laterTime);
                    $threshold = $middlePrice + 0.2 * ($topPrice - $middlePrice);
                    $extreme = $direction === 'sell' ? ($later['low'] ?? $later['close']) : ($later['high'] ?? $later['close']);
                    if ($orientation * $extreme <= $orientation * $threshold) {
                        $expired = true;
                        break;
                    }
                }
                $start = max($middle['start'], $top['start']);
                $end = $middleEnd;
                $upper = $direction === 'sell' ? $top : $middle;
                $lower = $direction === 'sell' ? $middle : $top;
                $middleAtLatest = $this->price($middle, $latestTime);
                $topAtLatest = $this->price($top, $latestTime);
                $inRange = !$expired && $orientation * $latest['close'] > $orientation * $middleAtLatest && $orientation * $latest['close'] < $orientation * $topAtLatest;
                if (!$expired && $formation !== null && empty($lineQuality[$top['id']]['valid']) && !empty($qualities[2]['valid'])) {
                    $lineQuality[$top['id']]['valid'] = true;
                    $lineQuality[$top['id']]['broken'] = false;
                    $lineQuality[$top['id']]['protected'] = true;
                }
                $zones[$direction] = ['direction' => $direction, 'start_time' => $start, 'end_time' => $end, 'upper_start' => $this->price($upper, $start), 'lower_start' => $this->price($lower, $start), 'upper_end' => $this->price($upper, $end), 'lower_end' => $this->price($lower, $end), 'expired' => $expired, 'in_analysis_range' => $inRange, 'score' => $inRange ? 3 : 0, 'overlap_bonus' => 0, 'first_line_id' => $bottom['id'], 'second_line_id' => $middle['id'], 'third_line_id' => $top['id']];
                }
                }
                }
            }
        }
        $result['trend_line_extensions'] = $extensions;
        $result['trend_line_quality'] = array_values(array_filter($lineQuality, static fn ($quality) => !isset($deleted[$quality['id']])));
        $result['deleted_trend_line_ids'] = array_keys($deleted);
        if (isset($zones['buy'], $zones['sell']) && !$zones['buy']['expired'] && !$zones['sell']['expired'] && empty($zones['buy']['pending']) && empty($zones['sell']['pending'])) {
            foreach (['buy' => 'sell', 'sell' => 'buy'] as $smaller => $larger) {
                if ($this->contains($zones[$larger], $zones[$smaller])) {
                    $zones[$smaller]['score'] += 2;
                    $zones[$smaller]['overlap_bonus'] = 2;
                    break;
                }
            }
        }
        $result['trend_line_zones'] = array_values($zones);
        $diagnosticSnapshots = $context['line_validations'] ?? null;
        if ($diagnosticSnapshots !== null) {
            foreach ($lineQuality as $id => $quality) {
                if (!empty($quality['protected'])) $diagnosticSnapshots[$id] = $quality;
            }
        }
        $result['trend_line_diagnostics'] = $this->diagnostics($lines, $candles, $duration, $validity, $deleted, $zones, $diagnosticSnapshots);
        if ($zones) {
            foreach ($zones as $zone) {
                if ($zone['in_analysis_range']) {
                    $result['scores'][$zone['direction']] = ($result['scores'][$zone['direction']] ?? 0) + $zone['score'];
                }
            }
            $buy = $result['scores']['buy'] ?? 0;
            $sell = $result['scores']['sell'] ?? 0;
            $result['signal'] = $buy === $sell ? null : ($buy > $sell ? 'buy' : 'sell');
            $result['weight'] = abs($buy - $sell);
        }
        return $result;
    }

    private function protectedQuality(array $line, array $quality, array $candles, int $duration, int $until, int $formedAt, TrendLineValidity $validity): array
    {
        $stoppedAt = $quality['stopped_at'] ?? null;
        if (!empty($quality['valid']) || $stoppedAt === null || (int) $stoppedAt + $duration <= $formedAt) return $quality;
        $line['ignored_contacts'] = array_column(array_filter($quality['contact_points'] ?? [], static fn ($point) => !empty($point['ignored'])), 'time');
        $beforeBreak = $validity->evaluate($line, $candles, $duration, (int) $stoppedAt);
        $times = array_column($beforeBreak['representatives'] ?? [], 'time');
        return !empty($beforeBreak['valid']) && $times && max($times) + $duration <= $until ? $beforeBreak : $quality;
    }

    private function quality(array $line, array $candles, int $duration, int $until, TrendLineValidity $validity, ?array $snapshots): array
    {
        if ($snapshots === null) return $validity->evaluate($line, $candles, $duration, $until);
        $quality = $snapshots[$line['id']] ?? ['valid' => false];
        if (!empty($quality['valid'])) {
            $times = array_column($quality['representatives'] ?? [], 'time');
            if (!$times || max($times) + $duration > $until) $quality['valid'] = false;
        }
        return $quality;
    }

    private function diagnostics(array $lines, array $candles, int $duration, TrendLineValidity $validity, array $deleted, array $zones, ?array $snapshots): array
    {
        $count = count($candles);
        $diagnostics = ['closed_candles' => $count, 'directions' => []];
        foreach (['sell' => 1, 'buy' => -1] as $direction => $orientation) {
            $sameDirection = array_values(array_filter($lines, static fn ($line) => $line['slope'] * $orientation > 0));
            $entry = ['line_count' => count($sameDirection), 'zone' => isset($zones[$direction]) ? (!empty($zones[$direction]['pending']) ? 'pending' : ($zones[$direction]['expired'] ? 'expired' : 'active')) : 'none', 'combinations' => [], 'truncated' => false];
            if ($count >= 2) {
                $previousTime = (int) $candles[$count - 2]['time'];
                $latest = $candles[$count - 1];
                $time = (int) $latest['time'];
                usort($sameDirection, fn ($first, $second) => $orientation * ($this->price($first, $time) <=> $this->price($second, $time)));
                $qualities = [];
                foreach ($sameDirection as $line) {
                    $qualities[$line['id']] = $this->quality($line, $candles, $duration, $time + $duration, $validity, $snapshots);
                }
                $number = count($sameDirection);
                for ($first = 0; $first < $number - 2; $first++) {
                    for ($second = $first + 1; $second < $number - 1; $second++) {
                        for ($third = $second + 1; $third < $number; $third++) {
                            if (count($entry['combinations']) >= 40) {
                                $entry['truncated'] = true;
                                break 3;
                            }
                            [$bottom, $middle, $top] = [$sameDirection[$first], $sameDirection[$second], $sameDirection[$third]];
                            $entry['combinations'][] = [
                                'lines' => array_map(static fn ($line) => ['id' => $line['id'], 'started' => ($line['contact_start'] ?? $line['start']) <= $previousTime, 'available' => !isset($deleted[$line['id']])] + $qualities[$line['id']], [$bottom, $middle, $top]),
                                'slope_order' => $orientation * $bottom['slope'] < $orientation * $middle['slope'] && $orientation * $middle['slope'] < $orientation * $top['slope'],
                                'start_order' => ($bottom['contact_start'] ?? $bottom['start']) < ($middle['contact_start'] ?? $middle['start']) && ($middle['contact_start'] ?? $middle['start']) < ($top['contact_start'] ?? $top['start']),
                                'price_order' => $orientation * $this->price($bottom, $previousTime) < $orientation * $this->price($middle, $previousTime) && $orientation * $this->price($middle, $previousTime) < $orientation * $this->price($top, $previousTime),
                                'second_intersection' => $this->intersectsMiddle($middle, $bottom),
                                'third_intersection' => $this->intersectsMiddle($top, $middle),
                            ];
                        }
                    }
                }
            }
            $diagnostics['directions'][$direction] = $entry;
        }
        return $diagnostics;
    }

    private function intersectsMiddle(array $line, array $larger): bool
    {
        $difference = $line['slope'] - $larger['slope'];
        if ($difference == 0.0) {
            return false;
        }
        $intersection = $larger['start'] + ($this->price($larger, $larger['start']) - $this->price($line, $larger['start'])) / $difference;
        $start = $larger['contact_start'] ?? $larger['start'];
        $length = $larger['end'] - $start;
        return $intersection >= $start + 0.1 * $length && $intersection <= $start + 0.9 * $length;
    }

    private function contains(array $outer, array $inner): bool
    {
        if ($inner['start_time'] < $outer['start_time'] || $inner['end_time'] > $outer['end_time']) {
            return false;
        }
        $strictlySmaller = false;
        foreach ([$inner['start_time'], $inner['end_time']] as $time) {
            $outerLower = $this->zonePrice($outer, 'lower', $time);
            $outerUpper = $this->zonePrice($outer, 'upper', $time);
            $innerLower = $this->zonePrice($inner, 'lower', $time);
            $innerUpper = $this->zonePrice($inner, 'upper', $time);
            if ($innerLower > $innerUpper || $innerLower < $outerLower || $innerUpper > $outerUpper) {
                return false;
            }
            $strictlySmaller = $strictlySmaller || $innerLower > $outerLower || $innerUpper < $outerUpper;
        }
        return $strictlySmaller;
    }

    private function zonePrice(array $zone, string $edge, int $time): float
    {
        $fraction = ($time - $zone['start_time']) / ($zone['end_time'] - $zone['start_time']);
        return $zone[$edge.'_start'] + $fraction * ($zone[$edge.'_end'] - $zone[$edge.'_start']);
    }

    private function price(array $line, int $time): float
    {
        return $line['price'] + ($time - $line['start']) * $line['slope'];
    }

    private function duration(string $timeframe): int
    {
        if (!preg_match('/^(\d+)([mhdw])$/i', $timeframe, $matches)) {
            return 0;
        }
        return (int) $matches[1] * ['m' => 60, 'h' => 3600, 'd' => 86400, 'w' => 604800][strtolower($matches[2])];
    }
}
