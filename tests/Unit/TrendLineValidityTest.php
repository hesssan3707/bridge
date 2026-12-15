<?php

namespace Tests\Unit;

use App\Services\ThreeTrendLines\TrendLineValidity;
use PHPUnit\Framework\TestCase;

class TrendLineValidityTest extends TestCase
{
    public function test_candle_bodies_can_form_contacts_in_both_directions(): void
    {
        $line = ['start' => 0, 'end' => 600, 'price' => 100, 'slope' => 0.01];
        $candles = [
            ['time' => 0, 'open' => 100, 'low' => 98, 'high' => 103, 'close' => 102],
            ['time' => 60, 'open' => 104, 'low' => 103, 'high' => 106, 'close' => 105],
            ['time' => 90, 'open' => 104, 'low' => 103, 'high' => 106, 'close' => 105],
            ['time' => 120, 'open' => 104, 'low' => 103, 'high' => 106, 'close' => 105],
            ['time' => 180, 'open' => 101.7, 'low' => 100, 'high' => 104, 'close' => 103],
        ];
        $validity = new TrendLineValidity();
        $result = $validity->evaluate($line, $candles, 60, 300);
        $this->assertTrue($result['valid']);
        $this->assertSame(2, $result['contacts']);

        $line['price'] = 200 - $line['price'];
        $line['slope'] = -$line['slope'];
        foreach ($candles as &$candle) {
            [$candle['high'], $candle['low']] = [200 - $candle['low'], 200 - $candle['high']];
            $candle['open'] = 200 - $candle['open'];
            $candle['close'] = 200 - $candle['close'];
        }
        unset($candle);
        $result = $validity->evaluate($line, $candles, 60, 300);
        $this->assertTrue($result['valid']);
        $this->assertSame(2, $result['contacts']);

        $candles[4]['close'] = 102;
        $result = $validity->evaluate($line, $candles, 60, 300);
        $this->assertFalse($result['valid']);
        $this->assertSame(180, $result['stopped_at']);
    }

    public function test_contact_groups_and_tolerance_are_checked_before_break(): void
    {
        $line = ['start' => 0, 'end' => 600, 'price' => 100, 'slope' => 0.01];
        $candles = [
            ['time' => 0, 'low' => 99.9, 'high' => 102, 'close' => 101],
            ['time' => 60, 'low' => 100.6, 'high' => 102, 'close' => 101.5],
            ['time' => 120, 'low' => 103, 'high' => 104, 'close' => 103.5],
            ['time' => 150, 'low' => 103, 'high' => 104, 'close' => 103.5],
            ['time' => 180, 'low' => 104, 'high' => 105, 'close' => 104.5],
            ['time' => 240, 'low' => 102.4, 'high' => 104, 'close' => 103],
        ];
        $result = (new TrendLineValidity())->evaluate($line, $candles, 60, 300);
        $this->assertTrue($result['valid']);
        $this->assertSame(2, $result['contacts']);
        $this->assertEqualsWithDelta(0.4, $result['coverage'], 0.00001);
        $this->assertFalse((new TrendLineValidity())->evaluate($line, $candles, 60, 240)['valid']);
        $candles[2]['close'] = 100;
        $this->assertFalse((new TrendLineValidity())->evaluate($line, $candles, 60, 300)['valid']);
    }

    public function test_contacts_allow_twenty_five_percent_and_require_three_separating_candles(): void
    {
        $validity = new TrendLineValidity();
        foreach ([7.5, 10, 12.5, 15, 17.5, 20, 22.5] as $price) {
            $line = ['start' => 0, 'end' => 600, 'price' => $price, 'slope' => $price > 15 ? -0.000001 : 0.000001];
            $candles = [['time' => 0, 'low' => 10, 'high' => 20, 'close' => 15]];
            $this->assertSame(1, $validity->evaluate($line, $candles, 60, 60)['contacts'], "price $price");
        }
        $line = ['start' => 0, 'end' => 600, 'price' => 7.49, 'slope' => 0.000001];
        $this->assertSame(0, $validity->evaluate($line, [['time' => 0, 'low' => 10, 'high' => 20, 'close' => 15]], 60, 60)['contacts']);

        foreach ([0, 1, 2, 3] as $gap) {
            $line = ['start' => 0, 'end' => 600, 'price' => 10, 'slope' => 0.000001];
            $candles = [['time' => 0, 'low' => 10, 'high' => 12, 'close' => 11]];
            for ($index = 1; $index <= $gap; $index++) {
                $candles[] = ['time' => $index * 60, 'low' => 15, 'high' => 16, 'close' => 15.5];
            }
            $candles[] = ['time' => ($gap + 1) * 60, 'low' => 10, 'high' => 12, 'close' => 11];
            $result = $validity->evaluate($line, $candles, 60, 600);
            $this->assertSame($gap === 3 ? 2 : 1, $result['contacts'], "gap $gap");
        }
    }
}
