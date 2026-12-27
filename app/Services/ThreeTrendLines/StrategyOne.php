<?php

namespace App\Services\ThreeTrendLines;

class StrategyOne implements Strategy
{
    public function chartOptions(): array
    {
        return ['show_result' => true, 'golden_zones' => true];
    }

    public function __construct(private ?iterable $rules = null)
    {
    }

    public function evaluate(array $context): array
    {
        $result = [];
        foreach ($this->rules ?? [new GoldenStrategy(), new ThreeTrendLineZone()] as $rule) {
            $result = $rule->apply($context, $result);
        }

        $result['order_trade_zones'] ??= (new OrderTradeZones())->evaluate($context);
        return $result;
    }
}
