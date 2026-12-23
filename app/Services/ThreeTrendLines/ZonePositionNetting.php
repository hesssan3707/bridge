<?php

namespace App\Services\ThreeTrendLines;

use InvalidArgumentException;

class ZonePositionNetting
{
    public function calculate(array $positions): array
    {
        $symbols = [];
        foreach ($positions as $position) {
            $symbol = (string) ($position['symbol'] ?? '');
            $side = $position['side'] ?? null;
            $quantity = $position['quantity'] ?? null;
            if ($symbol === '' || !in_array($side, ['buy', 'sell'], true) || !is_numeric($quantity) || !is_finite((float) $quantity) || (float) $quantity < 0) {
                throw new InvalidArgumentException('Invalid position.');
            }

            $symbols[$symbol] ??= ['buy' => 0.0, 'sell' => 0.0];
            $symbols[$symbol][$side] += (float) $quantity;
        }

        foreach ($symbols as &$totals) {
            $net = $totals['buy'] - $totals['sell'];
            $totals['side'] = $net > 0 ? 'buy' : ($net < 0 ? 'sell' : null);
            $totals['quantity'] = abs($net);
        }
        unset($totals);

        return $symbols;
    }
}
