<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\ZonePositionNetting;
use PHPUnit\Framework\TestCase;

class ZonePositionNettingTest extends TestCase
{
    public function test_net_changes_when_the_opposite_position_closes(): void
    {
        $netting = new ZonePositionNetting();
        $buy = ['symbol' => 'ETHUSDT', 'side' => 'buy', 'quantity' => 1];
        $sell = ['symbol' => 'ETHUSDT', 'side' => 'sell', 'quantity' => 0.5];

        $open = $netting->calculate([$buy, $sell]);
        $this->assertSame('buy', $open['ETHUSDT']['side']);
        $this->assertEqualsWithDelta(0.5, $open['ETHUSDT']['quantity'], 0.00000001);

        $closed = $netting->calculate([$buy]);
        $this->assertSame('buy', $closed['ETHUSDT']['side']);
        $this->assertEqualsWithDelta(1, $closed['ETHUSDT']['quantity'], 0.00000001);
    }
}
