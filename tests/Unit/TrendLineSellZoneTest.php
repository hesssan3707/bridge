<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\ThreeTrendLineZone;
use App\Services\ThreeTrendLines\TrendLineValidity;
use PHPUnit\Framework\TestCase;

class TrendLineSellZoneTest extends TestCase
{
    private function rule(): ThreeTrendLineZone
    {
        $validity = new class extends TrendLineValidity {
            public function evaluate(array $line, array $candles, int $duration, int $until): array
            {
                return ['valid' => true, 'contacts' => 2, 'coverage' => 0.5];
            }
        };

        return new ThreeTrendLineZone($validity);
    }
    public function test_closed_break_adds_three_sell_points_between_the_top_lines(): void
    {
        $result = $this->rule()->apply($this->context(), ['scores' => ['buy' => 1, 'sell' => 2]]);
        $this->assertSame(5, $result['scores']['sell']);
        $this->assertSame('sell', $result['signal']);
        $this->assertSame(3, $result['trend_line_zones'][0]['score']);
        $this->assertSame(320, $result['trend_line_zones'][0]['start_time']);
        $this->assertSame(1920, $result['trend_line_zones'][0]['end_time']);
    }

    public function test_downward_lines_create_a_green_buy_zone_with_three_points(): void
    {
        $context = $this->context();
        foreach ($context['shapes'] as &$shape) {
            $shape['start_price'] = 200 - $shape['start_price'];
            $shape['end_price'] = 200 - $shape['end_price'];
        }
        unset($shape);
        foreach ($context['candles'] as &$candle) {
            $candle['close'] = 200 - $candle['close'];
        }
        unset($candle);
        $result = $this->rule()->apply($context, ['scores' => ['buy' => 0, 'sell' => 0]]);
        $this->assertSame(3, $result['scores']['buy']);
        $this->assertSame('buy', $result['signal']);
        $this->assertSame('buy', $result['trend_line_zones'][0]['direction']);
        $this->assertSame(320, $result['trend_line_zones'][0]['start_time']);
        $this->assertSame(1920, $result['trend_line_zones'][0]['end_time']);
    }

    public function test_zone_scores_without_a_third_line_crossing_in_both_directions(): void
    {
        foreach (['sell', 'buy'] as $direction) {
            $context = $this->context();
            $context['candles'][0]['close'] = 99;
            if ($direction === 'buy') {
                foreach ($context['shapes'] as &$shape) {
                    $shape['start_price'] = 200 - $shape['start_price'];
                    $shape['end_price'] = 200 - $shape['end_price'];
                }
                unset($shape);
                foreach ($context['candles'] as &$candle) {
                    $candle['close'] = 200 - $candle['close'];
                }
                unset($candle);
            }
            $result = $this->rule()->apply($context, []);
            $this->assertSame($direction, $result['signal']);
            $this->assertSame(3, $result['scores'][$direction]);
            $this->assertFalse($result['trend_line_zones'][0]['expired']);
        }
    }

    public function test_open_candle_and_wrong_slopes_do_not_trigger(): void
    {
        $context = $this->context();
        $context['now'] = 450;
        $this->assertSame([], $this->rule()->apply($context, [])['trend_line_zones']);
        $context = $this->context();
        $context['shapes'][2]['end_price'] = 100;
        $this->assertSame([], $this->rule()->apply($context, [])['trend_line_zones']);
    }

    public function test_opposite_direction_line_is_ignored_and_zone_extends_to_second_line(): void
    {
        $context = $this->context();
        $context['shapes'][2]['end_time'] = 480;
        $context['shapes'][2]['end_price'] = 112;
        $context['shapes'][] = ['id' => 4, 'shape_type' => 'trendline', 'start_time' => 0, 'end_time' => 600, 'start_price' => 120, 'end_price' => 100];
        $result = $this->rule()->apply($context, []);
        $this->assertSame('sell', $result['trend_line_zones'][0]['direction']);
        $this->assertSame(1920, $result['trend_line_zones'][0]['end_time']);
    }

