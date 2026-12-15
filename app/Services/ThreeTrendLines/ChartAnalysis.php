<?php

namespace App\Services\ThreeTrendLines;

use InvalidArgumentException;

class ChartAnalysis
{
    public function __construct(private ?array $strategies = null)
    {
    }

    public function available(): array
    {
        return array_keys($this->strategies ?? [1 => StrategyOne::class]);
    }

    public function options(int $selected): array
    {
        $strategy = $this->strategy($selected);
        $options = method_exists($strategy, 'chartOptions') ? $strategy->chartOptions() : [];

        return array_replace(['show_result' => false, 'golden_zones' => false], $options);
    }

    private function strategy(int $selected): Strategy
    {
        $strategies = $this->strategies ?? [1 => StrategyOne::class];
        if (!array_key_exists($selected, $strategies)) {
            throw new InvalidArgumentException('Unknown chart strategy.');
        }
        $strategy = $strategies[$selected];

        return is_string($strategy) ? new $strategy() : $strategy;
    }

    public function analyze(array $context, int $selected = 1): array
    {
        $strategy = $this->strategy($selected);
        $result = $strategy->evaluate($context);
        $result['number'] = $selected;
        $scores = ['buy' => 0.0, 'sell' => 0.0];
        if (isset($result['scores'])) {
            foreach ($scores as $direction => $total) {
                $value = $result['scores'][$direction] ?? 0;
                if (is_numeric($value) && $value > 0) {
                    $scores[$direction] = (float) $value;
                }
            }
        } elseif (isset($scores[$result['signal'] ?? '']) && is_numeric($result['weight'] ?? null) && $result['weight'] > 0) {
            $scores[$result['signal']] = (float) $result['weight'];
        }
        $signal = $scores['buy'] === $scores['sell'] ? null : ($scores['buy'] > $scores['sell'] ? 'buy' : 'sell');

        return ['active_strategy' => $selected, 'strategies' => [$result], 'overall' => ['signal' => $signal, 'scores' => $scores]];
    }
}
