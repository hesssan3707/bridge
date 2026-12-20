<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\ThreeTrendLineZone;
use App\Services\ThreeTrendLines\TrendLineValidity;
use PHPUnit\Framework\TestCase;

class ThreeTrendLineLifecycleTest extends TestCase
{
    public function test_open_candle_cannot_cross_the_third_line_or_expire_the_zone(): void
    {
        foreach (['sell', 'buy'] as $direction) {
            $context = $this->context();
            array_pop($context['candles']);
            $context['candles'][] = ['time' => 800, 'open' => 145, 'high' => 146, 'low' => 110, 'close' => 140];
            $context['now'] = 830;
            if ($direction === 'buy') {
                foreach ($context['shapes'] as &$shape) {
                    $shape['start_price'] = 300 - $shape['start_price'];
                    $shape['end_price'] = 300 - $shape['end_price'];
                }
                unset($shape);
                foreach ($context['candles'] as &$candle) {
                    [$candle['high'], $candle['low']] = [300 - $candle['low'], 300 - $candle['high']];
                    $candle['open'] = 300 - $candle['open'];
                    $candle['close'] = 300 - $candle['close'];
                }
                unset($candle);
            }
            $validity = $this->createStub(TrendLineValidity::class);
            $validity->method('evaluate')->willReturn(['valid' => true, 'contacts' => 2, 'coverage' => 0.5]);
            $service = new ThreeTrendLineZone($validity);
            $zone = $service->apply($context, [])['trend_line_zones'][0];
            $this->assertFalse($zone['third_break_crossed']);
            $this->assertFalse($zone['expired']);
            $context['now'] = 860;
            $zone = $service->apply($context, [])['trend_line_zones'][0];
            $this->assertTrue($zone['third_break_crossed']);
            $this->assertTrue($zone['expired']);
        }
    }

    public function test_line_start_order_is_checked_independently_of_line_lengths(): void
    {
        $context = $this->context();
        $service = new ThreeTrendLineZone();
        $result = $service->apply($context, []);
        $this->assertTrue($result['trend_line_diagnostics']['directions']['sell']['combinations'][0]['start_order']);
        $context['shapes'][0]['start_time'] = 250;
        $context['shapes'][0]['start_price'] = 85;
        $result = $service->apply($context, []);
        $this->assertFalse($result['trend_line_diagnostics']['directions']['sell']['combinations'][0]['start_order']);
        $this->assertSame([], $result['trend_line_zones']);
    }

    public function test_confirmed_third_line_is_deleted_only_after_a_closed_return_candle(): void
    {
        foreach (['sell', 'buy'] as $direction) {
            $context = $this->context();
            $context['shapes'][2]['third_break_confirmed'] = true;
            $context['shapes'][2]['third_break_confirmed_at'] = 860;
            $context['shapes'][2]['third_break_timeframe'] = '1m';
            $context['candles'][] = ['time' => 860, 'open' => 157, 'high' => 160, 'low' => 155, 'close' => 158];
            if ($direction === 'buy') {
                foreach ($context['shapes'] as &$shape) {
                    $shape['start_price'] = 300 - $shape['start_price'];
                    $shape['end_price'] = 300 - $shape['end_price'];
                }
                unset($shape);
                foreach ($context['candles'] as &$candle) {
                    [$candle['high'], $candle['low']] = [300 - $candle['low'], 300 - $candle['high']];
                    $candle['open'] = 300 - $candle['open'];
                    $candle['close'] = 300 - $candle['close'];
                }
                unset($candle);
            }
            $service = new ThreeTrendLineZone();
            $this->assertSame([], $service->apply($context, [])['deleted_trend_line_ids']);
            $context['now'] = 1000;
            $rejected = $context;
            $rejected['shapes'][2]['third_break_confirmed'] = false;
            $this->assertSame([], $service->apply($rejected, [])['deleted_trend_line_ids']);
            $otherFrame = $context;
            $otherFrame['shapes'][2]['third_break_timeframe'] = '5m';
            $this->assertSame([], $service->apply($otherFrame, [])['deleted_trend_line_ids']);
            $result = $service->apply($context, []);
            $this->assertSame([3], $result['deleted_trend_line_ids']);
            $this->assertSame([], $result['trend_line_zones']);
        }
    }