    public function test_touching_twenty_percent_permanently_expires_the_zone(): void
    {
        $context = $this->context();
        $context['candles'][1]['low'] = 99;
        $expired = $this->rule()->apply($context, [])['trend_line_zones'][0];
        $this->assertTrue($expired['expired']);
        $this->assertSame(0, $expired['score']);
        foreach ($context['shapes'] as &$shape) {
            $shape['start_price'] = 200 - $shape['start_price'];
            $shape['end_price'] = 200 - $shape['end_price'];
        }
        unset($shape);
        foreach ($context['candles'] as &$candle) {
            $candle['close'] = 200 - $candle['close'];
            if (isset($candle['low'])) {
                $candle['high'] = 200 - $candle['low'];
                unset($candle['low']);
            }
        }
        unset($candle);
        $expired = $this->rule()->apply($context, [])['trend_line_zones'][0];
        $this->assertTrue($expired['expired']);
        $this->assertSame(0, $expired['score']);
    }

    public function test_similar_slopes_are_accepted_independently_of_chart_scale(): void
    {
        $context = $this->context();
        $context['time_scale'] = 1;
        $context['price_scale'] = 100;
        $this->assertSame('sell', $this->rule()->apply($context, [])['trend_line_zones'][0]['direction']);
        $context['time_scale'] = null;
        $context['price_scale'] = null;
        $this->assertSame('sell', $this->rule()->apply($context, [])['trend_line_zones'][0]['direction']);
    }

    public function test_partially_overlapping_zones_do_not_receive_bonus(): void
    {
        $context = $this->context();
        $context['now'] = 600;
        foreach (array_slice($context['shapes'], 0, 3) as $shape) {
            $shape['id'] += 3;
            $shape['start_price'] = 210 - $shape['start_price'];
            $shape['end_price'] = 210 - $shape['end_price'];
            $context['shapes'][] = $shape;
        }
        $context['candles'][] = ['time' => 480, 'close' => 104];
        $result = $this->rule()->apply($context, ['scores' => ['buy' => 0, 'sell' => 0]]);
        $zones = array_column($result['trend_line_zones'], null, 'direction');
        $this->assertCount(2, $zones);
        $this->assertSame(3, $zones['buy']['score']);
        $this->assertSame(0, $zones['buy']['overlap_bonus']);
        $this->assertSame(3, $zones['sell']['score']);
        $this->assertSame(['buy' => 3, 'sell' => 3], $result['scores']);
        $this->assertNull($result['signal']);
        $this->assertSame(0, $result['weight']);
    }

    public function test_intersections_must_be_in_the_middle_of_the_previous_line(): void
    {
        $context = $this->context();
        $this->assertCount(1, $this->rule()->apply($context, [])['trend_line_zones']);
        $context['shapes'][1]['start_price'] = 88.8;
        $context['shapes'][1]['end_price'] = 108.8;
        $this->assertSame([], $this->rule()->apply($context, [])['trend_line_zones']);
        $context = $this->context();
        $context['shapes'][2]['start_price'] = 100;
        $context['shapes'][2]['end_price'] = 128;
        $this->assertSame([], $this->rule()->apply($context, [])['trend_line_zones']);
    }

