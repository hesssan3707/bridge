<?php

namespace App\Services\ThreeTrendLines;

class TradeRisk
{
    public function evaluate(array $zones, array $news, array $stopRisks, ?float $latestPrice = null, ?int $latestTime = null, array $trendLineZones = [], array $fees = ['maker' => 0.002, 'taker' => 0.006]): array
    {
        $components = [];
        $newsByTime = [];
        foreach ($news as $event) {
            $impact = strtolower(trim((string) ($event['impact'] ?? '')));
            $score = match ($impact) { 'high' => -3, 'medium', 'moderate' => -1, default => 0 };
            if ($score && (!isset($newsByTime[$event['event_at']]) || $score < $newsByTime[$event['event_at']]['score'])) {
                $newsByTime[$event['event_at']] = ['type' => 'news', 'label' => $event['event'], 'score' => $score];
            }
        }
        $components = array_values($newsByTime);
        if ($stopRisks) {
            $components[] = ['type' => 'stop_loss', 'label' => 'برخورد حد ضرر محدوده', 'score' => -2];
        }
        if ($latestTime !== null) {
            foreach ($trendLineZones as $trendZone) {
                if ($trendZone['expired'] || $latestTime < $trendZone['start_time'] || $latestTime > $trendZone['end_time'] || $trendZone['end_time'] <= $trendZone['start_time']) {
                    continue;
                }
                $fraction = ($latestTime - $trendZone['start_time']) / ($trendZone['end_time'] - $trendZone['start_time']);
                $lower = $trendZone['lower_start'] + $fraction * ($trendZone['lower_end'] - $trendZone['lower_start']);
                $upper = $trendZone['upper_start'] + $fraction * ($trendZone['upper_end'] - $trendZone['upper_start']);
                foreach ($zones as $zone) {
                    if ($zone['expired'] || !empty($zone['touched']) || $latestTime < $zone['start_time'] || ($zone['end_time'] !== null && $latestTime > $zone['end_time'])) {
                        continue;
                    }
                    if (($trendZone['direction'] === 'buy' && $zone['upper'] < $lower) || ($trendZone['direction'] === 'sell' && $zone['lower'] > $upper)) {
                        $components[] = ['type' => 'three_trend_line_zone', 'label' => 'محدوده معامله در مسیر منطقه سه ترند لاین', 'score' => -3];
                        break 2;
                    }
                }
            }
        }
        if ($latestPrice !== null && $latestTime !== null) {
            $nearest = [];
            foreach ($zones as $zone) {
                $direction = $zone['direction'] ?? ($zone['preview_direction'] ?? null);
                if ($zone['expired'] || !$direction || !$zone['levels_ready'] || (isset($zone['in_analysis_range']) && !$zone['in_analysis_range']) || $latestTime < $zone['start_time'] || ($zone['end_time'] !== null && $latestTime > $zone['end_time'])) {
                    continue;
                }
                $distance = max($zone['lower'] - $latestPrice, 0, $latestPrice - $zone['upper']);
                $nearest[$direction] = isset($nearest[$direction]) ? min($nearest[$direction], $distance) : $distance;
            }
            foreach ($zones as $zone) {
                $direction = $zone['direction'] ?? ($zone['preview_direction'] ?? null);
                if ($zone['expired'] || !$direction || !$zone['levels_ready'] || (isset($zone['in_analysis_range']) && !$zone['in_analysis_range']) || $latestTime < $zone['start_time'] || ($zone['end_time'] !== null && $latestTime > $zone['end_time']) || max($zone['lower'] - $latestPrice, 0, $latestPrice - $zone['upper']) > ($nearest[$direction] ?? INF)) {
                    continue;
                }
                $adjustments = [];
                foreach ($zones as $other) {
                    if ($zone['id'] === $other['id'] || $other['expired'] || ($other['direction'] ?? $other['preview_direction']) !== $direction || $latestTime < $other['start_time'] || ($other['end_time'] !== null && $latestTime > $other['end_time'])) {
                        continue;
                    }
                    $height = $zone['upper'] - $zone['lower'];
                    $otherHeight = $other['upper'] - $other['lower'];
                    $otherBeyond = $direction === 'buy' ? $other['upper'] < $zone['lower'] : $other['lower'] > $zone['upper'];
                    $zoneBeyond = $direction === 'buy' ? $zone['upper'] < $other['lower'] : $zone['lower'] > $other['upper'];
                    if ($otherBeyond && $otherHeight > $height) {
                        $adjustments[-2] = true;
                    }
                    if ($zoneBeyond && $height > $otherHeight) {
                        $adjustments[2] = true;
                    }
                    if ($otherBeyond && $otherHeight < $height) {
                        $adjustments[-1] = true;
                    }
                    if ($zoneBeyond && $height < $otherHeight) {
                        $adjustments[1] = true;
                    }
                }
                foreach (array_keys($adjustments) as $score) {
                    $components[] = ['type' => 'zone_order', 'label' => $score < 0 ? 'وجود محدوده معامله مهمتر در مسیر کندل ها' : 'رسیدن به محدوده معامله بعدی', 'score' => $score];
                }
            }
        }
        foreach ($zones as $zone) {
            $direction = $zone['direction'] ?? ($zone['preview_direction'] ?? null);
            if ($zone['expired'] || !$direction || !$zone['levels_ready'] || !$zone['entries'] || (isset($zone['in_analysis_range']) && !$zone['in_analysis_range'])) {
                continue;
            }
            $entry = ($zone['lower'] + $zone['upper']) / 2;
            $profit = ($direction === 'buy' ? $zone['take_profit'] - $entry : $entry - $zone['take_profit']) - ($entry + $zone['take_profit']) * $fees['maker'];
            $loss = ($direction === 'buy' ? $entry - $zone['stop_loss'] : $zone['stop_loss'] - $entry) + $entry * $fees['maker'] + $zone['stop_loss'] * $fees['taker'];
            $ratio = $loss > 0 ? $profit / $loss : 0;
            $score = $ratio > 1 / 3 + 1e-12 ? 1 : 0;
            for ($denominator = 3; $denominator <= 50; $denominator++) {
                if ($ratio >= 1 / $denominator - 1e-12) {
                    break;
                }
                $score = -$denominator;
            }
            if ($score !== 0) {
                $components[] = ['type' => 'reward_risk', 'label' => 'نسبت سود به ضرر محدوده', 'score' => $score, 'ratio' => $ratio, 'entry' => $entry];
            }
        }

        return ['total' => array_sum(array_column($components, 'score')), 'components' => $components];
    }
}
