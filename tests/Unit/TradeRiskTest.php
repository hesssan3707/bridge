<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\TradeRisk;
use PHPUnit\Framework\TestCase;

class TradeRiskTest extends TestCase
{
    public function test_three_trend_line_risk_stops_after_touch_but_other_untouched_zones_still_apply(): void
    {
        $trade = ['id' => 1, 'expired' => false, 'direction' => null, 'levels_ready' => false, 'entries' => [], 'start_time' => 1, 'end_time' => null, 'lower' => 90, 'upper' => 95, 'touched' => false];
        $trend = ['direction' => 'buy', 'expired' => false, 'start_time' => 0, 'end_time' => 100, 'lower_start' => 100, 'lower_end' => 110, 'upper_start' => 110, 'upper_end' => 120];
        $service = new TradeRisk();
        $this->assertSame(-3, $service->evaluate([$trade], [], [], null, 50, [$trend])['total']);
        $trade['touched'] = true;
        $this->assertSame(0, $service->evaluate([$trade], [], [], null, 50, [$trend])['total']);
        $other = array_merge($trade, ['id' => 2, 'touched' => false]);
        $this->assertSame(-3, $service->evaluate([$trade, $other], [], [], null, 50, [$trend])['total']);
    }

    public function test_trade_zone_beyond_three_trend_lines_adds_one_risk_in_both_directions(): void
    {
        $service = new TradeRisk();
        $trade = ['id' => 1, 'expired' => false, 'direction' => null, 'levels_ready' => false, 'entries' => [], 'start_time' => 1, 'end_time' => null, 'lower' => 90, 'upper' => 95];
        $trend = ['direction' => 'buy', 'expired' => false, 'pending' => true, 'start_time' => 0, 'end_time' => 100, 'lower_start' => 100, 'lower_end' => 110, 'upper_start' => 110, 'upper_end' => 120];
        $risk = $service->evaluate([$trade, $trade], [], [], null, 50, [$trend, $trend]);
        $this->assertSame(-3, $risk['total']);
        $this->assertSame('three_trend_line_zone', $risk['components'][0]['type']);
        $trend['direction'] = 'sell';
        $trade['lower'] = 120;
        $trade['upper'] = 125;
        $this->assertSame(-3, $service->evaluate([$trade], [], [], null, 50, [$trend])['total']);

        $trade['lower'] = 114;
        $this->assertSame(0, $service->evaluate([$trade], [], [], null, 50, [$trend])['total']);
        $trade['lower'] = 120;
        $trend['expired'] = true;
        $this->assertSame(0, $service->evaluate([$trade], [], [], null, 50, [$trend])['total']);
        $trend['expired'] = false;
        $trade['expired'] = true;
        $this->assertSame(0, $service->evaluate([$trade], [], [], null, 50, [$trend])['total']);
        $trade['expired'] = false;
        $trade['end_time'] = 49;
        $this->assertSame(0, $service->evaluate([$trade], [], [], null, 50, [$trend])['total']);
        $trade['end_time'] = null;
        $this->assertSame(0, $service->evaluate([$trade], [], [], null, 101, [$trend])['total']);
    }

    public function test_risks_stack_and_midpoint_entry_includes_fees(): void
    {
        $zone = ['id' => 1, 'expired' => false, 'direction' => 'buy', 'levels_ready' => true,
            'lower' => 90, 'upper' => 110, 'entries' => [['price' => 90, 'volume' => 1]],
            'stop_loss' => 80, 'take_profit' => 106];
        $risk = (new TradeRisk())->evaluate([$zone], [['event' => 'A', 'impact' => 'High', 'event_at' => '10:00'], ['event' => 'B', 'impact' => 'Medium', 'event_at' => '10:30']], [['trend_line_id' => 3], ['trend_line_id' => 4]]);
        $this->assertSame(-9, $risk['total']);
        $component = end($risk['components']);
        $this->assertEquals(100, $component['entry']);
        $this->assertEqualsWithDelta((6 - 206 * 0.002) / (20 + 100 * 0.002 + 80 * 0.006), $component['ratio'], 0.000001);
        $this->assertSame(-3, $component['score']);
    }

    public function test_only_strongest_news_at_each_time_is_scored(): void
    {
        $risk = (new TradeRisk())->evaluate([], [
            ['event' => 'Medium', 'impact' => 'Medium', 'event_at' => '10:00'],
            ['event' => 'High', 'impact' => 'High', 'event_at' => '10:00'],
            ['event' => 'Another high', 'impact' => 'High', 'event_at' => '10:00'],
            ['event' => 'Later', 'impact' => 'Medium', 'event_at' => '10:30'],
        ], []);
        $this->assertSame(-4, $risk['total']);
        $this->assertCount(2, $risk['components']);
        $this->assertSame('High', $risk['components'][0]['label']);
    }

    public function test_only_one_stop_loss_penalty_is_applied(): void
    {
        $risk = (new TradeRisk())->evaluate([], [], [['trend_line_id' => 3], ['trend_line_id' => 4]]);
        $this->assertSame(-2, $risk['total']);
        $this->assertCount(1, $risk['components']);
    }

