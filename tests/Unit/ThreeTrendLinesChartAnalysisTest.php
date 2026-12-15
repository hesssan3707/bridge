<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\ChartAnalysis;
use App\Services\ThreeTrendLines\LockedZoneGuard;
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
        $this->assertSame(['weight' => 5], (new StrategyOne([$first, $second]))->evaluate([]));
    }

    public function test_locked_zone_blocks_intersecting_new_rectangles_until_deletable(): void
    {
        $zone = ['id' => 1, 'expired' => true, 'direction' => 'buy', 'upper' => 110, 'lower' => 90, 'start_time' => 10, 'deletable_at' => 50];
        $shape = ['start_time' => 20, 'end_time' => 30, 'start_price' => 100, 'end_price' => 105, 'auto_extend' => true];
        $guard = new LockedZoneGuard();
        $this->assertTrue($guard->overlaps($shape, [$zone], 40));
        $this->assertTrue($guard->overlaps($shape, [$zone], null));
        $this->assertFalse($guard->overlaps($shape, [$zone], 50));
        $this->assertFalse($guard->overlaps($shape, [$zone], 40, 1));
        $shape['start_price'] = 140;
        $shape['end_price'] = 150;
        $this->assertFalse($guard->overlaps($shape, [$zone], 40));
        $zone['direction'] = 'sell';
        $shape['start_price'] = 80;
        $shape['end_price'] = 85;
        $this->assertTrue($guard->overlaps($shape, [$zone], 40));
        $shape['start_time'] = 50;
        $shape['end_time'] = 60;
        $this->assertFalse($guard->overlaps($shape, [$zone], 40));
    }
}
