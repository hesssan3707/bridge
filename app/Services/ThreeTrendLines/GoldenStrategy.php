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
        $zones = (new OrderTradeZones())->evaluate($context);
        $candles = $context['candles'] ?? [];
        $latest = $candles ? end($candles) : null;
        $latestTime = $latest['time'] ?? null;
        $displayZones = array_map(static function (array $zone) use ($latestTime): array {
            $zone['expired'] = false;
            $zone['levels_ready'] = true;
            $zone['in_analysis_range'] = $latestTime !== null
                && $latestTime >= $zone['start_time']
                && ($zone['end_time'] === null || $latestTime <= $zone['end_time']);
            return $zone;
        }, $zones);

        return [
            'signal' => null,
            'weight' => 0,
            'scores' => ['buy' => 0, 'sell' => 0],
            'zones' => $displayZones,
            'order_trade_zones' => $zones,
            'latest_candle_time' => $latestTime,
        ];
    }
}
