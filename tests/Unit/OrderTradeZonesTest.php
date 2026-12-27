<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\OrderTradeZones;
use App\Services\ThreeTrendLines\OrderScore;
use PHPUnit\Framework\TestCase;

class OrderTradeZonesTest extends TestCase
{
    public function test_only_unreached_portion_of_buy_and_sell_zones_scores(): void
    {
        $shape = ['id' => 1, 'shape_type' => 'trade_zone', 'start_price' => 90, 'end_price' => 110, 'start_time' => 10, 'end_time' => 500];
        $service = new OrderTradeZones();
        $score = new OrderScore();
        $order = ['side' => 'buy', 'entry' => 100, 'stop_loss' => 80, 'take_profit' => 120, 'start_time' => 20];
        $buy = $service->evaluate(['shapes' => [$shape], 'candles' => [['time' => 10, 'open' => 120, 'high' => 121, 'low' => 105, 'close' => 108]]])[0];
        $this->assertSame(105.0, $buy['remaining_upper']);
        $this->assertEquals(6, $score->evaluate($order, [$buy], [], [], 20, [])['score']);
        $order['entry'] = 105;
        $this->assertEquals(1, $score->evaluate($order, [$buy], [], [], 20, [])['score']);
        $sell = $service->evaluate(['shapes' => [$shape], 'candles' => [['time' => 10, 'open' => 80, 'high' => 95, 'low' => 79, 'close' => 92]]])[0];
        $this->assertSame(95.0, $sell['remaining_lower']);
        $order = ['side' => 'sell', 'entry' => 100, 'stop_loss' => 120, 'take_profit' => 80, 'start_time' => 20];
        $this->assertEquals(6, $score->evaluate($order, [$sell], [], [], 20, [])['score']);
        $order['entry'] = 95;
        $this->assertEquals(1, $score->evaluate($order, [$sell], [], [], 20, [])['score']);
    }

    public function test_legacy_exit_does_not_override_incomplete_history(): void
    {
        $shape = ['id' => 1, 'shape_type' => 'trade_zone', 'start_price' => 90, 'end_price' => 110, 'start_time' => 10, 'end_time' => 500];
        $saved = (object) ['geometry_hash' => OrderTradeZones::geometryHash($shape), 'direction' => 'buy', 'exited_at' => 20];
        $candles = [['time' => 100, 'open' => 120, 'high' => 121, 'low' => 115, 'close' => 120]];
        $service = new OrderTradeZones();
        $context = ['shapes' => [$shape], 'candles' => $candles, 'order_zone_exits' => [1 => $saved]];
        $zone = $service->evaluate($context)[0];
        $this->assertFalse($zone['exited']);
        $this->assertTrue($zone['history_incomplete']);
        $context['shapes'][0]['end_price'] = 112;
        $zone = $service->evaluate($context)[0];
        $this->assertFalse($zone['exited']);
        $this->assertTrue($zone['history_incomplete']);
        $order = ['side' => 'buy', 'entry' => 100, 'stop_loss' => 90, 'take_profit' => 120];
        $this->assertEquals(1, (new OrderScore())->evaluate($order, [$zone], [], [], 100, [])['score']);
    }

    public function test_unclosed_candle_does_not_consume_zone(): void
    {
        $shape = ['id' => 1, 'shape_type' => 'trade_zone', 'start_price' => 90, 'end_price' => 110, 'start_time' => 60, 'end_time' => 500];
        $candles = [
            ['time' => 60, 'open' => 120, 'high' => 121, 'low' => 105, 'close' => 108],
            ['time' => 120, 'open' => 108, 'high' => 115, 'low' => 107, 'close' => 112],
        ];
        $context = ['shapes' => [$shape], 'candles' => $candles, 'timeframe' => '1m', 'now' => 150];
        $this->assertFalse((new OrderTradeZones())->evaluate($context)[0]['exited']);
        $context['now'] = 180;
        $this->assertFalse((new OrderTradeZones())->evaluate($context)[0]['exited']);
        $this->assertSame(105.0, (new OrderTradeZones())->evaluate($context)[0]['remaining_upper']);
    }

    public function test_zone_score_does_not_depend_on_legacy_levels_or_exit(): void
    {
        $shape = ['id' => 1, 'shape_type' => 'trade_zone', 'start_price' => 90, 'end_price' => 110,
            'start_time' => 10, 'end_time' => 500, 'stop_loss_price' => 105, 'take_profit_price' => 106];
        $candles = [['time' => 10, 'open' => 120, 'high' => 121, 'low' => 105, 'close' => 108]];
        $service = new OrderTradeZones();
        $zone = $service->evaluate(['shapes' => [$shape], 'candles' => $candles])[0];
        $this->assertSame('buy', $zone['direction']);
        $this->assertFalse($zone['exited']);
        $order = ['side' => 'buy', 'entry' => 100, 'stop_loss' => 90, 'take_profit' => 120];
        $this->assertEquals(6, (new OrderScore())->evaluate($order, [$zone], [], [], 20, [])['score']);
        $order['entry'] = 115;
        $order['stop_loss'] = 105;
        $order['take_profit'] = 125;
        $this->assertEquals(1, (new OrderScore())->evaluate($order, [$zone], [], [], 20, [])['score']);
        $candles[] = ['time' => 20, 'open' => 108, 'high' => 115, 'low' => 107, 'close' => 112];
        $candles[] = ['time' => 30, 'open' => 112, 'high' => 113, 'low' => 105, 'close' => 108];
        $zone = $service->evaluate(['shapes' => [$shape], 'candles' => $candles])[0];
        $this->assertFalse($zone['exited']);
        $order['entry'] = 100;
        $order['stop_loss'] = 90;
        $this->assertEquals(6, (new OrderScore())->evaluate($order, [$zone], [], [], 30, [])['score']);
    }

    public function test_candle_scoring_uses_zone_before_that_candle_and_replays_later_consumption(): void
    {
        $shape = ['id' => 1, 'shape_type' => 'trade_zone', 'start_price' => 90, 'end_price' => 110, 'start_time' => 10, 'end_time' => 500];
        $candles = [
            ['time' => 10, 'open' => 120, 'high' => 121, 'low' => 105, 'close' => 108],
            ['time' => 20, 'open' => 108, 'high' => 109, 'low' => 100, 'close' => 103],
        ];
        $service = new OrderTradeZones();
        $zones = $service->evaluate(['shapes' => [$shape], 'candles' => $candles]);
        $order = ['side' => 'buy', 'entry' => 100, 'stop_loss' => 90, 'take_profit' => 120, 'start_time' => 20];
        $score = new OrderScore();
        $this->assertEquals(6, $score->evaluate($order, $service->beforeCandle($zones, 20), [], [], 20, [])['score']);
        $this->assertEquals(1, $score->evaluate($order, $service->beforeCandle($zones, 30), [], [], 30, [])['score']);
        $this->assertEquals(1, $score->evaluate($order, $zones, [], [], 30, [])['score']);
    }
}
