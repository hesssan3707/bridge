<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\ZoneRiskBudget;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ZoneRiskBudgetTest extends TestCase
{
    public function test_risk_is_reserved_from_the_remaining_balance(): void
    {
        $result = (new ZoneRiskBudget())->calculate(1000, [10, 10]);

        $this->assertEqualsWithDelta(100, $result['reservations'][0], 0.000001);
        $this->assertEqualsWithDelta(90, $result['reservations'][1], 0.000001);
        $this->assertEqualsWithDelta(810, $result['remaining_balance'], 0.000001);
        $this->assertEqualsWithDelta(10, $result['max_next_risk_percent'], 0.000001);
    }

    public function test_default_risk_limits_the_next_zone(): void
    {
        $result = (new ZoneRiskBudget())->calculate(1000, [10], 5);

        $this->assertEqualsWithDelta(5, $result['max_next_risk_percent'], 0.000001);
    }

    public function test_rejects_directional_risk_above_thirty_percent(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ZoneRiskBudget())->calculate(1000, [20, 10.1]);
    }
}
