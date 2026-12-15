<?php

namespace App\Services\ThreeTrendLines;

class LockedZoneGuard
{
    public function overlaps(array $shape, array $zones, ?int $latestTime, ?int $excludeId = null): bool
    {
        $start = min($shape['start_time'], $shape['end_time']);
        $end = !empty($shape['auto_extend']) ? INF : max($shape['start_time'], $shape['end_time']);
        $lower = min($shape['start_price'], $shape['end_price']);
        $upper = max($shape['start_price'], $shape['end_price']);
        foreach ($zones as $zone) {
            if (!$zone['expired'] || (int) $zone['id'] === $excludeId || ($latestTime !== null && $latestTime >= $zone['deletable_at']) || !$zone['direction']) {
                continue;
            }
            $height = $zone['upper'] - $zone['lower'];
            $zero = $zone['take_profit'] ?? ($zone['direction'] === 'buy' ? $zone['upper'] + $height : $zone['lower'] - $height);
            $stop = $zone['stop_loss'] ?? ($zone['direction'] === 'buy' ? max(0.00000001, $zone['lower'] - $height) : $zone['upper'] + $height);
            if ($start < $zone['deletable_at'] && $end > $zone['start_time'] && $lower < max($stop, $zero) && $upper > min($stop, $zero)) {
                return true;
            }
        }

        return false;
    }
}
