<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\GoldenStrategy;
use PHPUnit\Framework\TestCase;

class GoldenStrategyTest extends TestCase
{
    public function test_configured_entries_replace_automatic_entries(): void
    {
        $context = $this->context([
            ['time' => 10, 'open' => 120, 'high' => 121, 'low' => 105, 'close' => 110],
        ]);
        $context['shapes'][0]['configured_entries'] = [
            ['price' => 108, 'volume' => 30],
            ['price' => 95, 'volume' => 20],
        ];
        $context['shapes'][0]['risk_percent'] = 5;
        $zone = (new GoldenStrategy())->evaluate($context)['zones'][0];

        $this->assertSame('configured', $zone['entry_mode']);
        $this->assertEquals([['price' => 108, 'volume' => 1.2, 'reached' => true], ['price' => 95, 'volume' => 0.8, 'reached' => false]], $zone['entries']);
        $this->assertSame(5, $zone['risk_percent']);
    }

    public function test_entry_modes_use_zone_height_and_candles_before_first_touch(): void
    {
        $service = new GoldenStrategy();
        $candles = [];
        for ($index = 0; $index < 10; $index++) {
            $candles[] = ['time' => $index, 'open' => 112, 'high' => 113, 'low' => 111, 'close' => 112];
        }
        $candles[] = ['time' => 10, 'open' => 112, 'high' => 112, 'low' => 110, 'close' => 111];
        $context = $this->context($candles);
        $result = $service->evaluate($context);
        $this->assertSame('three', $result['zones'][0]['entry_mode']);
        $this->assertSame(4, $result['zones'][0]['max_entries']);
        $this->assertEquals(2, $result['zones'][0]['average_candle_height']);
        $context['shapes'][0]['start_price'] = 111;
        $result = $service->evaluate($context);
        $this->assertSame('manual', $result['zones'][0]['entry_mode']);
        $this->assertSame(2, $result['zones'][0]['max_entries']);
        $this->assertCount(2, $result['zones'][0]['entries']);
        $defaultEntries = $result['zones'][0]['entries'];
        $context['shapes'][0]['manual_entry_one'] = 105;
        $this->assertEquals($defaultEntries, $service->evaluate($context)['zones'][0]['entries']);
        $context['shapes'][0]['start_price'] = 90.18;
        $result = $service->evaluate($context);
        $this->assertSame('single', $result['zones'][0]['entry_mode']);
        $this->assertSame(1, $result['zones'][0]['max_entries']);
    }

    public function test_only_candles_at_or_after_zone_start_count_as_touches(): void
    {
        $context = $this->context([
            ['time' => 5, 'open' => 120, 'high' => 121, 'low' => 100, 'close' => 118],
            ['time' => 10, 'open' => 118, 'high' => 120, 'low' => 115, 'close' => 118],
        ]);
        $service = new GoldenStrategy();
        $this->assertFalse($service->evaluate($context)['zones'][0]['touched']);
        $context['candles'][] = ['time' => 20, 'open' => 118, 'high' => 119, 'low' => 110, 'close' => 118];
        $this->assertTrue($service->evaluate($context)['zones'][0]['touched']);
    }

    public function test_wick_touch_and_simulated_touch_are_remembered_after_price_returns(): void
    {
        $context = $this->context([
            ['time' => 10, 'open' => 120, 'high' => 121, 'low' => 110, 'close' => 118],
            ['time' => 20, 'open' => 118, 'high' => 119, 'low' => 115, 'close' => 118],
        ]);
        $service = new GoldenStrategy();
        $this->assertTrue($service->evaluate($context)['zones'][0]['touched']);
        $context['candles'][0]['low'] = 115;
        $this->assertFalse($service->evaluate($context)['zones'][0]['touched']);
        $context['simulation_price'] = 105;
        $this->assertTrue($service->evaluate($context)['zones'][0]['touched']);
        $context['simulation_price'] = 118;
        $context['simulation_touched_zone_ids'] = [1];
        $this->assertTrue($service->evaluate($context)['zones'][0]['touched']);
        unset($context['simulation_price']);
        $this->assertFalse($service->evaluate($context)['zones'][0]['touched']);
    }

    public function test_simulated_price_can_enter_a_zone_without_changing_real_candles(): void
    {
        $context = $this->context([['time' => 10, 'open' => 120, 'high' => 121, 'low' => 115, 'close' => 118]]);
        $service = new GoldenStrategy();
        $this->assertNull($service->evaluate($context)['signal']);
        $context['simulation_price'] = 105;
        $simulated = $service->evaluate($context);
        $this->assertSame('buy', $simulated['signal']);
        $this->assertSame(5, $simulated['scores']['buy']);
        unset($context['simulation_price']);
        $this->assertNull($service->evaluate($context)['signal']);
    }

