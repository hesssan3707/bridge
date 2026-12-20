<?php

namespace App\Services\ThreeTrendLines;

class SwingPoints
{
    public function __construct(private int $radius = 2)
    {
        $this->radius = max(1, $radius);
    }

    public function detect(array $candles): array
    {
        $points = [];
        $count = count($candles);
        for ($index = $this->radius; $index < $count - $this->radius; $index++) {
            $candle = $candles[$index];
            if (!isset($candle['time'], $candle['high'], $candle['low'])) continue;
            $high = (float) $candle['high'];
            $low = (float) $candle['low'];
            $isHigh = true;
            $isLow = true;
            for ($offset = 1; $offset <= $this->radius; $offset++) {
                $before = $candles[$index - $offset];
                $after = $candles[$index + $offset];
                if (!isset($before['high'], $before['low'], $after['high'], $after['low'])) { $isHigh = $isLow = false; break; }
                if ($high <= (float) $before['high'] || $high <= (float) $after['high']) $isHigh = false;
                if ($low >= (float) $before['low'] || $low >= (float) $after['low']) $isLow = false;
            }
            if ($isHigh xor $isLow) $points[] = ['time' => (int) $candle['time'], 'index' => $index, 'type' => $isHigh ? 'high' : 'low', 'price' => $isHigh ? $high : $low];
        }
        return $points;
    }
}