    public function test_intersections_after_first_contacts_are_accepted_within_previous_lines(): void
    {
        $validity = new class extends TrendLineValidity {
            public function evaluate(array $line, array $candles, int $duration, int $until): array
            {
                return ['valid' => true, 'first_contact' => [126 => 1798279560, 128 => 1798324260, 129 => 1798351920][$line['id']]];
            }
        };
        $context = [
            'timeframe' => '1m', 'now' => 1798353180,
            'shapes' => [
                ['id' => 126, 'shape_type' => 'trendline', 'start_time' => 1798275420, 'end_time' => 1798395300, 'start_price' => 1554.0562160475, 'end_price' => 1583.1812238526],
                ['id' => 128, 'shape_type' => 'trendline', 'start_time' => 1798319940, 'end_time' => 1798399620, 'start_price' => 1564.1936497034, 'end_price' => 1593.8818482672],
                ['id' => 129, 'shape_type' => 'trendline', 'start_time' => 1798350780, 'end_time' => 1798380240, 'start_price' => 1574.7333624727, 'end_price' => 1601.2619700281],
            ],
            'candles' => [['time' => 1798353000, 'close' => 1600], ['time' => 1798353060, 'close' => 1600]],
        ];
        $result = (new ThreeTrendLineZone($validity))->apply($context, []);
        $combination = $result['trend_line_diagnostics']['directions']['sell']['combinations'][0];
        $this->assertTrue($combination['second_intersection']);
        $this->assertTrue($combination['third_intersection']);
        $this->assertCount(1, $result['trend_line_zones']);
    }

    public function test_invalid_intermediate_line_does_not_hide_valid_triple(): void
    {
        $context = $this->context();
        $context['shapes'][] = ['id' => 4, 'shape_type' => 'trendline', 'start_time' => 320, 'end_time' => 600, 'start_price' => 96.6, 'end_price' => 121.8];
        $result = $this->rule()->apply($context, []);
        $this->assertCount(1, $result['trend_line_zones']);
        $this->assertSame(3, $result['trend_line_zones'][0]['score']);
    }

    public function test_zone_scores_three_across_its_range(): void
    {
        $context = $this->context();
        $context['candles'][1]['close'] = 105;
        $result = $this->rule()->apply($context, []);
        $this->assertSame(3, $result['trend_line_zones'][0]['score']);
        $context['candles'][1]['close'] = 102;
        $this->assertSame(3, $this->rule()->apply($context, [])['trend_line_zones'][0]['score']);
        $context['candles'][1]['close'] = 105;
        foreach ($context['shapes'] as &$shape) {
            $shape['start_price'] = 200 - $shape['start_price'];
            $shape['end_price'] = 200 - $shape['end_price'];
        }
        unset($shape);
        foreach ($context['candles'] as &$candle) {
            $candle['close'] = 200 - $candle['close'];
        }
        unset($candle);
        $result = $this->rule()->apply($context, []);
        $this->assertSame(3, $result['trend_line_zones'][0]['score']);
    }

    public function test_first_contact_sets_start_and_changes_intersection_range(): void
    {
        $validity = new class extends TrendLineValidity {
            public function evaluate(array $line, array $candles, int $duration, int $until): array
            {
                $time = [1 => 100, 2 => 200, 3 => 320][$line['id']];
                return ['valid' => true, 'contacts' => 2, 'coverage' => 0.5, 'first_contact' => $time, 'contact_points' => [['time' => $time, 'price' => $line['price'] + ($time - $line['start']) * $line['slope']]]];
            }
        };
        $result = (new ThreeTrendLineZone($validity))->apply($this->context(), []);
        $this->assertSame(100, $result['trend_line_contacts'][0]['time']);
        $this->assertEquals(82, $result['trend_line_contacts'][0]['price']);
        $this->assertSame([], $result['trend_line_zones']);
    }

    private function context(): array
    {
        return [
            'timeframe' => '1m', 'now' => 500,
            'shapes' => [
                ['id' => 1, 'shape_type' => 'trendline', 'start_time' => 0, 'end_time' => 600, 'start_price' => 80, 'end_price' => 92],
                ['id' => 2, 'shape_type' => 'trendline', 'start_time' => 200, 'end_time' => 600, 'start_price' => 87, 'end_price' => 107],
                ['id' => 3, 'shape_type' => 'trendline', 'start_time' => 320, 'end_time' => 600, 'start_price' => 96, 'end_price' => 124],
            ],
            'candles' => [
                ['time' => 360, 'close' => 112],
                ['time' => 420, 'close' => 102],
            ],
        ];
    }
}
