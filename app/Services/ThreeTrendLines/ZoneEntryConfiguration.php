<?php

namespace App\Services\ThreeTrendLines;

use InvalidArgumentException;

class ZoneEntryConfiguration
{
    public function validate(array $entries, float $lower, float $upper, float $risk, float $remainingRisk): array
    {
        if (!is_finite($lower) || !is_finite($upper) || $lower <= 0 || $upper <= $lower || !is_finite($risk) || !is_finite($remainingRisk) || $risk < 0.1 || $risk > $remainingRisk + 0.00000001 || $risk > 30) {
            throw new InvalidArgumentException('Invalid zone bounds or risk.');
        }
        if (!$entries) {
            throw new InvalidArgumentException('At least one entry is required.');
        }
        $total = 0.0;
        $normalized = [];
        $tolerance = max(0.00000001, max(abs($lower), abs($upper)) * 0.0000000001);
        foreach ($entries as $entry) {
            if (!isset($entry['price'], $entry['volume']) || !is_numeric($entry['price']) || !is_numeric($entry['volume'])) {
                throw new InvalidArgumentException('Invalid entry.');
            }
            $price = (float) $entry['price'];
            $volume = (float) $entry['volume'];
            if (!is_finite($price) || !is_finite($volume) || $price < $lower - $tolerance || $price > $upper + $tolerance || $volume <= 0 || $volume > 100) {
                throw new InvalidArgumentException('Invalid entry price or volume.');
            }
            $total += $volume;
            $normalized[] = ['price' => max($lower, min($upper, $price)), 'volume' => $volume];
        }
        if ($total > 100.00000001) {
            throw new InvalidArgumentException('Entry volume cannot exceed 100 percent.');
        }
        return $normalized;
    }
}
