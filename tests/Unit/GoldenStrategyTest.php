<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\GoldenStrategy;
use App\Services\ThreeTrendLines\OrderTradeZones;
use PHPUnit\Framework\TestCase;

class GoldenStrategyTest extends TestCase
{
    public function test_trade_zone_uses_order_zone_consumption_without_old_levels(): void
    {
        $shape = ['id' => 1, 'shape_type' => 'trade_zone', 'start_time' => 60, 'end_time' => 600,
            'start_price' => 110, 'end_price' => 90, 'auto_extend' => true,
            'stop_loss_price' => 109, 'take_profit_price' => 111, 'manual_entry_one' => 108];
        $context = ['timeframe' => '1m', 'now' => 240, 'shapes' => [$shape], 'candles' => [
            ['time' => 60, 'open' => 120, 'high' => 121, 'low' => 105, 'close' => 108],
            ['time' => 120, 'open' => 108, 'high' => 115, 'low' => 107, 'close' => 112],
        ], 'expirations' => [1 => (object) ['direction' => 'buy', 'stopped' => true, 'expired_at' => 60, 'deletable_at' => 600]]];

        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertSame((new OrderTradeZones())->evaluate($context), $result['order_trade_zones']);
        $this->assertEquals(105, $result['zones'][0]['remaining_upper']);
        $this->assertFalse($result['zones'][0]['expired']);
        $this->assertArrayNotHasKey('entries', $result['zones'][0]);
        $this->assertArrayNotHasKey('stop_loss', $result['zones'][0]);
        $this->assertArrayNotHasKey('take_profit', $result['zones'][0]);
        $this->assertSame(['buy' => 0, 'sell' => 0], $result['scores']);
        $this->assertNull($result['signal']);
    }

    public function test_missing_candles_do_not_prevent_zone_analysis(): void
    {
        $result = (new GoldenStrategy())->evaluate(['candles' => [], 'shapes' => [[
            'id' => 2, 'shape_type' => 'trade_zone', 'start_time' => 60, 'end_time' => 120,
            'start_price' => 110, 'end_price' => 90, 'auto_extend' => false,
        ]]]);
        $this->assertCount(1, $result['zones']);
        $this->assertFalse($result['zones'][0]['in_analysis_range']);
        $this->assertNull($result['latest_candle_time']);
    }
}
