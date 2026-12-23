<?php

namespace App\Services\ThreeTrendLines;

use InvalidArgumentException;

class ZoneRiskBudget
{
    public function calculate(float $balance, array $riskPercentages, ?float $defaultRisk = null): array
    {
        if (!is_finite($balance) || $balance < 0 || ($defaultRisk !== null && (!is_finite($defaultRisk) || $defaultRisk < 0.1))) {
            throw new InvalidArgumentException('Invalid balance or default risk.');
        }

        $remaining = $balance;
        $totalRisk = 0.0;
        $reservations = [];
        foreach ($riskPercentages as $risk) {
            if (!is_numeric($risk) || !is_finite((float) $risk) || (float) $risk < 0 || $totalRisk + (float) $risk > 30.00000001) {
                throw new InvalidArgumentException('Invalid directional risk allocation.');
            }
            $risk = (float) $risk;
            $amount = $remaining * $risk / 100;
            $reservations[] = $amount;
            $remaining -= $amount;
            $totalRisk += $risk;
        }

        return [
            'reservations' => $reservations,
            'remaining_balance' => $remaining,
            'total_risk_percent' => $totalRisk,
            'max_next_risk_percent' => max(0.0, min(30.0 - $totalRisk, $defaultRisk ?? 30.0)),
        ];
    }
}
