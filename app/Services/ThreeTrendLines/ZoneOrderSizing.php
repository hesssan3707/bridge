<?php

namespace App\Services\ThreeTrendLines;

use InvalidArgumentException;

class ZoneOrderSizing
{
    public function calculate(array $entries, float $stopLoss, float $takeProfit, float $balance, float $riskPercent): array
    {
        if (!$entries || $balance < 0 || $riskPercent <= 0 || $riskPercent > 100 || $stopLoss <= 0 || $takeProfit <= 0) {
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
        if ($stopDistance < $averageEntry * 0.002 || $targetDistance < $averageEntry * 0.002 ||
            ($side === 'buy' && ($takeProfit <= $averageEntry || $stopLoss >= min(array_column($entries, 'price')))) ||
            ($side === 'sell' && ($takeProfit >= $averageEntry || $stopLoss <= max(array_column($entries, 'price'))))) {
            throw new InvalidArgumentException('Invalid stop loss or take profit.');
        }

        $quantity = $balance * $riskPercent / 100 / $stopDistance;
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