    public function test_simulated_price_scores_a_pending_zone_without_changing_real_break_state(): void
    {
        $context = $this->context();
        array_pop($context['candles']);
        $service = new ThreeTrendLineZone();
        $this->assertFalse($service->apply($context, [])['trend_line_zones'][0]['in_analysis_range']);
        $context['simulation_price'] = 136;
        $simulated = $service->apply($context, []);
        $this->assertSame('sell', $simulated['signal']);
        $this->assertSame(5, $simulated['scores']['sell']);
        unset($context['simulation_price']);
        $this->assertFalse($service->apply($context, [])['trend_line_zones'][0]['in_analysis_range']);
    }

    public function test_valid_lines_show_unscored_zone_before_break_in_both_directions(): void
    {
        foreach (['sell', 'buy'] as $direction) {
            $context = $this->context();
            array_pop($context['candles']);
            array_pop($context['candles']);
            if ($direction === 'buy') {
                foreach ($context['shapes'] as &$shape) {
                    $shape['start_price'] = 250 - $shape['start_price'];
                    $shape['end_price'] = 250 - $shape['end_price'];
                }
                unset($shape);
                foreach ($context['candles'] as &$candle) {
                    [$candle['high'], $candle['low']] = [250 - $candle['low'], 250 - $candle['high']];
                    $candle['open'] = 250 - $candle['open'];
                    $candle['close'] = 250 - $candle['close'];
                }
                unset($candle);
            }
            $result = (new ThreeTrendLineZone())->apply($context, []);
            $this->assertCount(1, $result['trend_line_zones']);
            $zone = $result['trend_line_zones'][0];
            $this->assertSame($direction, $zone['direction']);
            $this->assertFalse($zone['expired']);
            $this->assertFalse($zone['in_analysis_range']);
            $this->assertSame(0, $zone['score']);
            $this->assertNull($result['signal']);
        }
    }

    public function test_invalid_lines_do_not_show_a_preview(): void
    {
        $context = $this->context();
        array_pop($context['candles']);
        array_pop($context['candles']);
        foreach ($context['candles'] as &$candle) {
            if ($candle['time'] === 680) $candle['low'] = 135;
        }
        unset($candle);
        $result = (new ThreeTrendLineZone())->apply($context, []);
        $this->assertSame([], $result['trend_line_zones']);
        $diagnostics = $result['trend_line_diagnostics']['directions']['sell'];
        $this->assertSame(3, $diagnostics['line_count']);
        $this->assertSame('none', $diagnostics['zone']);
        $this->assertSame(1, $diagnostics['combinations'][0]['lines'][2]['contacts']);
        $this->assertFalse($diagnostics['combinations'][0]['lines'][2]['valid']);
        $this->assertTrue($diagnostics['combinations'][0]['second_intersection']);
    }

    public function test_valid_lines_extend_and_break_of_second_deletes_third(): void
    {
        $context = $this->context();
        $result = (new ThreeTrendLineZone())->apply($context, []);
        $this->assertCount(1, $result['trend_line_zones']);
        $this->assertSame([1 => 2600, 2 => 2300, 3 => 2000], $result['trend_line_extensions']);
        $this->assertSame([], $result['deleted_trend_line_ids']);

        $context['now'] = 1000;
        $context['candles'][] = ['time' => 860, 'open' => 100, 'high' => 102, 'low' => 98, 'close' => 99];
        $result = (new ThreeTrendLineZone())->apply($context, []);
        $this->assertSame([3], $result['deleted_trend_line_ids']);
        $this->assertSame([], $result['trend_line_extensions']);
        $this->assertSame([], $result['trend_line_zones']);
    }

    public function test_descending_lines_and_tolerance_for_full_body_break(): void
    {
        $context = $this->context();
        foreach ($context['shapes'] as &$shape) {
            $shape['start_price'] = 250 - $shape['start_price'];
            $shape['end_price'] = 250 - $shape['end_price'];
        }
        unset($shape);
        foreach ($context['candles'] as &$candle) {
            [$candle['high'], $candle['low']] = [250 - $candle['low'], 250 - $candle['high']];
            $candle['open'] = 250 - $candle['open'];
            $candle['close'] = 250 - $candle['close'];
        }
        unset($candle);
        $result = (new ThreeTrendLineZone())->apply($context, []);
        $this->assertSame('buy', $result['trend_line_zones'][0]['direction']);
        $context['now'] = 1000;
        $context['candles'][] = ['time' => 860, 'open' => 130.2, 'high' => 131, 'low' => 127, 'close' => 128];
        $result = (new ThreeTrendLineZone())->apply($context, []);
        $this->assertSame([], $result['deleted_trend_line_ids']);
        $context['candles'][count($context['candles']) - 1] = ['time' => 860, 'open' => 150, 'high' => 152, 'low' => 148, 'close' => 151];
        $result = (new ThreeTrendLineZone())->apply($context, []);
        $this->assertSame([3], $result['deleted_trend_line_ids']);
    }

