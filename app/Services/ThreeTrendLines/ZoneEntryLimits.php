<?php

namespace App\Services\ThreeTrendLines;

class ZoneEntryLimits
{
    public function mode(float $lower, float $upper, ?float $average): string
    {
        $height = $upper - $lower;
        return $height <= $lower * 0.002 + max($lower, $upper) * 1e-12
            ? 'single'
            : ($average === null ? 'waiting' : ($height > 10 * $average + max($height, 10 * $average) * 1e-12 ? 'manual' : 'three'));
    }

    public function maximum(string $mode): ?int
    {
        return match ($mode) {
            'single', 'waiting' => 1,
            'manual' => 2,
            'three' => 4,
            default => null,
        };
    }

    public function defaults(float $lower, float $upper, string $mode, string $direction): array
    {
        $height = $upper - $lower;
        return match ($mode) {
            'single', 'waiting' => [['price' => ($lower + $upper) / 2, 'volume' => 100]],
            'manual' => [
                ['price' => $lower + $height * ($direction === 'buy' ? 2 : 1) / 3, 'volume' => 50],
                ['price' => $lower + $height * ($direction === 'buy' ? 1 : 2) / 3, 'volume' => 50],
            ],
            'three' => [
                ['price' => $direction === 'buy' ? $upper : $lower, 'volume' => 25],
                ['price' => ($lower + $upper) / 2, 'volume' => 50],
                ['price' => $direction === 'buy' ? $lower : $upper, 'volume' => 25],
            ],
            default => [],
        };
    }
}