    public function test_entry_from_above_and_stop_by_wick(): void
    {
        $result = (new GoldenStrategy())->evaluate($this->context([
            ['time' => 10, 'open' => 120, 'high' => 121, 'low' => 109, 'close' => 110],
            ['time' => 20, 'open' => 110, 'high' => 111, 'low' => 89, 'close' => 100],
        ]));

        $this->assertSame('buy', $result['zones'][0]['direction']);
        $this->assertEqualsWithDelta(90 - 20 / 3, $result['zones'][0]['stop_loss'], 0.00001);
        $this->assertFalse($result['zones'][0]['stopped']);
        $this->assertSame('buy', $result['signal']);
        $this->assertSame(5, $result['weight']);
        $this->assertEquals([['price' => 110, 'volume' => 1, 'reached' => true], ['price' => 100, 'volume' => 2, 'reached' => true], ['price' => 90, 'volume' => 1, 'reached' => true]], $result['zones'][0]['entries']);

        $context = $this->context([['time' => 10, 'open' => 120, 'high' => 121, 'low' => 80, 'close' => 100]]);
        $stopped = (new GoldenStrategy())->evaluate($context);
        $this->assertTrue($stopped['zones'][0]['stopped']);
        $this->assertNull($stopped['signal']);
    }

    public function test_entry_from_below_and_fixed_end(): void
    {
        $context = $this->context([
            ['time' => 10, 'open' => 80, 'high' => 91, 'low' => 79, 'close' => 89],
            ['time' => 30, 'open' => 90, 'high' => 120, 'low' => 89, 'close' => 115],
        ]);
        $context['shapes'][0]['auto_extend'] = false;
        $context['shapes'][0]['stop_loss_price'] = 110 + 20 / 3;
        $context['shapes'][0]['take_profit_price'] = 70;
        $result = (new GoldenStrategy())->evaluate($context);

        $this->assertNull($result['signal']);
        $this->assertSame('sell', $result['zones'][0]['direction']);
        $this->assertEquals([['price' => 90, 'volume' => 1, 'reached' => true], ['price' => 100, 'volume' => 2, 'reached' => false], ['price' => 110, 'volume' => 1, 'reached' => false]], $result['zones'][0]['entries']);
        $this->assertEqualsWithDelta(110 + 20 / 3, $result['zones'][0]['stop_loss'], 0.00001);
        $this->assertFalse($result['zones'][0]['stopped']);
        $context['shapes'][0]['auto_extend'] = true;
        $this->assertTrue((new GoldenStrategy())->evaluate($context)['zones'][0]['stopped']);
    }

    public function test_score_decreases_with_distance_and_zero_expires_zone(): void
    {
        $candles = [
            ['time' => 10, 'open' => 120, 'high' => 121, 'low' => 109, 'close' => 110],
            ['time' => 20, 'open' => 110, 'high' => 118, 'low' => 109, 'close' => 117],
            ['time' => 30, 'open' => 117, 'high' => 118, 'low' => 109, 'close' => 110],
        ];
        $result = (new GoldenStrategy())->evaluate($this->context($candles));
        $this->assertSame(3, $result['zones'][0]['score']);
        $this->assertSame(3, $result['weight']);
        $this->assertSame('buy', $result['signal']);

        $candles[] = ['time' => 40, 'open' => 110, 'high' => 130, 'low' => 109, 'close' => 129];
        $candles[] = ['time' => 50, 'open' => 129, 'high' => 130, 'low' => 109, 'close' => 110];
        $expired = (new GoldenStrategy())->evaluate($this->context($candles));
        $this->assertTrue($expired['zones'][0]['expired']);
        $this->assertSame(0, $expired['zones'][0]['score']);
        $this->assertNull($expired['signal']);
    }

    public function test_nested_and_partial_overlap_add_independent_scores(): void
    {
        $context = $this->context([['time' => 10, 'open' => 120, 'high' => 121, 'low' => 102, 'close' => 108]]);
        $context['shapes'][] = [
            'id' => 2, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 20,
            'start_price' => 109, 'end_price' => 100, 'auto_extend' => false,
            'stop_loss_price' => 95, 'take_profit_price' => 130,
        ];
        $context['shapes'][0]['auto_extend'] = false;
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertEquals(5, $result['zones'][0]['score']);
        $this->assertEquals(7.5, $result['zones'][1]['score']);
        $this->assertEquals(12.5, $result['scores']['buy']);

        $context['shapes'][1]['start_price'] = 115;
        $context['shapes'][1]['end_price'] = 105;
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertEquals(7.5, $result['zones'][1]['score']);
        $this->assertEquals(12.5, $result['scores']['buy']);
    }

