<?php

namespace App\Services\ThreeTrendLines;

use InvalidArgumentException;

class ZoneOrderSizing
{
    public function calculateAllocated(array $entries, float $stopLoss, float $takeProfit, float $balance, float $riskPercent, float $makerFee = 0, float $takerFee = 0): array
    {
        $allocation = array_sum(array_map(static fn ($entry) => (float) ($entry['volume'] ?? 0), $entries));
        if ($allocation <= 0 || $allocation > 100.00000001) {
            throw new InvalidArgumentException('Entry allocations must total between 0 and 100 percent.');
        }

        $result = $this->calculate($entries, $stopLoss, $takeProfit, $balance, $riskPercent, false, $makerFee, $takerFee);
        $allocation = min(100, $allocation);
        $result['quantity'] *= $allocation / 100;
        foreach ($result['entries'] as &$entry) {
            $entry['quantity'] *= $allocation / 100;
        }
        unset($entry);

        return $result;
    }

    public function calculate(array $entries, float $stopLoss, float $takeProfit, float $balance, float $riskPercent, bool $enforceMinimumDistance = true, float $makerFee = 0, float $takerFee = 0): array
    {
        if (!$entries || $balance < 0 || $riskPercent <= 0 || $riskPercent > 100 || $stopLoss <= 0 || $takeProfit <= 0 || !is_finite($makerFee) || !is_finite($takerFee) || $makerFee < 0 || $takerFee < 0 || $makerFee > 1 || $takerFee > 1) {
            throw new InvalidArgumentException('Invalid order sizing parameters.');
        }

        $totalWeight = 0;
        $weightedPrice = 0;
        foreach ($entries as $entry) {
            $price = (float) ($entry['price'] ?? 0);
            $weight = (float) ($entry['volume'] ?? 0);
            if ($price <= 0 || $weight <= 0) {
                throw new InvalidArgumentException('Invalid entry price or volume.');
            }
            $totalWeight += $weight;
            $weightedPrice += $price * $weight;
        }

        $averageEntry = $weightedPrice / $totalWeight;
        $side = $stopLoss > $averageEntry ? 'sell' : 'buy';
        $stopDistance = abs($averageEntry - $stopLoss);
        $targetDistance = abs($averageEntry - $takeProfit);
        if ($stopDistance <= 0 || $targetDistance <= 0 || ($enforceMinimumDistance && ($stopDistance < $averageEntry * 0.002 || $targetDistance < $averageEntry * 0.002)) ||
            ($side === 'buy' && ($takeProfit <= $averageEntry || $stopLoss >= min(array_column($entries, 'price')))) ||
            ($side === 'sell' && ($takeProfit >= $averageEntry || $stopLoss <= max(array_column($entries, 'price'))))) {
            throw new InvalidArgumentException('Invalid stop loss or take profit.');
        }

        $quantity = $balance * $riskPercent / 100 / ($stopDistance + $averageEntry * $makerFee + $stopLoss * $takerFee);
        return [
            'side' => $side,
            'average_entry' => $averageEntry,
            'quantity' => $quantity,
            'entries' => array_map(static fn ($entry) => [
                'price' => (float) $entry['price'],
                'quantity' => $quantity * (float) $entry['volume'] / $totalWeight,
            ], $entries),
        ];
    }
}
