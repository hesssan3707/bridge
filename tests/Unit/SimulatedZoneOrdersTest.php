<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\SimulatedZoneOrders;
use PHPUnit\Framework\TestCase;

class SimulatedZoneOrdersTest extends TestCase
{
    public function test_fees_apply_to_entry_and_profit_target(): void
    {
        $zone = ['side' => 'buy', 'status' => 'open', 'stop_loss' => 80, 'take_profit' => 120, 'maker_fee' => 0.002, 'taker_fee' => 0.006,
            'entries' => [['price' => 100, 'quantity' => 2, 'status' => 'pending']]];
        $engine = new SimulatedZoneOrders();
        $filled = $engine->advanceCandle($zone, ['low' => 95, 'high' => 110]);
        $closed = $engine->advanceCandle($filled, ['low' => 100, 'high' => 125]);
        $this->assertEqualsWithDelta(0.4, $filled['entry_fees_paid'], 0.000001);
        $this->assertEqualsWithDelta(0.48, $closed['exit_fee'], 0.000001);
        $this->assertEqualsWithDelta(39.12, $closed['realized_profit'], 0.000001);
    }

    public function test_crossing_fills_entries_then_closes_at_stop(): void
    {
        $zone = [
            'side' => 'buy', 'status' => 'open', 'stop_loss' => 80, 'take_profit' => 120,
            'entries' => [
                ['price' => 100, 'quantity' => 2, 'status' => 'pending'],
                ['price' => 90, 'quantity' => 1, 'status' => 'pending'],
            ],
        ];
        $result = (new SimulatedZoneOrders())->advance($zone, 110, 75);

        $this->assertSame('closed', $result['status']);
        $this->assertSame('stop_loss', $result['close_reason']);
        $this->assertEqualsWithDelta(-50, $result['realized_profit'], 0.000001);
    }

    public function test_market_close_cancels_pending_entries(): void
    {
        $zone = [
            'side' => 'sell', 'status' => 'open', 'entries' => [
                ['price' => 100, 'quantity' => 2, 'status' => 'filled'],
                ['price' => 110, 'quantity' => 1, 'status' => 'pending'],
            ],
        ];
        $result = (new SimulatedZoneOrders())->close($zone, 95);

        $this->assertSame('cancelled', $result['entries'][1]['status']);
        $this->assertEqualsWithDelta(10, $result['realized_profit'], 0.000001);
    }

    public function test_buy_limit_is_not_filled_by_an_upward_crossing(): void
    {
        $zone = [
            'side' => 'buy', 'status' => 'open', 'stop_loss' => 80, 'take_profit' => 120,
            'entries' => [['price' => 100, 'quantity' => 1, 'status' => 'pending']],
        ];

        $result = (new SimulatedZoneOrders())->advance($zone, 90, 105);

        $this->assertSame('pending', $result['entries'][0]['status']);
    }

    public function test_candle_fills_entries_and_gives_stop_priority_over_target(): void
    {
        $zone = ['side' => 'buy', 'status' => 'open', 'stop_loss' => 80, 'take_profit' => 120,
            'entries' => [['price' => 100, 'quantity' => 2, 'status' => 'pending'], ['price' => 90, 'quantity' => 1, 'status' => 'pending']]];
        $result = (new SimulatedZoneOrders())->advanceCandle($zone, ['low' => 75, 'high' => 125]);
        $this->assertSame('stop_loss', $result['close_reason']);
        $this->assertEquals(-50, $result['realized_profit']);
    }

    public function test_same_candle_entry_and_target_does_not_assume_profit(): void
    {
        $zone = ['side' => 'sell', 'status' => 'open', 'stop_loss' => 120, 'take_profit' => 80,
            'entries' => [['price' => 100, 'quantity' => 1, 'status' => 'pending']]];
        $result = (new SimulatedZoneOrders())->advanceCandle($zone, ['low' => 75, 'high' => 105]);
        $this->assertSame('open', $result['status']);
        $this->assertSame('filled', $result['entries'][0]['status']);
    }

    public function test_existing_position_closes_at_target_before_ambiguous_new_fill(): void
    {
        $zone = ['side' => 'buy', 'status' => 'open', 'stop_loss' => 80, 'take_profit' => 120,
            'entries' => [['price' => 100, 'quantity' => 1, 'status' => 'filled'], ['price' => 90, 'quantity' => 1, 'status' => 'pending']]];
        $result = (new SimulatedZoneOrders())->advanceCandle($zone, ['low' => 85, 'high' => 125]);
        $this->assertSame('take_profit', $result['close_reason']);
        $this->assertSame('cancelled', $result['entries'][1]['status']);
        $this->assertEquals(20, $result['realized_profit']);
    }
}