    public function test_opposing_nested_zones_contribute_to_both_directions(): void
    {
        $context = $this->context([
            ['time' => 10, 'open' => 80, 'high' => 91, 'low' => 79, 'close' => 90],
            ['time' => 20, 'open' => 115, 'high' => 116, 'low' => 109, 'close' => 109],
        ]);
        $context['shapes'][0] = ['id' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 40, 'start_price' => 120, 'end_price' => 90, 'auto_extend' => false, 'stop_loss_price' => 130, 'take_profit_price' => 60];
        $context['shapes'][] = ['id' => 2, 'shape_type' => 'trade_zone', 'start_time' => 20, 'end_time' => 40, 'start_price' => 110, 'end_price' => 100, 'auto_extend' => false, 'stop_loss_price' => 95, 'take_profit_price' => 130];
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertEquals(['buy' => 7.5, 'sell' => 5], $result['scores']);
        $this->assertSame('buy', $result['signal']);
    }

    public function test_overlap_bonus_uses_height_not_area_or_duration(): void
    {
        $context = $this->context([['time' => 10, 'open' => 120, 'high' => 121, 'low' => 102, 'close' => 108]]);
        $context['shapes'][0]['auto_extend'] = false;
        $context['shapes'][0]['end_time'] = 20;
        $context['shapes'][] = ['id' => 2, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 100, 'start_price' => 109, 'end_price' => 100, 'auto_extend' => false, 'stop_loss_price' => 95, 'take_profit_price' => 130];
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertEquals(5, $result['zones'][0]['score']);
        $this->assertEquals(7.5, $result['zones'][1]['score']);

        $context['shapes'][1]['start_price'] = 115;
        $context['shapes'][1]['end_price'] = 105;
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertEquals(7.5, $result['zones'][1]['score']);
    }

    public function test_unentered_zone_has_no_signal(): void
    {
        $context = $this->context([['time' => 10, 'open' => 120, 'high' => 121, 'low' => 115, 'close' => 118]]);
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertSame('buy', $result['zones'][0]['preview_direction']);
        $this->assertNull($result['signal']);
        $this->assertFalse($result['zones'][0]['entries'][0]['reached']);
        $context['candles'][0] = ['time' => 10, 'open' => 140, 'high' => 141, 'low' => 135, 'close' => 138];
        $this->assertNull((new GoldenStrategy())->evaluate($context)['signal']);
        $context['candles'][0] = ['time' => 10, 'open' => 80, 'high' => 85, 'low' => 79, 'close' => 82];
        $context['shapes'][0]['stop_loss_price'] = 130;
        $context['shapes'][0]['take_profit_price'] = 70;
        $sell = (new GoldenStrategy())->evaluate($context);
        $this->assertSame('sell', $sell['zones'][0]['preview_direction']);
        $this->assertNull($sell['signal']);
    }

    public function test_between_opposing_zones_prefers_closest_trade_zone(): void
    {
        $context = $this->context([['time' => 10, 'open' => 140, 'high' => 141, 'low' => 139, 'close' => 140]]);
        $context['shapes'][0]['start_price'] = 110;
        $context['shapes'][0]['end_price'] = 100;
        $context['shapes'][0]['stop_loss_price'] = null;
        $context['shapes'][0]['take_profit_price'] = null;
        $context['shapes'][] = ['id' => 2, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 20,
            'start_price' => 190, 'end_price' => 180, 'auto_extend' => true, 'stop_loss_price' => null, 'take_profit_price' => null];
        $buy = (new GoldenStrategy())->evaluate($context);
        $this->assertNull($buy['signal']);
        $this->assertEquals(['buy' => 0, 'sell' => 0], $buy['scores']);
        $context['candles'][0] = ['time' => 10, 'open' => 150, 'high' => 151, 'low' => 149, 'close' => 150];
        $sell = (new GoldenStrategy())->evaluate($context);
        $this->assertNull($sell['signal']);
        $this->assertEquals(['buy' => 0, 'sell' => 0], $sell['scores']);
        $context['candles'][0] = ['time' => 10, 'open' => 145, 'high' => 146, 'low' => 144, 'close' => 145];
        $this->assertNull((new GoldenStrategy())->evaluate($context)['signal']);
    }

