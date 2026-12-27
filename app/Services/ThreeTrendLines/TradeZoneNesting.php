<?php

namespace App\Services\ThreeTrendLines;

class TradeZoneNesting
{
    public function valid(array $candidate, array $zones): bool
    {
        $candidate = $this->bounds($candidate);
        $rectangles = array_map(fn ($zone) => $this->bounds((array) $zone), $zones);
        foreach ($rectangles as $rectangle) {
            if ($this->intersects($candidate, $rectangle)
                && !$this->contains($candidate, $rectangle) && !$this->contains($rectangle, $candidate)) return false;
        }
        $rectangles[] = $candidate;
        $candidateIndex = count($rectangles) - 1;
        foreach ($rectangles as $outerIndex => $outer) {
            foreach ($rectangles as $middleIndex => $middle) {
                if ($outerIndex === $middleIndex || !$this->contains($outer, $middle)) continue;
                foreach ($rectangles as $innerIndex => $inner) {
                    if ($innerIndex === $middleIndex || $innerIndex === $outerIndex
                        || !in_array($candidateIndex, [$outerIndex, $middleIndex, $innerIndex], true)) continue;
                    if ($this->contains($middle, $inner)) return false;
                }
            }
        }
        return true;
    }

    private function bounds(array $zone): array
    {
        return [
            min((int) $zone['start_time'], (int) $zone['end_time']),
            !empty($zone['auto_extend']) ? INF : max((int) $zone['start_time'], (int) $zone['end_time']),
            min((float) $zone['start_price'], (float) $zone['end_price']),
            max((float) $zone['start_price'], (float) $zone['end_price']),
        ];
    }

    private function contains(array $outer, array $inner): bool
    {
        return $outer !== $inner && $outer[0] <= $inner[0] && $outer[1] >= $inner[1]
            && $outer[2] <= $inner[2] && $outer[3] >= $inner[3];
    }

    private function intersects(array $first, array $second): bool
    {
        return $first[0] <= $second[1] && $second[0] <= $first[1]
            && $first[2] <= $second[3] && $second[2] <= $first[3];
    }
}
