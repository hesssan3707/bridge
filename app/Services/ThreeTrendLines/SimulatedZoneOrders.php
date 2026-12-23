<?php

namespace App\Services\ThreeTrendLines;

use InvalidArgumentException;

class SimulatedZoneOrders
{
    public function advanceCandle(array $zone, array $candle): array
    {
        $high = (float) ($candle['high'] ?? 0);
        $low = (float) ($candle['low'] ?? 0);
        if ($low <= 0 || $high < $low || !in_array($zone['side'] ?? null, ['buy', 'sell'], true)) {
            throw new InvalidArgumentException('Invalid simulated candle.');
        }
        if (($zone['status'] ?? 'open') !== 'open') return $zone;

        $buy = $zone['side'] === 'buy';
        $hadPosition = $this->openQuantity($zone) > 0;
        $stopTouched = $buy ? $low <= (float) $zone['stop_loss'] : $high >= (float) $zone['stop_loss'];
        $targetTouched = $buy ? $high >= (float) $zone['take_profit'] : $low <= (float) $zone['take_profit'];

        if ($hadPosition && $targetTouched && !$stopTouched) {
            return $this->close($zone, (float) $zone['take_profit'], 'take_profit');
        }
        foreach ($zone['entries'] as $index => $entry) {
            if (($entry['status'] ?? 'pending') === 'pending' && empty($entry['score_disabled']) && ($buy ? $low <= (float) $entry['price'] : $high >= (float) $entry['price'])) {
                $this->fillEntry($zone, $index);
            }
        }
        if ($stopTouched && $this->openQuantity($zone) > 0) {
            return $this->close($zone, (float) $zone['stop_loss'], 'stop_loss');
        }
        return $zone;
    }

    public function advance(array $zone, float $previousPrice, float $currentPrice): array
    {
        if (!is_finite($previousPrice) || !is_finite($currentPrice) || $previousPrice <= 0 || $currentPrice <= 0 || !in_array($zone['side'] ?? null, ['buy', 'sell'], true)) {
            throw new InvalidArgumentException('Invalid simulated market price or direction.');
        }

        if (($zone['status'] ?? 'open') !== 'open') {
            return $zone;
        }

        $events = [];
        foreach ($zone['entries'] as $index => $entry) {
            if (($entry['status'] ?? 'pending') === 'pending' && empty($entry['score_disabled']) && ($zone['side'] === 'buy' ? $currentPrice < $previousPrice : $currentPrice > $previousPrice) && $this->crossed($previousPrice, $currentPrice, (float) $entry['price'])) {
                $events[] = ['type' => 'entry', 'price' => (float) $entry['price'], 'index' => $index];
            }
        }
        foreach (['stop_loss', 'take_profit'] as $type) {
            $upward = ($zone['side'] === 'buy') === ($type === 'take_profit');
            if (($upward ? $currentPrice > $previousPrice : $currentPrice < $previousPrice) && $this->crossed($previousPrice, $currentPrice, (float) $zone[$type])) {
                $events[] = ['type' => $type, 'price' => (float) $zone[$type]];
            }
        }
        usort($events, static fn ($first, $second) => $currentPrice >= $previousPrice
            ? $first['price'] <=> $second['price']
            : $second['price'] <=> $first['price']);

        foreach ($events as $event) {
            if ($event['type'] === 'entry') {
                $this->fillEntry($zone, $event['index']);
                continue;
            }
            if ($this->openQuantity($zone) > 0) {
                return $this->close($zone, $event['price'], $event['type']);
            }
        }

        return $zone;
    }

    public function close(array $zone, float $price, string $reason = 'market'): array
    {
        if (!is_finite($price) || $price <= 0 || ($zone['status'] ?? 'open') !== 'open') {
            throw new InvalidArgumentException('Invalid simulated close.');
        }
        $profit = 0.0;
        $exitFee = 0.0;
        foreach ($zone['entries'] as &$entry) {
            if (($entry['status'] ?? 'pending') === 'filled') {
                $profit += ($price - (float) $entry['price']) * (float) $entry['quantity'] * ($zone['side'] === 'buy' ? 1 : -1);
                $exitFee += $price * (float) $entry['quantity'] * (float) ($zone[$reason === 'take_profit' ? 'maker_fee' : 'taker_fee'] ?? 0);
                $entry['status'] = 'closed';
            } elseif (($entry['status'] ?? 'pending') === 'pending') {
                $entry['status'] = 'cancelled';
            }
        }
        unset($entry);
        $zone['status'] = 'closed';
        $zone['close_price'] = $price;
        $zone['close_reason'] = $reason;
        $zone['gross_profit'] = $profit;
        $zone['exit_fee'] = $exitFee;
        $zone['realized_profit'] = $profit - (float) ($zone['entry_fees_paid'] ?? 0) - $exitFee;
        return $zone;
    }

    public function openQuantity(array $zone): float
    {
        return array_sum(array_map(static fn ($entry) => ($entry['status'] ?? 'pending') === 'filled' ? (float) $entry['quantity'] : 0.0, $zone['entries']));
    }

    private function fillEntry(array &$zone, int $index): void
    {
        $entry = &$zone['entries'][$index];
        $entry['status'] = 'filled';
        $entry['entry_fee'] = (float) $entry['price'] * (float) $entry['quantity'] * (float) ($zone['maker_fee'] ?? 0);
        $zone['entry_fees_paid'] = (float) ($zone['entry_fees_paid'] ?? 0) + $entry['entry_fee'];
    }

    private function crossed(float $previousPrice, float $currentPrice, float $level): bool
    {
        return $level > 0 && ($previousPrice < $level && $currentPrice >= $level || $previousPrice > $level && $currentPrice <= $level);
    }
}
