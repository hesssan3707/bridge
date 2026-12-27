<?php

namespace App\Services\ThreeTrendLines;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;

class OrderScore
{
    public function evaluate(array $order, array $zones, array $trendZones, array $news, int $time, array $fees): array
    {
        $side = $order['side'] ?? null;
        $entry = (float) ($order['entry'] ?? 0);
        $stop = (float) ($order['stop_loss'] ?? 0);
        $target = (float) ($order['take_profit'] ?? 0);
        $maker = (float) ($fees['maker'] ?? 0);
        $taker = (float) ($fees['taker'] ?? 0);
        if (!in_array($side, ['buy', 'sell'], true) || !is_finite($entry) || !is_finite($stop) || !is_finite($target)
            || $entry <= 0 || $stop <= 0 || $target <= 0 || !is_finite($maker) || !is_finite($taker) || $maker < 0 || $taker < 0
            || ($side === 'buy' ? !($stop < $entry && $entry < $target) : !($target < $entry && $entry < $stop))) {
            throw new InvalidArgumentException('Invalid order geometry or fees.');
        }

        $components = [];
        $entryTime = (int) ($order['start_time'] ?? $time);
        $scores = ['buy' => 0.0, 'sell' => 0.0];
        foreach ($zones as $zone) {
            $direction = $zone['direction'] ?? $zone['preview_direction'] ?? null;
            if (!isset($scores[$direction ?? '']) || !empty($zone['expired']) || !empty($zone['exited']) || !empty($zone['history_incomplete'])
                || $entryTime < (int) $zone['start_time'] || (isset($zone['end_time']) && $entryTime > (int) $zone['end_time'])
                || $entry < (float) $zone['lower'] || $entry > (float) $zone['upper']) continue;
            if (!empty($zone['touched']) && (($direction === 'buy' && $entry >= (float) ($zone['remaining_upper'] ?? $zone['upper']))
                || ($direction === 'sell' && $entry <= (float) ($zone['remaining_lower'] ?? $zone['lower'])))) continue;
            $value = isset($zone['base_score'])
                ? (float) $zone['base_score'] * (1 + max(0, (float) ($zone['overlap_bonus'] ?? 0)))
                : (float) ($zone['score'] ?? 0);
            $value = max(0, $value);
            if ($value <= 0) continue;
            $scores[$direction] += $value;
            $components[] = ['type' => 'trade_zone', 'id' => $zone['id'], 'direction' => $direction, 'score' => $direction === $side ? $value : -$value];
        }
        foreach ($trendZones as $zone) {
            $direction = $zone['direction'] ?? null;
            $start = (int) $zone['start_time']; $end = (int) $zone['end_time'];
            if (!isset($scores[$direction ?? '']) || !empty($zone['expired']) || $end <= $start || $entryTime < $start || $entryTime > $end) continue;
            $fraction = ($entryTime - $start) / ($end - $start);
            $lower = (float) $zone['lower_start'] + $fraction * ((float) $zone['lower_end'] - (float) $zone['lower_start']);
            $upper = (float) $zone['upper_start'] + $fraction * ((float) $zone['upper_end'] - (float) $zone['upper_start']);
            if ($entry < $lower || $entry > $upper || $lower >= $upper) continue;
            $value = 3 + max(0, (float) ($zone['overlap_bonus'] ?? 0));
            $scores[$direction] += $value;
            $components[] = ['type' => 'trend_zone', 'id' => $zone['third_line_id'] ?? null, 'direction' => $direction, 'score' => $direction === $side ? $value : -$value];
        }

        $rawProfit = abs($target - $entry);
        $rawLoss = abs($entry - $stop);
        $profit = $rawProfit - ($entry + $target) * $maker;
        $loss = $rawLoss + $entry * $maker + $stop * $taker;
        $ratio = $profit / $loss;
        $ratioScore = $ratio > 1 / 3 + 1e-12 ? 1 : 0;
        for ($denominator = 3; $denominator <= 50; $denominator++) {
            if ($ratio >= 1 / $denominator - 1e-12) break;
            $ratioScore = -$denominator;
        }
        $components[] = ['type' => 'reward_risk', 'score' => $ratioScore, 'ratio' => $ratio];
        $newsByTime = [];
        foreach ($news as $event) {
            $impact = strtolower(trim((string) ($event['impact'] ?? '')));
            $value = match ($impact) { 'high' => -3, 'medium', 'moderate' => -1, default => 0 };
            $eventTime = $event['event_at'] ?? null;
            if (!$value || $eventTime === null) continue;
            try {
                $eventTimestamp = is_numeric($eventTime) ? (int) $eventTime : CarbonImmutable::parse($eventTime, 'UTC')->timestamp;
            } catch (Throwable) {
                continue;
            }
            if (abs($eventTimestamp - $time) <= 1800 && (!isset($newsByTime[$eventTimestamp]) || $value < $newsByTime[$eventTimestamp]['score'])) {
                $newsByTime[$eventTimestamp] = ['type' => 'news', 'event' => $event['event'] ?? '', 'score' => $value];
            }
        }
        foreach ($newsByTime as $component) $components[] = $component;
        $opposite = $side === 'buy' ? 'sell' : 'buy';
        $adjustments = $ratioScore + array_sum(array_column($newsByTime, 'score'));
        return ['score' => max(0, $scores[$side] - $scores[$opposite] + $adjustments), 'directional_scores' => $scores,
            'raw_ratio' => $rawProfit / $rawLoss, 'fee_adjusted_ratio' => $ratio, 'components' => $components];
    }
}
