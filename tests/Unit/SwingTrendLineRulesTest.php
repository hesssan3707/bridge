<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\SwingPoints;
use App\Services\ThreeTrendLines\TrendLineValidity;
use PHPUnit\Framework\TestCase;

class SwingTrendLineRulesTest extends TestCase
{
    public function test_swing_detection_requires_two_candles_on_each_side(): void
    {
        $candles = [];
        foreach ([5, 4, 2, 4, 5, 8, 5, 4, 3, 4, 5] as $index => $price) {
            $candles[] = ['time' => $index, 'low' => $price, 'high' => $price + 1];
        }
        $points = (new SwingPoints())->detect($candles);
        $this->assertSame(['low', 'high', 'low'], array_column($points, 'type'));
        $this->assertSame([2, 5, 8], array_column($points, 'time'));
    }

    public function test_contact_groups_and_structure_in_both_directions(): void
    {
        foreach ([1, -1] as $orientation) {
            $candles = [];
            for ($index = 0; $index <= 100; $index++) {
                $price = 100 + $index * 0.01;
                $low = in_array($index, [10, 14, 40, 70], true) ? $price : $price + 4;
                $high = $low + 1;
                $candles[] = ['time' => $index, 'low' => $orientation > 0 ? $low : 300 - $high, 'high' => $orientation > 0 ? $high : 300 - $low];
            }
            $points = [];
            foreach ([[10, 'low', 100.1], [25, 'high', 110], [40, 'low', 100.4], [55, 'high', 110], [70, 'low', 100.7]] as [$index, $type, $price]) {
                $points[] = ['time' => $index, 'index' => $index, 'type' => $orientation > 0 ? $type : ($type === 'low' ? 'high' : 'low'), 'price' => $orientation > 0 ? $price : 300 - $price];
            }
            $swings = $this->createStub(SwingPoints::class);
            $swings->method('detect')->willReturn($points);
            $line = ['start' => 0, 'end' => 100, 'price' => $orientation > 0 ? 100 : 200, 'slope' => $orientation * 0.01];
            $result = (new TrendLineValidity($swings))->evaluate($line, $candles, 1, 101);
            $this->assertTrue($result['valid']);
            $this->assertSame(3, $result['contacts']);
            $this->assertSame([10, 40, 70], array_column($result['representatives'], 'time'));
            $this->assertTrue($result['spacing_valid']);
            $this->assertTrue($result['structure_valid']);
        }
    }

    public function test_missing_swings_use_candle_height_tolerance(): void
    {
        $candles = [['time' => 1, 'low' => 101.5, 'high' => 103.5], ['time' => 8, 'low' => 108.5, 'high' => 110.5]];
        $result = (new TrendLineValidity())->evaluate(['start' => 0, 'end' => 10, 'price' => 100, 'slope' => 1], $candles, 1, 10);
        $this->assertFalse($result['swing_available']);
        $this->assertTrue($result['valid']);
    }

    public function test_swing_structure_does_not_invalidate_contacts(): void
    {
        $candles = [['time' => 1, 'low' => 101, 'high' => 102], ['time' => 8, 'low' => 108, 'high' => 109]];
        $swings = $this->createStub(SwingPoints::class);
        $swings->method('detect')->willReturn([['time' => 1, 'type' => 'low', 'price' => 101], ['time' => 4, 'type' => 'high', 'price' => 110], ['time' => 8, 'type' => 'low', 'price' => 100]]);
        $result = (new TrendLineValidity($swings))->evaluate(['start' => 0, 'end' => 10, 'price' => 100, 'slope' => 1], $candles, 1, 10);
        $this->assertFalse($result['structure_valid']);
        $this->assertTrue($result['valid']);
    }

    public function test_real_swing_detector_drives_line_validity(): void
    {
        $candles = [];
        for ($index = 0; $index <= 100; $index++) {
            $price = 100 + $index * 0.01;
            $low = $price + (in_array($index, [10, 40, 70], true) ? 0 : 4);
            $high = $price + (in_array($index, [25, 55], true) ? 10 : 5);
            $candles[] = ['time' => $index, 'low' => $low, 'high' => $high];
        }
        $line = ['start' => 0, 'end' => 100, 'price' => 100, 'slope' => 0.01];
        $result = (new TrendLineValidity())->evaluate($line, $candles, 1, 101);
        $this->assertTrue($result['swing_available']);
        $this->assertTrue($result['structure_valid']);
        $this->assertTrue($result['spacing_valid']);
        $this->assertTrue($result['valid']);
    }

    public function test_independent_groups_closer_than_fifteen_percent_are_invalid(): void
    {
        $candles = [];
        for ($index = 0; $index <= 100; $index++) {
            $price = 100 + $index * 0.01;
            $low = $price + (in_array($index, [10, 20, 70], true) ? 0 : 4);
            $candles[] = ['time' => $index, 'low' => $low, 'high' => $low + 1];
        }
        $points = [];
        foreach ([[10, 'low', 100.1], [15, 'high', 110], [20, 'low', 100.2], [50, 'high', 110], [70, 'low', 100.7]] as [$time, $type, $price]) {
            $points[] = compact('time', 'type', 'price');
        }
        $swings = $this->createStub(SwingPoints::class);
        $swings->method('detect')->willReturn($points);
        $result = (new TrendLineValidity($swings))->evaluate(['start' => 0, 'end' => 100, 'price' => 100, 'slope' => 0.01], $candles, 1, 101);
        $this->assertSame(3, $result['contacts']);
        $this->assertFalse($result['spacing_valid']);
        $this->assertFalse($result['valid']);
    }

    public function test_missing_candles_do_not_shorten_contact_distances(): void
    {
        $candles = [];
        foreach ([0, 10, 20, 40, 70, 100] as $time) {
            $price = 100 + $time * 0.01;
            $candles[] = ['time' => $time, 'low' => $price, 'high' => $price + 1];
        }
        $swings = $this->createStub(SwingPoints::class);
        $swings->method('detect')->willReturn([
            ['time' => 0, 'type' => 'low', 'price' => 100],
            ['time' => 10, 'type' => 'high', 'price' => 110],
            ['time' => 20, 'type' => 'low', 'price' => 100.2],
        ]);
        $result = (new TrendLineValidity($swings))->evaluate(['start' => 0, 'end' => 100, 'price' => 100, 'slope' => 0.01], $candles, 1, 101);
        $this->assertSame(6, $result['contacts']);
        $this->assertFalse($result['spacing_valid']);
        $this->assertEqualsWithDelta(1, $result['coverage'], 0.000001);
        $candles = array_values(array_filter($candles, static fn ($candle) => !in_array($candle['time'], [10, 20], true)));
        $result = (new TrendLineValidity($swings))->evaluate(['start' => 0, 'end' => 100, 'price' => 100, 'slope' => 0.01], $candles, 1, 101);
        $this->assertSame(4, $result['contacts']);
        $this->assertTrue($result['spacing_valid']);
    }
}
