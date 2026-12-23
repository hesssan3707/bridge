<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\ZoneOrderSizing;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ZoneOrderSizingTest extends TestCase
{
    public function test_partial_allocation_does_not_redistribute_unused_volume(): void
    {
        $result = (new ZoneOrderSizing())->calculateAllocated([
            ['price' => 100, 'volume' => 25],
            ['price' => 100, 'volume' => 25],
        ], 80, 120, 1000, 10);

        $this->assertEqualsWithDelta(2.5, $result['quantity'], 0.000001);
        $this->assertEqualsWithDelta(1.25, $result['entries'][0]['quantity'], 0.000001);
        $this->assertEqualsWithDelta(1.25, $result['entries'][1]['quantity'], 0.000001);
    }

    public function test_allocation_cannot_exceed_one_hundred_percent(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ZoneOrderSizing())->calculateAllocated([['price' => 100, 'volume' => 101]], 80, 120, 1000, 10);
    }

    public function test_weighted_entries_use_the_zone_risk_budget(): void
    {
        $result = (new ZoneOrderSizing())->calculate([
            ['price' => 110, 'volume' => 1],
            ['price' => 100, 'volume' => 2],
            ['price' => 90, 'volume' => 1],
        ], 80, 120, 1000, 10);

        $this->assertSame('buy', $result['side']);
        $this->assertEqualsWithDelta(100, $result['average_entry'], 0.000001);
        $this->assertEqualsWithDelta(5, $result['quantity'], 0.000001);
        $this->assertEqualsWithDelta(1.25, $result['entries'][0]['quantity'], 0.000001);
        $this->assertEqualsWithDelta(2.5, $result['entries'][1]['quantity'], 0.000001);
    }

    public function test_zero_balance_never_uses_a_default_balance(): void
    {
        $result = (new ZoneOrderSizing())->calculate([['price' => 100, 'volume' => 4]], 110, 90, 0, 10);

        $this->assertSame('sell', $result['side']);
        $this->assertEquals(0, $result['quantity']);
    }

    public function test_rejects_levels_closer_than_the_minimum(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ZoneOrderSizing())->calculate([['price' => 100, 'volume' => 4]], 99.9, 110, 1000, 10);
    }

    public function test_allocated_simulation_supports_narrow_zones(): void
    {
        $result = (new ZoneOrderSizing())->calculateAllocated([['price' => 100, 'volume' => 100]], 99.9, 100.1, 1000, 10);
        $this->assertEqualsWithDelta(1000, $result['quantity'], 0.000001);
    }
}
