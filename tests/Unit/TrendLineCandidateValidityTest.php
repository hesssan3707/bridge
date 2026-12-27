<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\TrendLineValidity;
use PHPUnit\Framework\TestCase;

class TrendLineCandidateValidityTest extends TestCase
{
    public function test_exact_ten_percent_is_a_new_contact_in_both_directions(): void
    {
        foreach ([1, -1] as $orientation) {
            $line = ['start' => 1, 'end' => 101, 'price' => $orientation > 0 ? 100 : 200, 'slope' => $orientation > 0 ? -0.1 : 0.1];
            $candles = [];
            foreach ([[1, 100, 99], [6, 98, 90], [10, 99.1, 90], [11, 99, 90], [21, 98, 90]] as [$time, $high, $low]) {
                $candles[] = ['time' => $time, 'high' => $orientation > 0 ? $high : 300 - $low, 'low' => $orientation > 0 ? $low : 300 - $high];
            }
            $result = (new TrendLineValidity())->evaluate($line, $candles, 1, 200);
            $this->assertSame([1, 11, 21], array_column($result['contact_points'], 'time'));
            $this->assertTrue($result['valid']);
        }
    }

    public function test_candle_entirely_on_wrong_side_invalidates_the_line(): void
    {
        $line = ['start' => 1, 'end' => 101, 'price' => 100, 'slope' => -0.1];
        $candles = [['time' => 1, 'high' => 100, 'low' => 99], ['time' => 8, 'high' => 102, 'low' => 100]];
        $result = (new TrendLineValidity())->evaluate($line, $candles, 1, 200);
        $this->assertFalse($result['valid']);
        $this->assertSame(8, $result['stopped_at']);
        $this->assertSame([1], array_column($result['contact_points'], 'time'));
    }

    public function test_closer_extreme_replaces_candidate_at_five_percent_but_not_in_the_gap(): void
    {
        foreach ([1, -1] as $orientation) {
            $line = ['start' => 1, 'end' => 101, 'price' => $orientation > 0 ? 100 : 200, 'slope' => $orientation > 0 ? -0.1 : 0.1];
            $candles = [];
            foreach ([[1, 99, 90], [6, 99.25, 90], [12, 98.9, 90], [16, 98.5, 90]] as [$time, $high, $low]) {
                $candles[] = ['time' => $time, 'high' => $orientation > 0 ? $high : 300 - $low, 'low' => $orientation > 0 ? $low : 300 - $high];
            }
            $result = (new TrendLineValidity())->evaluate($line, $candles, 1, 200);
            $this->assertSame([6, 16], array_column($result['contact_points'], 'time'));
        }
    }

    public function test_equal_distance_replaces_candidate_but_farther_extreme_does_not(): void
    {
        foreach ([1, -1] as $orientation) {
            $line = ['start' => 1, 'end' => 101, 'price' => $orientation > 0 ? 100 : 200, 'slope' => $orientation > 0 ? -0.5 : 0.5];
            $candles = [];
            foreach ([[1, 99, 90], [2, 100.5, 90], [3, 101, 90]] as [$time, $high, $low]) {
                $candles[] = ['time' => $time, 'high' => $orientation > 0 ? $high : 300 - $low, 'low' => $orientation > 0 ? $low : 300 - $high];
            }
            $result = (new TrendLineValidity())->evaluate($line, $candles, 1, 200);
            $this->assertSame([2], array_column($result['contact_points'], 'time'));
        }
    }

    public function test_hourly_line_uses_nearby_higher_wick_as_first_candidate(): void
    {
        $line = ['start' => 1797663600, 'end' => 1797991200, 'price' => 1588.8585925127, 'slope' => -3.614275203418772e-5];
        $candles = [
            ['time' => 1797663600, 'high' => 1581.50, 'low' => 1563.82],
            ['time' => 1797667200, 'high' => 1590.00, 'low' => 1558.95],
            ['time' => 1797699600, 'high' => 1565.80, 'low' => 1530.98],
            ['time' => 1797771600, 'high' => 1582.45, 'low' => 1554.22],
        ];
        $result = (new TrendLineValidity())->evaluate($line, $candles, 3600, 1797780000);
        $this->assertSame(1797667200, $result['first_contact']);
        $this->assertTrue($result['contact_points'][0]['valid']);
    }

