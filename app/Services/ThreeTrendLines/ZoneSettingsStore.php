<?php

namespace App\Services\ThreeTrendLines;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ZoneSettingsStore
{
    public function save(int $userId, int $zoneId, int $strategyId, string $direction, string $exchange, ?float $defaultRisk, float $risk, array $entries, ?float $averageCandleHeight = null, bool $enforceEntryLimit = false): array
    {
        if (!in_array($direction, ['buy', 'sell'], true)) {
            throw new InvalidArgumentException('Zone direction is unavailable.');
        }
        return DB::transaction(function () use ($userId, $zoneId, $strategyId, $direction, $exchange, $defaultRisk, $risk, $entries, $averageCandleHeight, $enforceEntryLimit) {
            $user = DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            if (!app(ChartTradingSessions::class)->enabled($userId)) {
                throw new InvalidArgumentException('Orders are disabled.');
            }
            $line = DB::table('strategy_trend_lines')->where('id', $zoneId)->where('user_id', $userId)->where('strategy_id', $strategyId)->where('shape_type', 'trade_zone')->lockForUpdate()->first();
            if (!$user || !$line) {
                throw new InvalidArgumentException('Trade zone not found.');
            }
            if (app(SimulatedOrderStore::class)->hasFilledZone($zoneId)) {
                throw new InvalidArgumentException('An active simulated order prevents editing these settings.');
            }
            if ($enforceEntryLimit) {
                $limits = new ZoneEntryLimits();
                $mode = $limits->mode(min((float) $line->start_price, (float) $line->end_price), max((float) $line->start_price, (float) $line->end_price), $averageCandleHeight);
                $maximum = $limits->maximum($mode);
                if ($maximum === null || count($entries) > $maximum) {
                    throw new InvalidArgumentException('Too many entries for this zone height.');
                }
            }
            $used = DB::table('chart_zone_settings as settings')
                ->join('strategy_trend_lines as zone', function ($join) {
                    $join->on('zone.id', '=', 'settings.trend_line_id')->on('zone.user_id', '=', 'settings.user_id');
                })
                ->where('zone.shape_type', 'trade_zone')
                ->where('settings.user_id', $userId)->where('settings.direction', $direction)->where('settings.trend_line_id', '!=', $zoneId)
                ->whereNotExists(function ($query) use ($exchange) {
                    $query->selectRaw('1')->from('chart_zone_expirations as expiration')->whereColumn('expiration.trend_line_id', 'settings.trend_line_id')->where('expiration.exchange', $exchange);
                })->sum('settings.risk_percent');
            $maximum = min(30 - (float) $used, $defaultRisk ?? 30);
            $validated = app(ZoneEntryConfiguration::class)->validate($entries, min((float) $line->start_price, (float) $line->end_price), max((float) $line->start_price, (float) $line->end_price), $risk, $maximum);
            app(SimulatedOrderStore::class)->discardPendingZone($zoneId);
            DB::table('chart_zone_settings')->updateOrInsert(['trend_line_id' => $zoneId], [
                'user_id' => $userId, 'direction' => $direction, 'risk_percent' => $risk,
                'entries' => json_encode($validated, JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ]);
            return ['risk' => $risk, 'entries' => $validated];
        });
    }
}
