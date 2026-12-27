<?php

namespace App\Services\ThreeTrendLines;

use Illuminate\Support\Facades\DB;

class TrendZoneBreakCleanup
{
    public function run(int $userId, string $symbol, int $strategy, string $exchange, string $timeframe): array
    {
        if (!preg_match('/^(\d+)([mhdw])$/i', $timeframe, $matches)) return [];
        $duration = (int) $matches[1] * ['m' => 60, 'h' => 3600, 'd' => 86400, 'w' => 604800][strtolower($matches[2])];
        if ($duration <= 0) return [];

        return DB::transaction(function () use ($userId, $symbol, $strategy, $exchange, $timeframe, $duration) {
            $rows = DB::table('chart_trend_zone_formations as formation')
                ->join('strategy_trend_lines as second', 'second.id', '=', 'formation.second_line_id')
                ->join('strategy_trend_lines as third', 'third.id', '=', 'formation.third_line_id')
                ->where('second.user_id', $userId)->where('third.user_id', $userId)
                ->where('second.symbol', $symbol)->where('third.symbol', $symbol)
                ->where('second.strategy_id', $strategy)->where('third.strategy_id', $strategy)
                ->where('second.shape_type', 'trendline')->where('third.shape_type', 'trendline')
                ->where('formation.exchange', $exchange)->where('formation.timeframe', $timeframe)
                ->select('formation.second_line_id', 'formation.third_line_id', 'formation.formed_at')->get();
            $deleted = [];
            foreach ($rows as $row) {
                $second = DB::table('strategy_trend_lines')->where('id', $row->second_line_id)->lockForUpdate()->first();
                if (!$second) continue;
                $snapshot = DB::table('chart_trend_line_validations')->where('trend_line_id', $row->second_line_id)
                    ->where('exchange', $exchange)->where('timeframe', $timeframe)->first();
                if (!$snapshot) continue;
                $start = (int) $second->start_time; $end = (int) $second->end_time;
                $startPrice = (float) $second->start_price; $endPrice = (float) $second->end_price;
                if ($start > $end) { [$start, $end] = [$end, $start]; [$startPrice, $endPrice] = [$endPrice, $startPrice]; }
                if ($snapshot->geometry_hash !== TrendLineSnapshots::geometryHash($start, $end, $startPrice, $endPrice)) continue;
                $quality = json_decode($snapshot->quality, true);
                $stoppedAt = $quality['stopped_at'] ?? null;
                if (!empty($quality['valid']) || $stoppedAt === null || (int) $stoppedAt + $duration <= (int) $row->formed_at || (int) $stoppedAt + $duration > time()) continue;
                $third = (int) $row->third_line_id;
                if (in_array($third, $deleted, true)) continue;
                $removed = DB::table('strategy_trend_lines')->where('id', $third)->where('user_id', $userId)
                    ->where('symbol', $symbol)->where('strategy_id', $strategy)->where('shape_type', 'trendline')->delete();
                if ($removed) $deleted[] = $third;
            }
            return $deleted;
        });
    }
}
