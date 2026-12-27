<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\TradeZoneNesting;
use PHPUnit\Framework\TestCase;

class TradeZoneNestingTest extends TestCase
{
    private function zone(int $start, int $end, float $lower, float $upper, bool $extend = false): array
    {
        return ['start_time' => $start, 'end_time' => $end, 'start_price' => $lower, 'end_price' => $upper, 'auto_extend' => $extend];
    }

    public function test_siblings_are_allowed_but_a_third_nesting_level_is_not(): void
    {
        $guard = new TradeZoneNesting();
        $outer = $this->zone(10, 100, 10, 100);
        $first = $this->zone(20, 80, 20, 40);
        $second = $this->zone(20, 80, 50, 80);
        $this->assertTrue($guard->valid($first, [$outer]));
        $this->assertTrue($guard->valid($second, [$outer, $first]));
        $this->assertFalse($guard->valid($this->zone(30, 60, 25, 35), [$outer, $first]));
        $this->assertFalse($guard->valid($this->zone(1, 110, 1, 110), [$outer, $first]));
    }

    public function test_partial_overlap_touch_and_identical_zones_are_rejected(): void
    {
        $guard = new TradeZoneNesting();
        $zone = $this->zone(10, 100, 10, 50);
        $this->assertFalse($guard->valid($this->zone(20, 80, 40, 60), [$zone]));
        $this->assertFalse($guard->valid($this->zone(20, 80, 50, 60), [$zone]));
        $this->assertFalse($guard->valid($zone, [$zone]));
        $this->assertTrue($guard->valid($this->zone(101, 120, 10, 50), [$zone]));
        $this->assertFalse($guard->valid($this->zone(101, 120, 40, 60), [$this->zone(10, 100, 10, 50, true)]));
    }
}
