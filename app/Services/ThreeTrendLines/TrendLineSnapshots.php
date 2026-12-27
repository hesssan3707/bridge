<?php

namespace App\Services\ThreeTrendLines;

use Illuminate\Support\Facades\DB;

class TrendLineSnapshots
{
    public static function geometryHash(int $start, int $end, float $startPrice, float $endPrice): string
    {
        return hash('sha256', json_encode([6, $start, $end, $startPrice, $endPrice]));
    }

    public function get(array $shapes, array $candles, string $exchange, string $timeframe, int $duration, bool $revalidate = false): array
    {
        $ids = array_column($shapes, 'id');
        $stored = DB::table('chart_trend_line_validations')->whereIn('trend_line_id', $ids)
            ->where('exchange', $exchange)->where('timeframe', $timeframe)->get()->keyBy('trend_line_id');
        $qualities = [];
        foreach ($shapes as $shape) {
            if ($shape['shape_type'] !== 'trendline') continue;
            $start = (int) $shape['start_time'];
            $end = (int) $shape['end_time'];
            $startPrice = (float) $shape['start_price'];
            $endPrice = (float) $shape['end_price'];
            if ($start > $end) {
                [$start, $end] = [$end, $start];
                [$startPrice, $endPrice] = [$endPrice, $startPrice];
            }
            if ($end <= $start || $endPrice === $startPrice) continue;
            $hash = self::geometryHash($start, $end, $startPrice, $endPrice);
            $record = $stored->get($shape['id']);
            $previousInput = $record ? json_decode($record->input, true) : [];
            $closedTimes = array_column(array_filter($candles, static fn ($candle) => (int) $candle['time'] + $duration <= time()), 'time');
            $latestClosed = $closedTimes ? max($closedTimes) : null;
            if (!$revalidate && $record && $record->geometry_hash === $hash && ($latestClosed === null || $latestClosed <= ($previousInput['latest_closed_time'] ?? 0))) {
                $qualities[$shape['id']] = json_decode($record->quality, true);
                continue;
            }
            $line = ['start' => $start, 'end' => $end, 'price' => $startPrice, 'slope' => ($endPrice - $startPrice) / ($end - $start)];
            $lineCandles = array_values(array_filter($candles, static fn ($candle) => (int) $candle['time'] >= $start - 0.1 * ($end - $start)));
            $until = time();
            $legacyHashes = [hash('sha256', json_encode([$start, $end, $startPrice, $endPrice])), hash('sha256', json_encode([2, $start, $end, $startPrice, $endPrice])), hash('sha256', json_encode([3, $start, $end, $startPrice, $endPrice])), hash('sha256', json_encode([4, $start, $end, $startPrice, $endPrice])), hash('sha256', json_encode([5, $start, $end, $startPrice, $endPrice]))];
            if (!$revalidate && $record && in_array($record->geometry_hash, $legacyHashes, true)) {
                if (!$lineCandles) {
                    $lineCandles = $previousInput['candles'] ?? [];
                    $until = $previousInput['until'] ?? $until;
                }
            }
            $quality = (new TrendLineValidity())->evaluate($line, $lineCandles, $duration, $until);
            $ignored = $record ? (json_decode($record->ignored_contacts, true) ?: []) : [];
            $ignoredPoints = array_values(array_filter($quality['contact_points'], static fn ($point) => !$point['valid'] && in_array((int) $point['time'], $ignored, true)));
            $ignored = array_column($ignoredPoints, 'time');
            if ($ignored) {
                $line['ignored_contacts'] = $ignored;
                $quality = (new TrendLineValidity())->evaluate($line, $lineCandles, $duration, $until);
                foreach ($ignoredPoints as $point) {
                    if (in_array($point['time'], array_column($quality['contact_points'], 'time'), true)) continue;
                    $point['ignored'] = true;
                    $quality['contact_points'][] = $point;
                }
            }
            $previousQuality = $record ? json_decode($record->quality, true) : [];
            $quality['broken'] = empty($quality['valid']) && (!empty($previousQuality['valid']) || !empty($previousQuality['broken']));
            DB::table('chart_trend_line_validations')->updateOrInsert(
                ['trend_line_id' => $shape['id'], 'exchange' => $exchange, 'timeframe' => $timeframe],
                ['geometry_hash' => $hash, 'quality' => json_encode($quality), 'input' => json_encode(['line' => $line, 'candles' => $lineCandles, 'duration' => $duration, 'until' => $until, 'latest_closed_time' => $latestClosed]), 'ignored_contacts' => json_encode($ignored), 'updated_at' => now(), 'created_at' => now()]
            );
            $qualities[$shape['id']] = $quality;
        }
        return $qualities;
    }

    public function toggle(int $lineId, string $exchange, string $timeframe, int $time): array
    {
        return DB::transaction(function () use ($lineId, $exchange, $timeframe, $time) {
            $query = DB::table('chart_trend_line_validations')->where('trend_line_id', $lineId)->where('exchange', $exchange)->where('timeframe', $timeframe);
            $record = $query->lockForUpdate()->first();
            abort_unless($record, 404);
            $quality = json_decode($record->quality, true);
            $ignored = json_decode($record->ignored_contacts, true);
            $found = false;
            foreach ($quality['contact_points'] as $point) {
                if ((int) $point['time'] !== $time || $point['valid']) continue;
                $found = true;
                break;
            }
            abort_unless($found, 404);
            if (in_array($time, $ignored, true)) $ignored = array_values(array_diff($ignored, [$time]));
            else $ignored[] = $time;
            $input = json_decode($record->input, true);
            $input['line']['ignored_contacts'] = $ignored;
            $newQuality = (new TrendLineValidity())->evaluate($input['line'], $input['candles'], $input['duration'], $input['until']);
            foreach ($quality['contact_points'] as $oldPoint) {
                if (in_array((int) $oldPoint['time'], $ignored, true) && !in_array($oldPoint['time'], array_column($newQuality['contact_points'], 'time'), true)) {
                    $oldPoint['ignored'] = true;
                    $newQuality['contact_points'][] = $oldPoint;
                }
            }
            $quality = $newQuality;
            $previousQuality = json_decode($record->quality, true);
            $quality['broken'] = empty($quality['valid']) && (!empty($previousQuality['valid']) || !empty($previousQuality['broken']));
            $updated = $query->where('quality', $record->quality)->where('ignored_contacts', $record->ignored_contacts)
                ->update(['quality' => json_encode($quality), 'ignored_contacts' => json_encode($ignored), 'updated_at' => now()]);
            abort_unless($updated, 409);
            return $quality;
        });
    }
}
