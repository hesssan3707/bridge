<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\ChartAnalysis;
use App\Services\ThreeTrendLines\Strategy;
use App\Services\ThreeTrendLines\StrategyOne;
use App\Services\ThreeTrendLines\StrategyRule;
use PHPUnit\Framework\TestCase;

class ThreeTrendLinesChartAnalysisTest extends TestCase
{
    public function test_only_selected_strategy_is_evaluated(): void
    {
        $first = new class implements Strategy {
            public function evaluate(array $context): array { return ['signal' => 'buy', 'weight' => 3]; }
        };
        $second = new class implements Strategy {
            public function evaluate(array $context): array { return ['signal' => 'sell', 'weight' => 2]; }
        };
        $analysis = new ChartAnalysis([1 => $first, 2 => $second]);
        $result = $analysis->analyze([], 2);
        $this->assertSame([1, 2], $analysis->available());
        $this->assertCount(1, $result['strategies']);
        $this->assertSame(2, $result['active_strategy']);
        $this->assertSame('sell', $result['overall']['signal']);
        $this->assertEquals(['buy' => 0, 'sell' => 2], $result['overall']['scores']);
        $this->assertSame(['show_result' => false, 'golden_zones' => false], $analysis->options(2));
        $this->assertSame(['show_result' => true, 'golden_zones' => true], (new ChartAnalysis())->options(1));
    }

    public function test_strategy_rules_can_be_composed(): void
    {
        $first = new class implements StrategyRule {
            public function apply(array $context, array $result): array { return ['weight' => 2]; }
        };
        $second = new class implements StrategyRule {
            public function apply(array $context, array $result): array { $result['weight'] += 3; return $result; }
        };
        $this->assertSame(['weight' => 5, 'order_trade_zones' => []], (new StrategyOne([$first, $second]))->evaluate([]));
    }

}
