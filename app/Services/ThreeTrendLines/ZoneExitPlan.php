<?php

namespace App\Services\ThreeTrendLines;

use InvalidArgumentException;

class ZoneExitPlan
{
    public function calculate(array $zones): array
    {
        $targets = [];
        $stopLoss = null;
        $side = null;
        $totalQuantity = 0.0;

        foreach ($zones as $zone) {
            $quantity = (float) ($zone['open_quantity'] ?? -1);
            $target = (float) ($zone['take_profit'] ?? 0);
            $stop = (float) ($zone['stop_loss'] ?? 0);
            $entry = (float) ($zone['entry_price'] ?? 0);
            if ($quantity < 0 || $target <= 0 || $stop <= 0 || $entry <= 0) {
                throw new InvalidArgumentException('Invalid zone exit parameters.');
            }
            if ($quantity == 0.0) {
                continue;
            }

            $targets[] = ['zone_id' => $zone['zone_id'], 'price' => $target, 'quantity' => $quantity];
            $zoneSide = $stop < $entry ? 'buy' : ($stop > $entry ? 'sell' : null);
            if ($zoneSide === null || ($side !== null && $side !== $zoneSide)) {
                throw new InvalidArgumentException('Zones must have the same direction.');
            }
            $side = $zoneSide;
            if ($stopLoss === null || ($side === 'buy' ? $stop > $stopLoss : $stop < $stopLoss)) {
                $stopLoss = $stop;
            }
            $totalQuantity += $quantity;
        }

        return [
            'take_profits' => $targets,
            'stop_loss' => $stopLoss === null ? null : ['price' => $stopLoss, 'quantity' => $totalQuantity],
        ];
    }
}
