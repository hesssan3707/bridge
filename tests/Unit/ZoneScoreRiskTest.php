<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\ZoneScoreRisk;
use PHPUnit\Framework\TestCase;

class ZoneScoreRiskTest extends TestCase
{
    public function test_score_adjusts_risk_and_preserves_directional_cap(): void
    {
        $risk = new ZoneScoreRisk();
        $this->assertEquals(0, $risk->effective(10, 0, 30));
        $this->assertEquals(2, $risk->effective(10, 1, 30));
        $this->assertEquals(8, $risk->effective(10, 4, 30));
        $this->assertEquals(10, $risk->effective(10, 5, 30));
        $this->assertEquals(11, $risk->effective(10, 6, 30));
        $this->assertEquals(10.5, $risk->effective(10, 6, 10.5));
    }
}