    public function test_first_zone_is_replaced_after_price_passes_it(): void
    {
        $context = $this->context([['time' => 10, 'open' => 80, 'high' => 81, 'low' => 79, 'close' => 80]]);
        $context['shapes'][0] = ['id' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 20,
            'start_price' => 110, 'end_price' => 100, 'auto_extend' => true, 'stop_loss_price' => 125, 'take_profit_price' => 80];
        $context['shapes'][] = ['id' => 2, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 20,
            'start_price' => 140, 'end_price' => 130, 'auto_extend' => true, 'stop_loss_price' => null, 'take_profit_price' => null];
        $first = (new GoldenStrategy())->evaluate($context);
        $this->assertEquals([0, 0], array_column($first['zones'], 'score'));
        $context['candles'][] = ['time' => 20, 'open' => 80, 'high' => 113, 'low' => 80, 'close' => 112];
        $second = (new GoldenStrategy())->evaluate($context);
        $this->assertFalse($second['zones'][0]['expired']);
        $this->assertEquals([0, 0], array_column($second['zones'], 'score'));

        $context['candles'] = [['time' => 10, 'open' => 160, 'high' => 161, 'low' => 159, 'close' => 160]];
        $context['shapes'][0]['stop_loss_price'] = null;
        $context['shapes'][0]['take_profit_price'] = null;
        $context['shapes'][1]['stop_loss_price'] = 115;
        $context['shapes'][1]['take_profit_price'] = 160;
        $first = (new GoldenStrategy())->evaluate($context);
        $this->assertEquals([0, 0], array_column($first['zones'], 'score'));
        $context['candles'][] = ['time' => 20, 'open' => 160, 'high' => 160, 'low' => 128, 'close' => 128];
        $second = (new GoldenStrategy())->evaluate($context);
        $this->assertFalse($second['zones'][1]['expired']);
        $this->assertEquals([0, 0], array_column($second['zones'], 'score'));
    }

    public function test_partial_overlap_selects_smaller_zone_before_price_reaches_overlap(): void
    {
        $context = $this->context([['time' => 10, 'open' => 150, 'high' => 151, 'low' => 149, 'close' => 150]]);
        $context['shapes'][0] = ['id' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 20,
            'start_price' => 130, 'end_price' => 100, 'auto_extend' => true, 'stop_loss_price' => null, 'take_profit_price' => null];
        $context['shapes'][] = ['id' => 2, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 20,
            'start_price' => 105, 'end_price' => 90, 'auto_extend' => true, 'stop_loss_price' => null, 'take_profit_price' => null];
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertEquals([0, 0], array_column($result['zones'], 'score'));
        $this->assertEquals(0, $result['scores']['buy']);
    }

    public function test_nested_unentered_zones_add_scores_for_both_directions(): void
    {
        foreach (['buy', 'sell'] as $direction) {
            $price = $direction === 'buy' ? 160 : 80;
            $context = $this->context([['time' => 10, 'open' => $price, 'high' => $price + 1, 'low' => $price - 1, 'close' => $price]]);
            $context['shapes'][0] = ['id' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 20,
                'start_price' => 140, 'end_price' => 100, 'auto_extend' => true, 'stop_loss_price' => null, 'take_profit_price' => null];
            $context['shapes'][] = ['id' => 2, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 20,
                'start_price' => 130, 'end_price' => 110, 'auto_extend' => true, 'stop_loss_price' => null, 'take_profit_price' => null];
            $result = (new GoldenStrategy())->evaluate($context);
            $this->assertNull($result['signal']);
            $this->assertEquals(0, $result['scores'][$direction]);
            $this->assertEquals([0, 0], array_column($result['zones'], 'score'));
        }
    }

    public function test_opposing_nested_zone_entries_are_independent(): void
    {
        foreach (['buy', 'sell'] as $largeDirection) {
            $buy = $largeDirection === 'buy';
            $context = $this->context([
                ['time' => 10, 'open' => $buy ? 160 : 80, 'high' => $buy ? 160 : 121, 'low' => $buy ? 119 : 80, 'close' => 120],
                ['time' => 20, 'open' => 120, 'high' => $buy ? 125 : 121, 'low' => $buy ? 119 : 115, 'close' => 120],
            ]);
            $context['shapes'][0] = ['id' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 30,
                'start_price' => 140, 'end_price' => 100, 'auto_extend' => true,
                'stop_loss_price' => $buy ? 90 : 150, 'take_profit_price' => $buy ? 180 : 60];
            $context['shapes'][] = ['id' => 2, 'shape_type' => 'trade_zone', 'start_time' => 20, 'end_time' => 30,
                'start_price' => $buy ? 135 : 110, 'end_price' => $buy ? 130 : 105, 'auto_extend' => true,
                'stop_loss_price' => null, 'take_profit_price' => null];
            $result = (new GoldenStrategy())->evaluate($context);
            $this->assertSame($buy ? 'buy' : 'sell', $result['signal']);
            $this->assertEquals($buy ? ['buy' => 5, 'sell' => 0] : ['buy' => 0, 'sell' => 5], $result['scores']);
            $this->assertEquals(5, $result['weight']);
            $this->assertTrue($result['zones'][0]['entries'][0]['reached']);
            $this->assertFalse($result['zones'][1]['entries'][0]['reached']);
            $context['candles'][] = ['time' => 30, 'open' => 120, 'high' => $buy ? 131 : 121, 'low' => $buy ? 119 : 109, 'close' => $buy ? 131 : 109];
            $entered = (new GoldenStrategy())->evaluate($context);
            $this->assertTrue($entered['zones'][0]['entries'][0]['reached']);
            $this->assertTrue($entered['zones'][1]['entries'][0]['reached']);
        }
    }

