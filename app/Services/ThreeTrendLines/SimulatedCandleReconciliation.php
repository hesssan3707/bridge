<?php

namespace App\Services\ThreeTrendLines;

use App\Http\Controllers\FuturesController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SimulatedCandleReconciliation
{
    public function run($user): array
    {
        if (!app(ChartTradingSessions::class)->enabled($user->id)) return [];
        $account = DB::table('chart_simulated_accounts')->where('user_id', $user->id)->first();
        if (!$account) return [];
        $warnings = [];
        $orders = DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('status', 'open')->orderBy('id')->get();
        foreach ($orders as $order) {
            $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            $timeframe = $state['timeframe'] ?? null;
            $cursor = $state['last_candle_time'] ?? null;
            if (!$timeframe || $cursor === null || !preg_match('/^(\d+)([mhdw])$/i', $timeframe, $matches)) {
                $warnings[] = "Order {$order->id}: candle tracking is unavailable.";
                continue;
            }
            $seconds = (int) $matches[1] * ['m' => 60, 'h' => 3600, 'd' => 86400, 'w' => 604800][strtolower($matches[2])];
            if ($seconds <= 0) { $warnings[] = "Order {$order->id}: invalid timeframe."; continue; }
            try {
                $all = [];
                $before = null;
                do {
                    $params = ['symbol' => $order->symbol, 'timeframe' => $timeframe];
                    if ($before !== null) $params['before'] = $before;
                    $request = Request::create('/', 'GET', $params);
                    $request->setUserResolver(fn () => $user);
                    $data = app(FuturesController::class)->marketChartData($request)->getData(true)['data'];
                    if (($data['timeframe'] ?? null) !== $timeframe || ($data['exchange'] ?? null) !== ($state['exchange'] ?? null)) {
                        throw new RuntimeException('Original exchange or timeframe is unavailable.');
                    }
                    $candles = $data['candles'] ?? [];
                    if (!$candles) throw new RuntimeException('Candle history is unavailable.');
                    foreach ($candles as $candle) {
                        if ((int) $candle['time'] > (int) $cursor && (int) $candle['time'] + $seconds <= now()->timestamp) $all[(int) $candle['time']] = $candle;
                    }
                    $first = $candles ? (int) $candles[0]['time'] : null;
                    if ($first !== null && $before !== null && $first >= $before) throw new RuntimeException('Candle history did not advance.');
                    $before = $first;
                } while ($first !== null && $first > (int) $cursor && !empty($data['has_more']));
                if ($all && $first !== null && $first > (int) $cursor + $seconds) {
                    throw new RuntimeException('Candle history does not cover the order cursor.');
                }
                ksort($all, SORT_NUMERIC);
                $previous = (int) $cursor;
                foreach (array_keys($all) as $time) {
                    if ($time > $previous + $seconds) throw new RuntimeException('Candle history contains a gap.');
                    $previous = $time;
                }
                foreach ($all as $candle) {
                    $state = app(SimulatedOrderStore::class)->advanceCandle($user->id, $order->id, $candle);
                    if (($state['status'] ?? null) !== 'open') break;
                }
            } catch (\Throwable $exception) {
                report($exception);
                $warnings[] = "Order {$order->id}: candle reconciliation failed.";
            }
        }
        return $warnings;
    }
}
