<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\ZoneEntryLimits;
use PHPUnit\Framework\TestCase;

class ZoneEntryLimitsTest extends TestCase
{
    public function test_limits_follow_existing_height_rules(): void
    {
        $limits = new ZoneEntryLimits();
        $this->assertSame(1, $limits->maximum($limits->mode(100, 100.2, 1)));
        $this->assertSame(4, $limits->maximum($limits->mode(100, 105, 1)));
        $this->assertSame(2, $limits->maximum($limits->mode(100, 111, 1)));
        $this->assertSame(1, $limits->maximum($limits->mode(100, 105, null)));
    }

    public function test_defaults_follow_height_mode_and_direction(): void
    {
        $limits = new ZoneEntryLimits();
        $this->assertEquals([['price' => 100.1, 'volume' => 100]], $limits->defaults(100, 100.2, 'single', 'buy'));
        $this->assertEquals([110, 105, 100], array_column($limits->defaults(100, 110, 'three', 'buy'), 'price'));
        $this->assertEquals([100, 105, 110], array_column($limits->defaults(100, 110, 'three', 'sell'), 'price'));
        $this->assertEquals([50, 50], array_column($limits->defaults(100, 112, 'manual', 'buy'), 'volume'));
    }
}
