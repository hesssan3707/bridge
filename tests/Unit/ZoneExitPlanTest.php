<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\ZoneExitPlan;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ZoneExitPlanTest extends TestCase
{
    public function test_exit_quantities_are_kept_per_zone_and_stop_uses_nearest_entry(): void
    {
        $result = (new ZoneExitPlan())->calculate([
            ['zone_id' => 1, 'open_quantity' => 1, 'entry_price' => 2000, 'take_profit' => 2100, 'stop_loss' => 1800],
            ['zone_id' => 2, 'open_quantity' => 0.5, 'entry_price' => 2000, 'take_profit' => 2200, 'stop_loss' => 1900],
        ]);

        $this->assertSame(1.0, $result['take_profits'][0]['quantity']);
        $this->assertSame(0.5, $result['take_profits'][1]['quantity']);
        $this->assertSame(['price' => 1900.0, 'quantity' => 1.5], $result['stop_loss']);
    }

    public function test_closed_zones_do_not_contribute_to_exits(): void
    {
        $result = (new ZoneExitPlan())->calculate([
            ['zone_id' => 1, 'open_quantity' => 0, 'entry_price' => 2000, 'take_profit' => 2100, 'stop_loss' => 1800],
        ]);

        $this->assertSame([], $result['take_profits']);
        $this->assertNull($result['stop_loss']);
    }

    public function test_negative_open_quantity_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ZoneExitPlan())->calculate([
            ['zone_id' => 1, 'open_quantity' => -1, 'entry_price' => 2000, 'take_profit' => 2100, 'stop_loss' => 1800],
        ]);
    }
}