    public function test_wrong_side_requires_entire_candle_to_exceed_seven_percent_tolerance(): void
    {
        foreach ([1, -1] as $orientation) {
            $line = ['start' => 1, 'end' => 101, 'price' => $orientation > 0 ? 100 : 200, 'slope' => $orientation > 0 ? -0.1 : 0.1];
            $candles = [];
            foreach ([[1, 100, 90], [8, 99.3, 90], [15, 98.6, 90], [22, 99, 98.502]] as [$time, $high, $low]) {
                $candles[] = ['time' => $time, 'high' => $orientation > 0 ? $high : 300 - $low, 'low' => $orientation > 0 ? $low : 300 - $high];
            }
            $validity = new TrendLineValidity();
            $within = $validity->evaluate($line, $candles, 1, 200);
            $this->assertNull($within['stopped_at']);
            $this->assertTrue($within['valid']);
            $candles[3] = ['time' => 22, 'high' => $orientation > 0 ? 100 : 201.4, 'low' => $orientation > 0 ? 98.6 : 200];
            $open = $validity->evaluate($line, $candles, 1, 22);
            $this->assertNull($open['stopped_at']);
            $broken = $validity->evaluate($line, $candles, 1, 23);
            $this->assertSame(22, $broken['stopped_at']);
            $this->assertFalse($broken['valid']);
        }
    }

    public function test_extended_line_is_checked_after_drawn_endpoint(): void
    {
        $line = ['start' => 1, 'end' => 20, 'price' => 100, 'slope' => -0.1];
        $candles = [['time' => 1, 'high' => 100, 'low' => 90], ['time' => 8, 'high' => 99.3, 'low' => 90], ['time' => 25, 'high' => 100, 'low' => 99]];
        $result = (new TrendLineValidity())->evaluate($line, $candles, 1, 30);
        $this->assertSame(25, $result['stopped_at']);
        $this->assertFalse($result['valid']);
    }

    public function test_preceding_candle_can_invalidate_the_first_contact(): void
    {
        $line = ['start' => 10, 'end' => 110, 'price' => 100, 'slope' => -0.1];
        $candles = [
            ['time' => 5, 'high' => 101, 'low' => 99],
            ['time' => 10, 'high' => 100, 'low' => 99],
            ['time' => 15, 'high' => 98, 'low' => 90],
            ['time' => 20, 'high' => 99, 'low' => 90],
            ['time' => 30, 'high' => 98, 'low' => 90],
        ];
        $result = (new TrendLineValidity())->evaluate($line, $candles, 1, 200);
        $this->assertFalse($result['contact_points'][0]['valid']);
        $this->assertFalse($result['valid']);
        $this->assertTrue($result['has_invalid_contacts']);
    }

    public function test_invalid_candidate_without_real_contact_does_not_invalidate_line(): void
    {
        foreach ([1, -1] as $orientation) {
            $line = ['start' => 1, 'end' => 101, 'price' => $orientation > 0 ? 100 : 200, 'slope' => $orientation > 0 ? -0.1 : 0.1];
            $candles = [];
            foreach ([[1, 99, 98], [6, 98, 90], [11, 99, 90], [21, 98, 90]] as [$time, $high, $low]) {
                $candles[] = ['time' => $time, 'high' => $orientation > 0 ? $high : 300 - $low, 'low' => $orientation > 0 ? $low : 300 - $high];
            }
            $result = (new TrendLineValidity())->evaluate($line, $candles, 1, 200);
            $this->assertTrue($result['valid']);
            $this->assertSame([1, 11, 21], array_column($result['contact_points'], 'time'));
            $this->assertFalse($result['contact_points'][0]['valid']);
            $this->assertFalse($result['contact_points'][0]['actual_contact']);
            $this->assertEmpty($result['has_invalid_contacts'] ?? false);
            $this->assertSame(2, $result['contacts']);
        }
    }

    public function test_invalid_candidate_with_real_contact_invalidates_line(): void
    {
        foreach ([1, -1] as $orientation) {
            $line = ['start' => 1, 'end' => 101, 'price' => $orientation > 0 ? 100 : 200, 'slope' => $orientation > 0 ? -0.1 : 0.1];
            $candles = [];
            foreach ([[1, 102, 99], [6, 96, 90], [11, 99, 90], [21, 98, 90]] as [$time, $high, $low]) {
                $candles[] = ['time' => $time, 'high' => $orientation > 0 ? $high : 300 - $low, 'low' => $orientation > 0 ? $low : 300 - $high];
            }
            $result = (new TrendLineValidity())->evaluate($line, $candles, 1, 200);
            $this->assertFalse($result['valid']);
            $this->assertSame([1, 11, 21], array_column($result['contact_points'], 'time'));
            $this->assertFalse($result['contact_points'][0]['valid']);
            $this->assertTrue($result['contact_points'][0]['actual_contact']);
        }
    }
}