    public function test_expired_zone_is_deletable_after_its_width(): void
    {
        $context = $this->context([
            ['time' => 10, 'open' => 120, 'high' => 121, 'low' => 109, 'close' => 110],
            ['time' => 30, 'open' => 110, 'high' => 111, 'low' => 80, 'close' => 90],
        ]);
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertTrue($result['zones'][0]['expired']);
        $this->assertSame(30, $result['zones'][0]['expired_at']);
        $this->assertSame(50, $result['zones'][0]['deletable_at']);
    }

    public function test_saved_expiration_cannot_be_reactivated_by_different_or_missing_candles(): void
    {
        $context = $this->context([['time' => 10, 'open' => 120, 'high' => 121, 'low' => 109, 'close' => 110]]);
        $context['expirations'] = [1 => (object) ['direction' => 'buy', 'stopped' => true, 'expired_at' => 30, 'deletable_at' => 50]];

        foreach ([$context['candles'], []] as $candles) {
            $context['candles'] = $candles;
            $result = (new GoldenStrategy())->evaluate($context);
            $this->assertTrue($result['zones'][0]['expired']);
            $this->assertTrue($result['zones'][0]['stopped']);
            $this->assertSame(30, $result['zones'][0]['expired_at']);
            $this->assertSame(50, $result['zones'][0]['deletable_at']);
            $this->assertSame(0, $result['zones'][0]['score']);
            $this->assertNull($result['signal']);
        }
    }

    public function test_both_levels_are_required_and_target_distance_controls_decay(): void
    {
        $context = $this->context([
            ['time' => 10, 'open' => 120, 'high' => 121, 'low' => 109, 'close' => 110],
            ['time' => 20, 'open' => 110, 'high' => 118, 'low' => 100, 'close' => 115],
        ]);
        $context['shapes'][0]['take_profit_price'] = null;
        $defaults = (new GoldenStrategy())->evaluate($context);
        $this->assertSame('buy', $defaults['signal']);
        $this->assertEquals(130, $defaults['zones'][0]['take_profit']);
        $this->assertFalse($defaults['zones'][0]['expired']);
        $context['shapes'][0]['take_profit_price'] = 150;
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertSame(4, $result['zones'][0]['score']);
        $this->assertSame('buy', $result['signal']);
        $context['shapes'][0]['take_profit_price'] = 118;
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertTrue($result['zones'][0]['expired']);
        $this->assertNull($result['signal']);
    }

    public function test_sell_levels_and_target_progress_use_wicks(): void
    {
        $context = $this->context([
            ['time' => 10, 'open' => 80, 'high' => 91, 'low' => 79, 'close' => 90],
            ['time' => 20, 'open' => 90, 'high' => 99, 'low' => 82, 'close' => 85],
        ]);
        $context['shapes'][0]['stop_loss_price'] = 120;
        $context['shapes'][0]['take_profit_price'] = 50;
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertSame('sell', $result['signal']);
        $this->assertSame(4, $result['zones'][0]['score']);
        $context['candles'][] = ['time' => 30, 'open' => 85, 'high' => 120, 'low' => 84, 'close' => 90];
        $result = (new GoldenStrategy())->evaluate($context);
        $this->assertTrue($result['zones'][0]['stopped']);
        $this->assertNull($result['signal']);
    }

    private function context(array $candles): array
    {
        return ['candles' => $candles, 'shapes' => [[
            'id' => 1, 'shape_type' => 'trade_zone', 'start_time' => 10, 'end_time' => 20,
            'start_price' => 110, 'end_price' => 90, 'auto_extend' => true,
            'stop_loss_price' => 90 - 20 / 3, 'take_profit_price' => 130,
        ]]];
    }
}
