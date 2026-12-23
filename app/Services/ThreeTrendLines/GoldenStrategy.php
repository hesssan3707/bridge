<?php

namespace App\Services\ThreeTrendLines;

class GoldenStrategy implements Strategy, StrategyRule
{
    public function apply(array $context, array $result): array
    {
        return array_replace($result, $this->evaluate($context));
    }

    public function evaluate(array $context): array
    {
        $zones = [];
        $latest = end($context['candles']);
        $analysisPrice = isset($context['simulation_price']) ? (float) $context['simulation_price'] : ($latest['close'] ?? null);
        foreach ($context['shapes'] as $shape) {
            if ($shape['shape_type'] !== 'trade_zone') {
                continue;
            }
            $upper = max((float) $shape['start_price'], (float) $shape['end_price']);
            $lower = min((float) $shape['start_price'], (float) $shape['end_price']);
            $direction = null;
            $previousClose = null;
            $stop = null;
            $target = null;
            $ready = false;
            $stopped = false;
            $score = 5;
            $expired = false;
            $expiredAt = null;
            $touched = false;
            $entryTouches = [false, false, false];
            $height = $upper - $lower;
            $prior = [];
            $sample = [];
            $entryTime = null;
            foreach ($context['candles'] as $candle) {
                if ($candle['time'] < $shape['start_time']) {
                    $prior[] = $candle;
                    $previousClose = $candle['close'];
                    continue;
                }
                if (empty($shape['auto_extend']) && $candle['time'] > $shape['end_time']) {
                    break;
                }
                if ($entryTime === null) {
                    $sample[] = $candle;
                    if ($candle['low'] <= $upper && $candle['high'] >= $lower) $entryTime = (int) $candle['time'];
                }
                $touched = $touched || ($candle['low'] <= $upper && $candle['high'] >= $lower);
                $alreadyEntered = $direction !== null;
                if ($direction === null) {
                    $origin = $candle['open'] > $upper || $candle['open'] < $lower ? $candle['open'] : $previousClose;
                    if ($origin !== null && $origin > $upper && $candle['low'] <= $upper) {
                        $direction = 'buy';
                    } elseif ($origin !== null && $origin < $lower && $candle['high'] >= $lower) {
                        $direction = 'sell';
                    }
                }
                if ($direction) {
                    $stop = isset($shape['stop_loss_price']) ? (float) $shape['stop_loss_price'] : ($direction === 'buy' ? max(0.00000001, $lower - $height) : $upper + $height);
                    $target = isset($shape['take_profit_price']) ? (float) $shape['take_profit_price'] : ($direction === 'buy' ? $upper + $height : max(0.00000001, $lower - $height));
                    $ready = $stop !== null && $target !== null && ($direction === 'buy'
                        ? $stop < $lower && $target > $upper
                        : $stop > $upper && $target < $lower);
                    $levels = $direction === 'buy'
                        ? [$upper, ($upper + $lower) / 2, $lower]
                        : [$lower, ($upper + $lower) / 2, $upper];
                    foreach ($levels as $index => $level) {
                        $entryTouches[$index] = $entryTouches[$index] || ($candle['low'] <= $level && $candle['high'] >= $level);
                    }
                }
                if ($ready && (($direction === 'buy' && $candle['low'] <= $stop) || ($direction === 'sell' && $candle['high'] >= $stop))) {
                    $stopped = true;
                    $score = 0;
                    $expiredAt = (int) $candle['time'];
                    break;
                }
                if ($alreadyEntered && $ready) {
                    $distance = $direction === 'buy' ? max(0, $candle['high'] - $upper) : max(0, $lower - $candle['low']);
                    $targetDistance = $direction === 'buy' ? $target - $upper : $lower - $target;
                    $score = min($score, max(0, 5 - (int) floor(($distance / $targetDistance) * 5 + 1e-9)));
                    if ($score === 0) {
                        $expired = true;
                        $expiredAt = (int) $candle['time'];
                        break;
                    }
                }
                $previousClose = $candle['close'];
            }
            if (isset($context['simulation_price']) && $latest && ($analysisPrice >= $lower && $analysisPrice <= $upper || in_array($shape['id'], $context['simulation_touched_zone_ids'] ?? []))) {
                $touched = true;
            }
            if (isset($context['simulation_price']) && $latest && !$direction && $analysisPrice >= $lower && $analysisPrice <= $upper) {
                $direction = $latest['close'] > $upper ? 'buy' : ($latest['close'] < $lower ? 'sell' : null);
            }
            $previewDirection = !$direction && $latest ? ($latest['close'] > $upper ? 'buy' : ($latest['close'] < $lower ? 'sell' : null)) : null;
            $levelDirection = $direction ?? $previewDirection ?? ($context['expirations'][$shape['id']]->direction ?? null);
            if ($levelDirection) {
                $stop ??= isset($shape['stop_loss_price']) ? (float) $shape['stop_loss_price'] : ($levelDirection === 'buy' ? max(0.00000001, $lower - $height) : $upper + $height);
                $target ??= isset($shape['take_profit_price']) ? (float) $shape['take_profit_price'] : ($levelDirection === 'buy' ? $upper + $height : max(0.00000001, $lower - $height));
                $ready = $levelDirection === 'buy' ? $stop < $lower && $target > $upper : $stop > $upper && $target < $lower;
            }
            $reference = array_merge(array_slice($prior, -10), $sample);
            $average = $reference ? array_sum(array_map(static fn ($candle) => max(0, (float) $candle['high'] - (float) $candle['low']), $reference)) / count($reference) : null;
            $limits = new ZoneEntryLimits();
            $mode = $limits->mode($lower, $upper, $average);
            $maxEntries = $limits->maximum($mode);
            $entries = [];
            if ($levelDirection && in_array($mode, ['single', 'waiting'], true)) {
                $entries[] = ['price' => ($upper + $lower) / 2, 'volume' => 4, 'reached' => $entryTouches[1]];
            } elseif ($levelDirection && $mode === 'three') {
                $entries = [
                    ['price' => $levelDirection === 'buy' ? $upper : $lower, 'volume' => 1, 'reached' => $entryTouches[0]],
                    ['price' => ($upper + $lower) / 2, 'volume' => 2, 'reached' => $entryTouches[1]],
                    ['price' => $levelDirection === 'buy' ? $lower : $upper, 'volume' => 1, 'reached' => $entryTouches[2]],
                ];
            } elseif ($mode === 'manual') {
                if ($levelDirection) {
                    $entries = [
                        ['price' => $levelDirection === 'buy' ? $lower + $height * 2 / 3 : $lower + $height / 3, 'volume' => 2, 'reached' => false],
                        ['price' => $levelDirection === 'buy' ? $lower + $height / 3 : $lower + $height * 2 / 3, 'volume' => 2, 'reached' => false],
                    ];
                    foreach ($entries as &$entry) {
                        foreach ($context['candles'] as $candle) {
                            if ($candle['time'] < $shape['start_time'] || (empty($shape['auto_extend']) && $candle['time'] > $shape['end_time']) || ($expiredAt !== null && $candle['time'] > $expiredAt)) continue;
                            if ($candle['low'] <= $entry['price'] && $candle['high'] >= $entry['price']) { $entry['reached'] = true; break; }
                        }
                    }
                    unset($entry);
                }
            }
            if (!empty($shape['configured_entries'])) {
                $entries = [];
                foreach ($shape['configured_entries'] as $configuredEntry) {
                    $price = (float) $configuredEntry['price'];
                    $reached = false;
                    foreach ($context['candles'] as $candle) {
                        if ($candle['time'] < $shape['start_time'] || (empty($shape['auto_extend']) && $candle['time'] > $shape['end_time']) || ($expiredAt !== null && $candle['time'] > $expiredAt)) continue;
                        if ($candle['low'] <= $price && $candle['high'] >= $price) { $reached = true; break; }
                    }
                    $entries[] = ['price' => $price, 'volume' => (float) $configuredEntry['volume'] / 25, 'reached' => $reached];
                }
                $mode = 'configured';
            }
            if (!($context['orders_enabled'] ?? true)) {
                $entries = [];
            }
            $inAnalysisRange = $latest && $ready && $latest['time'] >= $shape['start_time'] && (!empty($shape['auto_extend']) || $latest['time'] <= $shape['end_time']);
            $expiryWidth = $expiredAt === null ? null : max((int) $shape['end_time'], !empty($shape['auto_extend']) ? $expiredAt : 0) - (int) $shape['start_time'];
            $zone = ['id' => $shape['id'], 'direction' => $direction, 'preview_direction' => $previewDirection, 'touched' => $touched, 'stop_loss' => $stop ?? (isset($shape['stop_loss_price']) ? (float) $shape['stop_loss_price'] : null), 'take_profit' => $target ?? (isset($shape['take_profit_price']) ? (float) $shape['take_profit_price'] : null), 'levels_ready' => $ready, 'in_analysis_range' => (bool) $inAnalysisRange, 'stopped' => $stopped, 'expired' => $expired || $stopped, 'expired_at' => $expiredAt, 'deletable_at' => $expiredAt === null ? null : $expiredAt + $expiryWidth, 'score' => $inAnalysisRange && $direction ? $score : 0, 'entries' => $entries, 'lower' => $lower, 'upper' => $upper, 'start_time' => (int) $shape['start_time'], 'end_time' => empty($shape['auto_extend']) ? (int) $shape['end_time'] : null];
            $zone['order_preview_score'] = !$direction && $previewDirection && $inAnalysisRange && !$expired && !$stopped ? 5 : null;
            $zone['entry_mode'] = $mode;
            $zone['max_entries'] = $maxEntries;
            $zone['risk_percent'] = $shape['risk_percent'] ?? null;
            $zone['average_candle_height'] = $average;
            $saved = $context['expirations'][$shape['id']] ?? null;
            if ($saved) {
                $zone['direction'] = $saved->direction;
                $zone['stop_loss'] ??= $saved->direction === 'buy' ? max(0.00000001, $lower - $height) : $upper + $height;
                $zone['take_profit'] ??= $saved->direction === 'buy' ? $upper + $height : $lower - $height;
                $zone['expired'] = true;
                $zone['stopped'] = (bool) $saved->stopped;
                $zone['expired_at'] = (int) $saved->expired_at;
                $zone['deletable_at'] = (int) $saved->deletable_at;
                $zone['score'] = 0;
            }
            $zones[] = $zone;
        }

        if ($latest) {
            foreach ($zones as $index => $zone) {
                if (!$zone['direction'] || $zone['expired'] || !$zone['levels_ready'] || !$zone['in_analysis_range']) {
                    continue;
                }
                $zoneEnd = $zone['end_time'] ?? max($latest['time'], $zone['start_time'] + 1);
                $zoneHeight = $zone['upper'] - $zone['lower'];
                $bonus = 0;
                foreach ($zones as $otherIndex => $other) {
                    if ($index === $otherIndex || !$other['direction'] || $other['expired'] || !$other['levels_ready'] || !$other['in_analysis_range']) {
                        continue;
                    }
                    $otherEnd = $other['end_time'] ?? max($latest['time'], $other['start_time'] + 1);
                    $otherHeight = $other['upper'] - $other['lower'];
                    if ($zoneHeight <= 0 || $zoneHeight >= $otherHeight || $latest['time'] < max($zone['start_time'], $other['start_time']) || $latest['time'] > min($zoneEnd, $otherEnd)) {
                        continue;
                    }
                    $overlapLow = max($zone['lower'], $other['lower']);
                    $overlapHigh = min($zone['upper'], $other['upper']);
                    if ($overlapHigh > $overlapLow) {
                        $bonus = 0.5;
                    }
                }
                $zones[$index]['base_score'] = $zone['score'];
                $zones[$index]['overlap_bonus'] = $bonus;
                $zones[$index]['score'] = $zone['score'] * (1 + $bonus);
            }

            $candidates = [];
            foreach ($zones as $index => $zone) {
                $direction = $zone['direction'];
                if ($zone['expired'] || !$zone['in_analysis_range'] || !$direction || ($direction === 'buy' && $analysisPrice < $zone['lower']) || ($direction === 'sell' && $analysisPrice > $zone['upper'])) {
                    continue;
                }
                $candidates[] = ['index' => $index, 'direction' => $direction,
                    'distance' => max($zone['lower'] - $analysisPrice, 0, $analysisPrice - $zone['upper']),
                    'height' => $zone['upper'] - $zone['lower']];
            }
            usort($candidates, static fn ($first, $second) => ($first['distance'] <=> $second['distance']) ?: ($first['height'] <=> $second['height']) ?: ($first['index'] <=> $second['index']));
            $selected = $candidates[0]['index'] ?? null;
            if (isset($candidates[1]) && $candidates[0]['distance'] === $candidates[1]['distance'] && $candidates[0]['distance'] > 0 && $candidates[0]['direction'] !== $candidates[1]['direction']) {
                $selected = null;
            }
            if ($selected !== null) {
                foreach ($candidates as $candidate) {
                    $zone = $zones[$selected];
                    $other = $zones[$candidate['index']];
                    if ($candidate['height'] < $zone['upper'] - $zone['lower'] && max($zone['lower'], $other['lower']) < min($zone['upper'], $other['upper'])) {
                        $selected = $candidate['index'];
                    }
                }
            }
            $included = $selected === null ? [] : [$selected => true];
            if ($selected !== null) {
                $selectedZone = $zones[$selected];
                foreach ($candidates as $candidate) {
                    $other = $zones[$candidate['index']];
                    if (max($selectedZone['lower'], $other['lower']) < min($selectedZone['upper'], $other['upper'])) {
                        $included[$candidate['index']] = true;
                    }
                }
            }
            foreach ($zones as $index => &$zone) {
                if (!isset($included[$index])) {
                    $zone['in_analysis_range'] = false;
                    $zone['score'] = 0;
                }
            }
            unset($zone);
        }

        $scores = ['buy' => 0, 'sell' => 0];
        foreach ($zones as $zone) {
            $effectiveDirection = $zone['direction'] ?? $zone['preview_direction'];
            if ($effectiveDirection && !$zone['expired']) {
                $scores[$effectiveDirection] += $zone['score'];
            }
        }
        $signal = $scores['buy'] === $scores['sell'] ? null : ($scores['buy'] > $scores['sell'] ? 'buy' : 'sell');
        return [
            'signal' => $signal,
            'weight' => $signal ? abs($scores['buy'] - $scores['sell']) : 0,
            'scores' => $scores,
            'zones' => $zones,
            'latest_candle_time' => $latest['time'] ?? null,
        ];
    }
}