    public function test_ordered_separate_zones_adjust_only_the_zone_containing_price(): void
    {
        $small = ['id' => 1, 'expired' => false, 'direction' => 'buy', 'preview_direction' => null, 'levels_ready' => true,
            'entries' => [], 'lower' => 100, 'upper' => 110, 'start_time' => 1, 'end_time' => null];
        $large = ['id' => 2, 'expired' => false, 'direction' => 'buy', 'preview_direction' => null, 'levels_ready' => true,
            'entries' => [], 'lower' => 70, 'upper' => 90, 'start_time' => 1, 'end_time' => null];
        $service = new TradeRisk();
        $this->assertSame(-2, $service->evaluate([$small, $large], [], [], 105, 10)['total']);
        $this->assertSame(2, $service->evaluate([$small, $large], [], [], 80, 10)['total']);
        $this->assertSame(0, $service->evaluate([$small, $large], [], [], 95, 10)['total']);
        $large['direction'] = null;
        $large['preview_direction'] = 'buy';
        $this->assertSame(-2, $service->evaluate([$small, $large], [], [], 105, 10)['total']);
        $large['direction'] = 'sell';
        $this->assertSame(0, $service->evaluate([$small, $large], [], [], 105, 10)['total']);
        $large['direction'] = 'buy';
        $large['upper'] = 105;
        $this->assertSame(0, $service->evaluate([$small, $large], [], [], 108, 10)['total']);
        $large['lower'] = 120;
        $large['upper'] = 140;
        $large['direction'] = $small['direction'] = 'sell';
        $this->assertSame(-2, $service->evaluate([$small, $large], [], [], 105, 10)['total']);
        $this->assertSame(2, $service->evaluate([$small, $large], [], [], 130, 10)['total']);
        $large['expired'] = true;
        $this->assertSame(0, $service->evaluate([$small, $large], [], [], 105, 10)['total']);
    }

    public function test_smaller_next_zone_changes_score_by_one(): void
    {
        $first = ['id' => 1, 'expired' => false, 'direction' => 'buy', 'preview_direction' => null, 'levels_ready' => true,
            'entries' => [], 'lower' => 100, 'upper' => 120, 'start_time' => 1, 'end_time' => null];
        $second = ['id' => 2, 'expired' => false, 'direction' => 'buy', 'preview_direction' => null, 'levels_ready' => true,
            'entries' => [], 'lower' => 80, 'upper' => 90, 'start_time' => 1, 'end_time' => null];
        $service = new TradeRisk();
        $firstRisk = $service->evaluate([$first, $second], [], [], 110, 10);
        $this->assertSame(-1, $firstRisk['total']);
        $this->assertSame('وجود محدوده معامله مهمتر در مسیر کندل ها', $firstRisk['components'][0]['label']);
        $this->assertSame(1, $service->evaluate([$first, $second], [], [], 85, 10)['total']);
        $first['direction'] = $second['direction'] = 'sell';
        $second['lower'] = 130;
        $second['upper'] = 140;
        $this->assertSame(-1, $service->evaluate([$first, $second], [], [], 110, 10)['total']);
        $this->assertSame(1, $service->evaluate([$first, $second], [], [], 135, 10)['total']);
    }

    public function test_nearest_sell_zone_is_penalized_before_entry_even_if_levels_overlap(): void
    {
        $lower = ['id' => 1, 'expired' => false, 'direction' => null, 'preview_direction' => 'sell', 'levels_ready' => true,
            'entries' => [], 'lower' => 100, 'upper' => 110, 'start_time' => 1, 'end_time' => null,
            'stop_loss' => 120, 'take_profit' => 90, 'in_analysis_range' => true];
        $upper = ['id' => 2, 'expired' => false, 'direction' => null, 'preview_direction' => 'sell', 'levels_ready' => true,
            'entries' => [], 'lower' => 115, 'upper' => 135, 'start_time' => 1, 'end_time' => null,
            'stop_loss' => 155, 'take_profit' => 95, 'in_analysis_range' => true];
        $risk = (new TradeRisk())->evaluate([$lower, $upper], [], [], 80, 10);
        $this->assertSame(-2, $risk['total']);
        $this->assertSame('zone_order', $risk['components'][0]['type']);
    }

    public function test_reward_risk_thresholds(): void
    {
        $service = new TradeRisk();
        foreach (['buy', 'sell'] as $direction) {
            $zone = ['id' => 1, 'expired' => false, 'direction' => $direction, 'levels_ready' => true,
                'lower' => 90, 'upper' => 110, 'entries' => [['price' => 90, 'volume' => 1]],
                'stop_loss' => $direction === 'buy' ? 90 : 110];
            foreach ([[0.4, 1], [1 / 3, 0], [0.32, -3], [0.25, -3], [0.24, -4], [1 / 50, -49], [0.019, -50], [0, -50]] as [$ratio, $expected]) {
                $loss = $direction === 'buy' ? 10.74 : 10.86;
                $zone['take_profit'] = $direction === 'buy'
                    ? (100.2 + $loss * $ratio) / 0.998
                    : (99.8 - $loss * $ratio) / 1.002;
                $this->assertSame($expected, $service->evaluate([$zone], [], [])['total'], "$direction ratio $ratio");
            }
        }
    }

    public function test_exchange_fees_are_applied_at_entry_and_exit(): void
    {
        $zone = ['id' => 1, 'expired' => false, 'direction' => 'buy', 'levels_ready' => true,
            'lower' => 990, 'upper' => 1010, 'entries' => [['price' => 1000, 'volume' => 1]],
            'stop_loss' => 980, 'take_profit' => 1030];
        $risk = (new TradeRisk())->evaluate([$zone], [], [], null, null, [], ['maker' => 0.001, 'taker' => 0.003]);
        $component = $risk['components'][0];
        $this->assertEqualsWithDelta((30 - 1000 * 0.001 - 1030 * 0.001) / (20 + 1000 * 0.001 + 980 * 0.003), $component['ratio'], 0.000001);
        $this->assertSame(1, $component['score']);
    }
}
