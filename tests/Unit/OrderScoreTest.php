<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\OrderScore;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class OrderScoreTest extends TestCase
{
    private function order(string $side = 'buy'): array
    {
        return $side === 'buy'
            ? ['side' => 'buy', 'entry' => 100, 'stop_loss' => 90, 'take_profit' => 120]
            : ['side' => 'sell', 'entry' => 100, 'stop_loss' => 110, 'take_profit' => 80];
    }

    public function test_scores_each_entry_at_its_price_and_nets_opposite_directions(): void
    {
        $zones = [
            ['id' => 1, 'direction' => 'buy', 'lower' => 90, 'upper' => 110, 'start_time' => 1, 'end_time' => null, 'base_score' => 5, 'overlap_bonus' => 0.5],
            ['id' => 2, 'direction' => 'sell', 'lower' => 95, 'upper' => 105, 'start_time' => 1, 'end_time' => 200, 'score' => 3],
            ['id' => 3, 'direction' => 'buy', 'lower' => 95, 'upper' => 105, 'start_time' => 1, 'end_time' => 200, 'score' => 5, 'exited' => true],
        ];
        $trendZones = [['direction' => 'sell', 'start_time' => 1, 'end_time' => 201, 'lower_start' => 90, 'lower_end' => 90, 'upper_start' => 110, 'upper_end' => 110, 'third_line_id' => 4]];
        $result = (new OrderScore())->evaluate($this->order(), $zones, $trendZones, [], 100, ['maker' => 0, 'taker' => 0]);
        $this->assertEquals(2.5, $result['score']);
        $this->assertEquals(['buy' => 7.5, 'sell' => 6], $result['directional_scores']);
        $this->assertEquals(2, $result['raw_ratio']);
        $this->assertEquals(2, $result['fee_adjusted_ratio']);
    }

    public function test_news_is_deduplicated_and_score_is_never_negative(): void
    {
        $news = [
            ['event_at' => '2026-12-24 10:00:00', 'impact' => 'medium'],
            ['event_at' => '2026-12-24 10:00:00', 'impact' => 'high'],
            ['event_at' => '2026-12-24 10:30:00', 'impact' => 'medium'],
            ['event_at' => '2026-12-24 11:30:00', 'impact' => 'high'],
        ];
        $result = (new OrderScore())->evaluate($this->order('sell'), [], [], $news, strtotime('2026-12-24 10:15:00 UTC'), ['maker' => 0.001, 'taker' => 0.002]);
        $this->assertSame(0, $result['score']);
        $this->assertCount(2, array_filter($result['components'], static fn ($item) => $item['type'] === 'news'));
        $this->assertEquals(2, $result['raw_ratio']);
        $this->assertLessThan(2, $result['fee_adjusted_ratio']);
    }

    public function test_opposing_zone_component_is_negative_for_sell_order(): void
    {
        $zone = ['id' => 1, 'direction' => 'buy', 'lower' => 90, 'upper' => 110, 'start_time' => 1, 'end_time' => 200, 'score' => 5];
        $result = (new OrderScore())->evaluate($this->order('sell'), [$zone], [], [], 100, ['maker' => 0, 'taker' => 0]);
        $this->assertSame(-5.0, $result['components'][0]['score']);
        $this->assertSame(0, $result['score']);
    }

    public function test_zone_membership_uses_entry_point_not_order_extents_or_current_time(): void
    {
        $zone = ['id' => 1, 'direction' => 'buy', 'lower' => 95, 'upper' => 105, 'start_time' => 100, 'end_time' => 200, 'score' => 5];
        $order = $this->order() + ['start_time' => 150, 'end_time' => 300];
        $result = (new OrderScore())->evaluate($order, [$zone], [], [], 250, ['maker' => 0, 'taker' => 0]);
        $this->assertSame(5.0, $result['directional_scores']['buy']);
        $order['start_time'] = 250;
        $result = (new OrderScore())->evaluate($order, [$zone], [], [], 150, ['maker' => 0, 'taker' => 0]);
        $this->assertSame(0.0, $result['directional_scores']['buy']);
    }

    public function test_rejects_invalid_order_geometry(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new OrderScore())->evaluate(['side' => 'buy', 'entry' => 100, 'stop_loss' => 101, 'take_profit' => 110], [], [], [], 100, []);
    }
}
