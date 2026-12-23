<?php

namespace App\Services\ThreeTrendLines;

use InvalidArgumentException;

class ZoneScoreRisk
{
    public function effective(float $risk, float $score, float $directionalRemaining): float
    {
        if (!is_finite($risk) || $risk <= 0 || !is_finite($score) || !is_finite($directionalRemaining)) {
            throw new InvalidArgumentException('Invalid score or risk.');
        }
        $adjusted = $score <= 0 ? 0 : ($score <= 5 ? $risk * $score / 5 : $risk + $score - 5);
        return max(0, min($adjusted, max(0, $directionalRemaining)));
    }
}
