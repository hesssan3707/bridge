<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\ZoneEntryConfiguration;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ZoneEntryConfigurationTest extends TestCase
{
    public function test_partial_volume_is_preserved(): void
    {
        $entries = (new ZoneEntryConfiguration())->validate([['price' => 95, 'volume' => 25], ['price' => 100, 'volume' => 25]], 90, 110, 5, 20);
        $this->assertSame(50.0, array_sum(array_column($entries, 'volume')));
    }

    public function test_rounding_at_zone_edges_is_normalized(): void
    {
        $entries = (new ZoneEntryConfiguration())->validate([['price' => 110.00000000001, 'volume' => 100]], 90, 110, 5, 20);
        $this->assertSame(110.0, $entries[0]['price']);
    }

    public function test_at_least_one_entry_is_required(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ZoneEntryConfiguration())->validate([], 90, 110, 5, 20);
    }

    public function test_total_volume_cannot_exceed_one_hundred(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ZoneEntryConfiguration())->validate([['price' => 95, 'volume' => 60], ['price' => 100, 'volume' => 41]], 90, 110, 5, 20);
    }

    public function test_risk_cannot_exceed_remaining_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ZoneEntryConfiguration())->validate([['price' => 100, 'volume' => 50]], 90, 110, 11, 10);
    }

    public function test_entry_must_remain_inside_zone(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ZoneEntryConfiguration())->validate([['price' => 111, 'volume' => 50]], 90, 110, 5, 10);
    }
}