    public function test_extension_distance_depends_on_timeframe(): void
    {
        foreach (['15m' => [15, 20], '1h' => [60, 10]] as $timeframe => [$factor, $ahead]) {
            $context = $this->context();
            $context['timeframe'] = $timeframe;
            $context['now'] *= $factor;
            foreach ($context['shapes'] as &$shape) {
                $shape['start_time'] *= $factor;
                $shape['end_time'] *= $factor;
            }
            unset($shape);
            foreach ($context['candles'] as &$candle) {
                $candle['time'] *= $factor;
            }
            unset($candle);
            $result = (new ThreeTrendLineZone())->apply($context, []);
            $duration = 60 * $factor;
            $latest = 800 * $factor;
            $this->assertSame($latest + ($ahead + 10) * $duration, $result['trend_line_extensions'][1]);
            $this->assertSame($latest + ($ahead + 5) * $duration, $result['trend_line_extensions'][2]);
            $this->assertSame($latest + $ahead * $duration, $result['trend_line_extensions'][3]);
        }
    }

    private function context(): array
    {
        return [
            'timeframe' => '1m', 'now' => 900,
            'shapes' => [
                ['id' => 1, 'shape_type' => 'trendline', 'start_time' => 0, 'end_time' => 600, 'start_price' => 80, 'end_price' => 92],
                ['id' => 2, 'shape_type' => 'trendline', 'start_time' => 200, 'end_time' => 600, 'start_price' => 87, 'end_price' => 107],
                ['id' => 3, 'shape_type' => 'trendline', 'start_time' => 440, 'end_time' => 800, 'start_price' => 108, 'end_price' => 144],
            ],
            'candles' => [
                ['time' => 0, 'open' => 81, 'high' => 82, 'low' => 80, 'close' => 81],
                ['time' => 60, 'open' => 85, 'high' => 86, 'low' => 84, 'close' => 85],
                ['time' => 90, 'open' => 88, 'high' => 89, 'low' => 87, 'close' => 88],
                ['time' => 120, 'open' => 89, 'high' => 90, 'low' => 88, 'close' => 89],
                ['time' => 180, 'open' => 84, 'high' => 85, 'low' => 83.6, 'close' => 84.5],
                ['time' => 240, 'open' => 90, 'high' => 91, 'low' => 89, 'close' => 90],
                ['time' => 260, 'open' => 100, 'high' => 101, 'low' => 99, 'close' => 100],
                ['time' => 280, 'open' => 100, 'high' => 101, 'low' => 99, 'close' => 100],
                ['time' => 300, 'open' => 97, 'high' => 98, 'low' => 96, 'close' => 97],
                ['time' => 320, 'open' => 97, 'high' => 98, 'low' => 96, 'close' => 97],
                ['time' => 360, 'open' => 96, 'high' => 97, 'low' => 95, 'close' => 96],
                ['time' => 380, 'open' => 111, 'high' => 112, 'low' => 110, 'close' => 111],
                ['time' => 440, 'open' => 109, 'high' => 110, 'low' => 108, 'close' => 109],
                ['time' => 500, 'open' => 118, 'high' => 119, 'low' => 117, 'close' => 118],
                ['time' => 560, 'open' => 126, 'high' => 127, 'low' => 125, 'close' => 126],
                ['time' => 600, 'open' => 131, 'high' => 132, 'low' => 130, 'close' => 131],
                ['time' => 620, 'open' => 133, 'high' => 134, 'low' => 132, 'close' => 133],
                ['time' => 680, 'open' => 133, 'high' => 134, 'low' => 132, 'close' => 133],
                ['time' => 740, 'open' => 143, 'high' => 144, 'low' => 142, 'close' => 143],
                ['time' => 800, 'open' => 140, 'high' => 142, 'low' => 130, 'close' => 132],
            ],
        ];
    }
}
