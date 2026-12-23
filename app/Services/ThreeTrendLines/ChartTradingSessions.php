<?php

namespace App\Services\ThreeTrendLines;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ChartTradingSessions
{
    public function enabled(int $userId): bool
    {
        if (!Schema::hasTable('chart_trading_preferences')) return true;
        $value = DB::table('chart_trading_preferences')->where('user_id', $userId)->value('orders_enabled');
        return $value === null ? true : (bool) $value;
    }

    public function setEnabled(int $userId, bool $enabled): void
    {
        DB::transaction(function () use ($userId, $enabled) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            DB::table('chart_trading_preferences')->updateOrInsert(['user_id' => $userId], ['orders_enabled' => $enabled, 'updated_at' => now()]);
            if (!$enabled) {
                $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->lockForUpdate()->first();
                if ($account) {
                    $orders = DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('status', 'open')->lockForUpdate()->get();
                    foreach ($orders as $order) {
                        $state = json_decode($order->state ?? '', true);
                        if (!is_array($state) || !isset($state['entries'])) continue;
                        if (app(SimulatedZoneOrders::class)->openQuantity($state) <= 0) {
                            DB::table('chart_simulated_orders')->where('id', $order->id)->delete();
                            continue;
                        }
                        foreach ($state['entries'] as &$entry) {
                            if (($entry['status'] ?? null) === 'pending') $entry['status'] = 'cancelled';
                        }
                        unset($entry);
                        DB::table('chart_simulated_orders')->where('id', $order->id)->update(['state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
                    }
                }
            }
        });
    }

    public function start(int $userId): void
    {
        DB::transaction(function () use ($userId) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            $shapes = DB::table('strategy_trend_lines')->where('user_id', $userId)->lockForUpdate()->get();
            $ids = $shapes->pluck('id')->all();
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->lockForUpdate()->first();
            $orders = $account ? DB::table('chart_simulated_orders')->where('account_id', $account->id)->get() : collect();
            $snapshot = [
                'balance' => $account ? (float) $account->balance : 1000.0,
                'orders' => $orders, 'shapes' => $shapes,
                'zone_settings' => DB::table('chart_zone_settings')->where('user_id', $userId)->get(),
                'expirations' => DB::table('chart_zone_expirations')->whereIn('trend_line_id', $ids)->get(),
                'validations' => DB::table('chart_trend_line_validations')->whereIn('trend_line_id', $ids)->get(),
                'stop_loss_risks' => DB::table('chart_stop_loss_risks')->where('user_id', $userId)->get(),
            ];
            DB::table('chart_trading_session_history')->insert(['user_id' => $userId, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
            if ($account) DB::table('chart_simulated_orders')->where('account_id', $account->id)->delete();
            DB::table('chart_zone_settings')->where('user_id', $userId)->delete();
            DB::table('chart_zone_expirations')->whereIn('trend_line_id', $ids)->delete();
            DB::table('chart_trend_line_validations')->whereIn('trend_line_id', $ids)->delete();
            DB::table('chart_stop_loss_risks')->where('user_id', $userId)->delete();
            DB::table('strategy_trend_lines')->where('user_id', $userId)->whereIn('id', $ids)->delete();
            DB::table('chart_simulated_accounts')->updateOrInsert(['user_id' => $userId], ['balance' => 1000, 'updated_at' => now()]);
        });
    }

    public function history(int $userId): array
    {
        return DB::table('chart_trading_session_history')->where('user_id', $userId)->orderByDesc('id')->get()->map(static function ($row) {
            $snapshot = json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR);
            $profits = [];
            foreach ($snapshot['orders'] ?? [] as $order) {
                $state = is_string($order['state'] ?? null) ? json_decode($order['state'], true) : ($order['state'] ?? []);
                if (($order['status'] ?? null) === 'closed' && isset($state['realized_profit']) && collect($state['entries'] ?? [])->contains(static fn ($entry) => ($entry['status'] ?? null) === 'closed')) $profits[] = (float) $state['realized_profit'];
            }
            return ['id' => $row->id, 'created_at' => $row->created_at, 'balance' => (float) ($snapshot['balance'] ?? 1000), 'trades' => count($profits), 'wins' => count(array_filter($profits, static fn ($profit) => $profit > 0)), 'losses' => count(array_filter($profits, static fn ($profit) => $profit < 0))];
        })->all();
    }
}
