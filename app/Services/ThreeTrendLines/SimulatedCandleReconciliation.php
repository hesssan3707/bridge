<?php

namespace App\Services\ThreeTrendLines;

use App\Http\Controllers\FuturesController;
use App\Http\Controllers\ThreeTrendLineController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SimulatedCandleReconciliation
{
    public function run($user): array
    {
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
            $sourceSeconds = (int) $matches[1] * ['m' => 60, 'h' => 3600, 'd' => 86400, 'w' => 604800][strtolower($matches[2])];
            if ($sourceSeconds <= 0) { $warnings[] = "Order {$order->id}: invalid timeframe."; continue; }
            $seconds = 60;
            try {
                $latest = DB::table('prices')->where('exchange', $state['exchange'] ?? '')->where('market', $order->symbol)
                    ->where('timeframe', '1m')->whereNotNull('open')->whereNotNull('high')->whereNotNull('low')->orderByDesc('timestamp')->orderByDesc('updated_at')->first(['timestamp', 'updated_at']);
                $zone = in_array($state['exchange'] ?? '', ['bybit', 'weex', 'lighter', 'aster'], true) ? 'UTC' : config('app.timezone');
                $lastClose = $latest ? \Carbon\Carbon::parse($latest->timestamp, $zone)->timestamp + 60 : \Carbon\Carbon::parse($order->created_at)->timestamp;
                $lastReceived = $latest && $latest->updated_at ? min($lastClose + 60, \Carbon\Carbon::parse($latest->updated_at, config('app.timezone'))->timestamp) : min($lastClose, now()->timestamp);
                $outage = now()->timestamp - $lastReceived > 60;
                $this->updateOutage($user->id, $order->id, $outage ? $lastReceived : null);
                if ($outage) { $warnings[] = "Order {$order->id}: candle feed unavailable."; continue; }
                if ($timeframe !== '1m' && ($state['tracking_timeframe'] ?? null) !== '1m') {
                    $state = $this->normalizeTracking($account->id, $order->id, $sourceSeconds);
                    $cursor = $state['last_candle_time'];
                }
                $all = [];
                $before = null;
                do {
                    $params = ['symbol' => $order->symbol, 'timeframe' => '1m'];
                    if ($before !== null) $params['before'] = $before;
                    $request = Request::create('/', 'GET', $params);
                    $request->setUserResolver(fn () => $user);
                    $request->attributes->set('chart_monitor_exchange', $state['exchange'] ?? null);
                    $data = app(FuturesController::class)->marketChartData($request)->getData(true)['data'];
                    if (($data['timeframe'] ?? null) !== '1m' || ($data['exchange'] ?? null) !== ($state['exchange'] ?? null)) {
                        throw new RuntimeException('Original exchange or timeframe is unavailable.');
                    }
                    $candles = $data['candles'] ?? [];
                    if (!$candles) throw new RuntimeException('Candle history is unavailable.');
                    foreach ($candles as $candle) {
                        $time = (int) $candle['time'];
                        if (($time > (int) $cursor || ($time === (int) $cursor && !empty($state['independent']) && !empty($state['first_candle_pending']))) && $time + $seconds <= now()->timestamp) $all[$time] = $candle;
                    }
                    $first = $candles ? (int) $candles[0]['time'] : null;
                    if ($first !== null && $before !== null && $first >= $before) throw new RuntimeException('Candle history did not advance.');
                    $before = $first;
                } while ($first !== null && $first > (int) $cursor && !empty($data['has_more']));
                ksort($all, SORT_NUMERIC);
                $previous = (int) $cursor - (!empty($state['independent']) && !empty($state['first_candle_pending']) ? $seconds : 0);
                foreach (array_keys($all) as $time) {
                    for ($missing = $previous + $seconds; $missing < $time; $missing += $seconds) {
                        if (in_array($missing, $state['ignored_candle_gaps'] ?? [], true)) continue;
                        $recovered = $this->recoverCandle($order->symbol, '1m', $state['exchange'] ?? '', $missing, $seconds);
                        if ($recovered === null) {
                            $this->setGap($user->id, $order->id, (int) $cursor, $missing);
                            throw new RuntimeException('Candle history contains a gap.');
                        }
                        $all[$missing] = $recovered;
                    }
                    $previous = $time;
                }
                ksort($all, SORT_NUMERIC);
                if ($all) $this->clearGap($user->id, $order->id, (int) $cursor);
                $zones = $trendZones = [];
                if ($all && !empty($state['independent'])) {
                    $analysisRequest = Request::create('/', 'GET', ['symbol' => $order->symbol, 'timeframe' => $timeframe, 'strategy' => $state['strategy'] ?? 1]);
                    $analysisRequest->setUserResolver(fn () => $user);
                    $analysisRequest->attributes->set('chart_monitor_exchange', $state['exchange'] ?? null);
                    $result = app(ThreeTrendLineController::class)->analysis($analysisRequest, app(ChartAnalysis::class))->getData(true);
                    if (empty($result['data']['strategies'][0])) throw new RuntimeException('Current analysis is unavailable.');
                    $zones = $result['data']['strategies'][0]['order_trade_zones'] ?? [];
                    $trendZones = $result['data']['strategies'][0]['trend_line_zones'] ?? [];
                }
                foreach ($all as $candle) {
                    if (!empty($state['independent'])) {
                        $time = (int) $candle['time'];
                        $news = DB::table('economic_news')->whereBetween('event_at', [\Carbon\Carbon::createFromTimestampUTC($time - 1800), \Carbon\Carbon::createFromTimestampUTC($time + $seconds + 1800)])->get(['event', 'impact', 'event_at'])->map(static fn ($event) => (array) $event)->all();
                        $state = app(SimulatedOrderStore::class)->advanceIndependentCandle($user->id, $order->id, $candle, $zones, $trendZones, $news, $data['fees'] ?? null);
                    } else {
                        $state = app(SimulatedOrderStore::class)->advanceCandle($user->id, $order->id, $candle);
                    }
                    if (($state['status'] ?? null) !== 'open') break;
                }
            } catch (\Throwable $exception) {
                report($exception);
                $warnings[] = "Order {$order->id}: candle reconciliation failed.";
            }
        }
        return $warnings;
    }

    private function normalizeTracking(int $accountId, int $orderId, int $sourceSeconds): array
    {
        return DB::transaction(function () use ($accountId, $orderId, $sourceSeconds) {
            $order = DB::table('chart_simulated_orders')->where('account_id', $accountId)->where('id', $orderId)->where('status', 'open')->lockForUpdate()->first();
            if (!$order) throw new RuntimeException('Order not found.');
            $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            if (($state['tracking_timeframe'] ?? null) === '1m') return $state;
            $cursor = (int) ($state['last_candle_time'] ?? 0);
            if (!empty($state['independent']) && !empty($state['first_candle_pending'])) {
                $created = \Carbon\Carbon::parse($order->created_at, config('app.timezone'))->timestamp;
                $cursor = max($cursor, intdiv($created, 60) * 60);
            } elseif (empty($state['independent']) && now()->timestamp < $cursor + $sourceSeconds) {
                $created = \Carbon\Carbon::parse($order->created_at, config('app.timezone'))->timestamp;
                $cursor = max($cursor, intdiv($created, 60) * 60) - 60;
            } else {
                $cursor += $sourceSeconds - 60;
            }
            $state['last_candle_time'] = $cursor;
            $state['tracking_timeframe'] = '1m';
            $state['score_candle_time'] = null;
            if (!empty($state['ignored_candle_gaps'])) {
                $state['previous_timeframe_ignored_gaps'] = $state['ignored_candle_gaps'];
                $state['ignored_candle_gaps'] = [];
            }
            DB::table('chart_simulated_orders')->where('id', $orderId)->update(['state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            return $state;
        });
    }

    private function updateOutage(int $userId, int $orderId, ?int $since): void
    {
        DB::transaction(function () use ($userId, $orderId, $since) {
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->first();
            $order = $account ? DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('id', $orderId)->where('status', 'open')->lockForUpdate()->first() : null;
            if (!$order) return;
            $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            if ($since === null && !isset($state['candle_outage'])) return;
            if ($since !== null && isset($state['candle_outage'])) return;
            if ($since === null) unset($state['candle_outage']);
            else $state['candle_outage'] = ['since' => $since];
            DB::table('chart_simulated_orders')->where('id', $orderId)->update(['state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        });
    }

    private function recoverCandle(string $symbol, string $timeframe, string $exchange, int $time, int $seconds): ?array
    {
        try {
            $api = match ($exchange) {
                'bybit' => new \App\Services\Exchanges\BybitApiService(),
                'weex' => new \App\Services\Exchanges\WeexApiService(),
                'lighter', 'aster' => \App\Services\DecentralizedExchanges\Candles\ReconciliationProvider::discover($exchange),
                default => null,
            };
            if (!$api || (method_exists($api, 'supports') && !$api->supports($symbol))) return null;
            $response = $api->getKlinesInRange($symbol, $timeframe, $time, $time + $seconds - 1, 1);
            foreach ($response['list'] ?? [] as $row) {
                if (!is_array($row) || count($row) < 5 || !is_numeric($row[0]) || intdiv((int) $row[0], 1000) !== $time) continue;
                if (count(array_filter(array_slice($row, 1, 4), 'is_numeric')) !== 4) continue;
                [$open, $high, $low, $close] = array_map('floatval', array_slice($row, 1, 4));
                if (!is_finite($open) || !is_finite($high) || !is_finite($low) || !is_finite($close) || $open <= 0 || $low <= 0 || $close <= 0 || $high < max($open, $low, $close) || $low > min($open, $close)) continue;
                \App\Models\Price::updateOrCreate(['exchange' => $exchange, 'market' => $symbol, 'timeframe' => $timeframe, 'timestamp' => gmdate('Y-m-d H:i:s', $time)], ['open' => $open, 'high' => $high, 'low' => $low, 'price' => $close, 'source' => $exchange . '-linear', 'is_confirmed' => true]);
                return compact('time', 'open', 'high', 'low', 'close');
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
        return null;
    }

    private function setGap(int $userId, int $orderId, int $cursor, int $missing): void
    {
        $this->updateGap($userId, $orderId, $cursor, $missing);
    }

    private function clearGap(int $userId, int $orderId, int $cursor): void
    {
        $this->updateGap($userId, $orderId, $cursor, null);
    }

    private function updateGap(int $userId, int $orderId, int $cursor, ?int $missing): void
    {
        DB::transaction(function () use ($userId, $orderId, $cursor, $missing) {
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->first();
            if (!$account) return;
            $order = DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('id', $orderId)->where('status', 'open')->lockForUpdate()->first();
            if (!$order) return;
            $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            if ((int) ($state['last_candle_time'] ?? 0) !== $cursor) return;
            if ($missing === null) unset($state['candle_gap']);
            elseif (!in_array($missing, $state['ignored_candle_gaps'] ?? [], true)) $state['candle_gap'] = ['time' => $missing];
            DB::table('chart_simulated_orders')->where('id', $orderId)->update(['state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        });
    }

    public function ignoreGap(int $userId, int $orderId, int $missing): void
    {
        DB::transaction(function () use ($userId, $orderId, $missing) {
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->first();
            $order = $account ? DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('id', $orderId)->where('status', 'open')->lockForUpdate()->first() : null;
            if (!$order) throw new RuntimeException('Order not found.');
            $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            if ((int) ($state['candle_gap']['time'] ?? 0) !== $missing) throw new RuntimeException('The candle warning has changed.');
            $state['ignored_candle_gaps'] = array_values(array_unique([...($state['ignored_candle_gaps'] ?? []), $missing]));
            unset($state['candle_gap']);
            DB::table('chart_simulated_orders')->where('id', $orderId)->update(['state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        });
    }
}
