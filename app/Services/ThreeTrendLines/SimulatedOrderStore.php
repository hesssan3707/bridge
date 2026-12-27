<?php

namespace App\Services\ThreeTrendLines;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SimulatedOrderStore
{
    private static function floorQuantity(float $quantity): float
    {
        $scaled = $quantity * 100;
        return floor($scaled + 2 * PHP_FLOAT_EPSILON * max(1, abs($scaled))) / 100;
    }

    private static function floorPendingEntries(array $state): array
    {
        foreach ($state['entries'] as &$entry) {
            if (($entry['status'] ?? 'pending') !== 'pending') continue;
            $entry['quantity'] = self::floorQuantity((float) $entry['quantity']);
            if ($entry['quantity'] <= 0) $entry['score_disabled'] = true;
        }
        unset($entry);
        return $state;
    }

    public function snapshot(int $userId): array
    {
        $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->first();
        if (!$account) {
            return ['balance' => 1000.0, 'orders' => [], 'history' => []];
        }
        $orders = DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('status', 'open')->orderBy('id')->get();
        $history = DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('status', '!=', 'open')->orderByDesc('id')->get();
        return [
            'balance' => (float) $account->balance,
            'history' => $history->map(static function ($order) {
                return ['id' => $order->id, 'symbol' => $order->symbol, 'side' => $order->side, 'status' => $order->status,
                    'risk_percent' => (float) $order->risk_percent, 'state' => json_decode($order->state, true, 512, JSON_THROW_ON_ERROR), 'updated_at' => $order->updated_at];
            })->all(),
            'orders' => $orders->map(static function ($order) {
                $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
                if (!empty($state['independent']) && !isset($state['drawing_updated_at']) && $order->created_at) {
                    $state['drawing_updated_at'] = \Carbon\Carbon::parse($order->created_at)->valueOf();
                }
                return ['id' => $order->id, 'trend_line_id' => $order->trend_line_id, 'symbol' => $order->symbol,
                    'side' => $order->side, 'risk_percent' => (float) $order->risk_percent, 'state' => $state];
            })->all(),
        ];
    }

    public function createIndependent(int $userId, string $symbol, string $side, float $risk, ?float $defaultRisk, float $price, float $entry, float $stopLoss, float $takeProfit, int $startTime, int $endTime, string $timeframe, string $exchange, int $lastCandleTime, float $makerFee, float $takerFee, array $scoreDetails, int $strategy = 1): array
    {
        $score = $scoreDetails['score'] ?? null;
        if (!in_array($side, ['buy', 'sell'], true) || !is_finite($risk) || $risk < 0.1 || ($defaultRisk === null && $risk > 10)
            || !is_finite($price) || $price <= 0 || !is_finite($entry) || !is_finite($stopLoss) || !is_finite($takeProfit)
            || $entry <= 0 || $stopLoss <= 0 || $takeProfit <= 0 || $startTime < 1 || $endTime <= $startTime
            || !$timeframe || !$exchange || $lastCandleTime < 0 || !is_numeric($score) || !is_finite((float) $score) || $score < 0
            || ($side === 'buy' ? !($stopLoss < $entry && $entry < $takeProfit) : !($takeProfit < $entry && $entry < $stopLoss))) {
            throw new InvalidArgumentException('Invalid independent order.');
        }

        return DB::transaction(function () use ($userId, $symbol, $side, $risk, $defaultRisk, $price, $entry, $stopLoss, $takeProfit, $startTime, $endTime, $timeframe, $exchange, $lastCandleTime, $makerFee, $takerFee, $scoreDetails, $score, $strategy) {
            if (!DB::table('users')->where('id', $userId)->lockForUpdate()->first()) throw new InvalidArgumentException('User not found.');
            DB::table('chart_simulated_accounts')->insertOrIgnore(['user_id' => $userId, 'balance' => 1000, 'created_at' => now(), 'updated_at' => now()]);
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->lockForUpdate()->first();
            $previous = DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('status', 'open')->orderBy('id')->pluck('risk_percent')->all();
            $budget = app(ZoneRiskBudget::class)->calculate((float) $account->balance, $previous, $defaultRisk);
            if ($risk > $budget['max_next_risk_percent'] + 0.00000001) throw new InvalidArgumentException('Order risk limit exceeded.');
            $sizing = app(ZoneOrderSizing::class)->calculateAllocated([['price' => $entry, 'volume' => 100]], $stopLoss, $takeProfit, $budget['remaining_balance'], $risk, $makerFee, $takerFee);
            $effectiveRisk = round(app(ZoneScoreRisk::class)->effective($risk, (float) $score, 30 - $budget['total_risk_percent']), 4);
            $quantity = self::floorQuantity($sizing['quantity'] * $effectiveRisk / $risk);
            $state = [
                'independent' => true, 'strategy' => $strategy, 'side' => $side, 'status' => 'open', 'start_time' => $startTime, 'initial_start_time' => $startTime, 'end_time' => $endTime, 'drawing_updated_at' => now()->valueOf(),
                'stop_loss' => $stopLoss, 'take_profit' => $takeProfit, 'timeframe' => $timeframe, 'exchange' => $exchange,
                'last_candle_time' => $lastCandleTime, 'tracking_timeframe' => '1m', 'first_candle_pending' => true, 'score_candle_time' => null, 'maker_fee' => $makerFee, 'taker_fee' => $takerFee,
                'entry_fees_paid' => 0, 'base_risk_percent' => $risk, 'score' => (float) $score, 'score_details' => $scoreDetails,
                'risk_balance' => $budget['remaining_balance'], 'score_revision' => 0, 'entries' => [[
                    'price' => $entry, 'quantity' => $quantity, 'status' => 'pending',
                    'score_base_quantity' => $sizing['quantity'], 'score_disabled' => $quantity <= 0,
                ]],
            ];
            $id = DB::table('chart_simulated_orders')->insertGetId([
                'account_id' => $account->id, 'trend_line_id' => null, 'symbol' => $symbol, 'side' => $side,
                'status' => 'open', 'risk_percent' => $effectiveRisk, 'risk_amount' => $budget['remaining_balance'] * $effectiveRisk / 100,
                'last_price' => $price, 'state' => json_encode($state, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return ['id' => $id, 'state' => $state];
        });
    }

    public function updateIndependent(int $userId, int $orderId, float $entry, float $stopLoss, float $takeProfit, int $startTime, int $endTime, array $scoreDetails, ?string $side = null, ?int $currentCandleTime = null): array
    {
        return DB::transaction(function () use ($userId, $orderId, $entry, $stopLoss, $takeProfit, $startTime, $endTime, $scoreDetails, $side, $currentCandleTime) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->lockForUpdate()->first();
            if (!$account) throw new InvalidArgumentException('Simulated account not found.');
            $order = DB::table('chart_simulated_orders')->where('id', $orderId)->where('account_id', $account->id)->where('status', 'open')->lockForUpdate()->first();
            if (!$order) throw new InvalidArgumentException('Simulated order not found.');
            $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            if (empty($state['independent']) || count($state['entries'] ?? []) !== 1 || ($state['entries'][0]['status'] ?? null) !== 'pending') throw new InvalidArgumentException('Only pending independent orders can be edited.');
            $initialStart = (int) ($state['initial_start_time'] ?? $state['start_time']);
            $earliest = min($initialStart, $currentCandleTime ?? (int) ($state['last_candle_time'] ?? $initialStart));
            $earliest = max($earliest, (int) ($state['consumed_until'] ?? 0));
            if ($startTime < $earliest) throw new InvalidArgumentException('Order cannot be moved before its creation time or current candle.');
            if ($startTime < 1 || $endTime <= $startTime || !is_numeric($scoreDetails['score'] ?? null) || !is_finite((float) $scoreDetails['score']) || $scoreDetails['score'] < 0) throw new InvalidArgumentException('Invalid order geometry or score.');
            $risk = (float) $state['base_risk_percent'];
            $balance = (float) $state['risk_balance'];
            $sizing = app(ZoneOrderSizing::class)->calculateAllocated([['price' => $entry, 'volume' => 100]], $stopLoss, $takeProfit, $balance, $risk, (float) $state['maker_fee'], (float) $state['taker_fee']);
            $side ??= $state['side'];
            if (!in_array($side, ['buy', 'sell'], true) || $sizing['side'] !== $side || ($side === 'buy' ? $takeProfit <= $entry : $takeProfit >= $entry)) throw new InvalidArgumentException('Order direction does not match its levels.');
            $otherRisk = (float) DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('status', 'open')->where('id', '!=', $orderId)->sum('risk_percent');
            $effective = round(app(ZoneScoreRisk::class)->effective($risk, (float) $scoreDetails['score'], 30 - $otherRisk), 4);
            $quantity = self::floorQuantity($sizing['quantity'] * $effective / $risk);
            $state['start_time'] = $startTime;
            $state['drawing_updated_at'] = now()->valueOf();
            $state['initial_start_time'] = $initialStart;
            $state['side'] = $side;
            $state['end_time'] = $endTime;
            $state['stop_loss'] = $stopLoss;
            $state['take_profit'] = $takeProfit;
            $state['score'] = (float) $scoreDetails['score'];
            $state['score_details'] = $scoreDetails;
            $state['score_candle_time'] = null;
            $state['score_revision'] = (int) ($state['score_revision'] ?? 0) + 1;
            $state['entries'][0] = ['price' => $entry, 'quantity' => $quantity, 'status' => 'pending', 'score_base_quantity' => $sizing['quantity'], 'score_disabled' => $quantity <= 0];
            DB::table('chart_simulated_orders')->where('id', $orderId)->update([
                'side' => $side, 'risk_percent' => $effective, 'risk_amount' => $balance * $effective / 100,
                'state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ]);
            return $state;
        });
    }

    public function refreshIndependentScore(int $userId, int $orderId, int $revision, array $expected, array $details): array
    {
        return DB::transaction(function () use ($userId, $orderId, $revision, $expected, $details) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->lockForUpdate()->first();
            if (!$account) throw new InvalidArgumentException('Simulated account not found.');
            $order = DB::table('chart_simulated_orders')->where('id', $orderId)->where('account_id', $account->id)->where('status', 'open')->lockForUpdate()->first();
            if (!$order) throw new InvalidArgumentException('Simulated order not found.');
            $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            if (empty($state['independent']) || count($state['entries'] ?? []) !== 1 || (int) ($state['score_revision'] ?? 0) !== $revision
                || $order->symbol !== $expected['symbol'] || $state['timeframe'] !== $expected['timeframe']
                || $state['exchange'] !== $expected['exchange'] || (int) ($state['strategy'] ?? 1) !== (int) $expected['strategy']
                || $state['side'] !== $expected['side'] || (float) $state['entries'][0]['price'] !== (float) $expected['entry']
                || (float) $state['stop_loss'] !== (float) $expected['stop_loss'] || (float) $state['take_profit'] !== (float) $expected['take_profit']) {
                throw new InvalidArgumentException('Order changed while calculating its score.');
            }
            $score = $details['score'] ?? null;
            if (!is_numeric($score) || !is_finite((float) $score) || $score < 0) throw new InvalidArgumentException('Invalid order score.');
            $risk = (float) $state['base_risk_percent'];
            $balance = (float) $state['risk_balance'];
            if ($risk <= 0 || $balance <= 0) throw new InvalidArgumentException('Original risk balance is unavailable.');
            $otherRisk = (float) DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('status', 'open')->where('id', '!=', $orderId)->sum('risk_percent');
            $effective = round(app(ZoneScoreRisk::class)->effective($risk, (float) $score, 30 - $otherRisk), 4);
            $this->refreshPendingFees($state, $expected['fees'] ?? null);
            $entry = &$state['entries'][0];
            $filledRisk = 0.0;
            if (($entry['status'] ?? null) === 'pending') {
                $entry['quantity'] = self::floorQuantity((float) $entry['score_base_quantity'] * $effective / $risk);
                $entry['score_disabled'] = $entry['quantity'] <= 0;
            } elseif (($entry['status'] ?? null) === 'filled') {
                $unitRisk = abs((float) $entry['price'] - (float) $state['stop_loss']) + (float) $entry['price'] * (float) $state['maker_fee'] + (float) $state['stop_loss'] * (float) $state['taker_fee'];
                $filledRisk = $unitRisk * (float) $entry['quantity'];
            }
            unset($entry);
            $state['score'] = (float) $score;
            $state['score_details'] = $details;
            $state['score_candle_time'] = null;
            $state['score_revision'] = $revision + 1;
            DB::table('chart_simulated_orders')->where('id', $orderId)->update([
                'risk_percent' => max($effective, $filledRisk * 100 / $balance),
                'risk_amount' => max($balance * $effective / 100, $filledRisk),
                'state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ]);
            return $state;
        });
    }

    public function create(int $userId, int $zoneId, string $symbol, string $side, float $risk, ?float $defaultRisk, float $price, float $stopLoss, float $takeProfit, array $entries, ?string $timeframe = null, ?string $exchange = null, ?int $lastCandleTime = null, float $makerFee = 0, float $takerFee = 0, float $score = 5): array
    {
        if (!in_array($side, ['buy', 'sell'], true) || !is_finite($price) || $price <= 0 || !is_finite($risk) || $risk < 0.1) {
            throw new InvalidArgumentException('Invalid simulated order.');
        }

        return DB::transaction(function () use ($userId, $zoneId, $symbol, $side, $risk, $defaultRisk, $price, $stopLoss, $takeProfit, $entries, $timeframe, $exchange, $lastCandleTime, $makerFee, $takerFee, $score) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            $zone = DB::table('strategy_trend_lines')->where('id', $zoneId)->where('user_id', $userId)->where('symbol', $symbol)->where('shape_type', 'trade_zone')->lockForUpdate()->first();
            if (!$zone) {
                throw new InvalidArgumentException('Trade zone not found.');
            }
            $lower = min((float) $zone->start_price, (float) $zone->end_price);
            $upper = max((float) $zone->start_price, (float) $zone->end_price);
            DB::table('chart_simulated_accounts')->insertOrIgnore(['user_id' => $userId, 'balance' => 1000, 'created_at' => now(), 'updated_at' => now()]);
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->lockForUpdate()->first();
            if (DB::table('chart_simulated_orders')->where('trend_line_id', $zoneId)->exists()) {
                throw new InvalidArgumentException('This zone already has an order.');
            }
            $previous = DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('status', 'open')->orderBy('id')->pluck('risk_percent')->all();
            $budget = app(ZoneRiskBudget::class)->calculate((float) $account->balance, $previous, $defaultRisk);
            if ($risk > $budget['max_next_risk_percent'] + 0.00000001) {
                throw new InvalidArgumentException('Directional risk limit exceeded.');
            }
            $entries = app(ZoneEntryConfiguration::class)->validate($entries, $lower, $upper, $risk, $budget['max_next_risk_percent']);
            $effectiveRisk = round(app(ZoneScoreRisk::class)->effective($risk, $score, 30 - $budget['total_risk_percent']), 4);
            if ($effectiveRisk <= 0) throw new InvalidArgumentException('The zone score does not permit an order.');
            $sizing = app(ZoneOrderSizing::class)->calculateAllocated($entries, $stopLoss, $takeProfit, $budget['remaining_balance'], $effectiveRisk, $makerFee, $takerFee);
            if ($sizing['side'] !== $side) {
                throw new InvalidArgumentException('Order direction does not match its stop loss.');
            }
            $state = ['side' => $side, 'status' => 'open', 'stop_loss' => $stopLoss, 'take_profit' => $takeProfit, 'timeframe' => $timeframe, 'exchange' => $exchange, 'last_candle_time' => $lastCandleTime, 'maker_fee' => $makerFee, 'taker_fee' => $takerFee, 'entry_fees_paid' => 0, 'base_risk_percent' => $risk, 'score' => $score, 'risk_balance' => $budget['remaining_balance'], 'entries' => array_map(static function ($entry) use ($risk, $effectiveRisk) {
                $baseQuantity = $entry['quantity'] * $risk / $effectiveRisk;
                $entry['quantity'] = self::floorQuantity($entry['quantity']);
                return $entry + ['status' => 'pending', 'score_base_quantity' => $baseQuantity, 'score_disabled' => $entry['quantity'] <= 0];
            }, $sizing['entries'])];
            $id = DB::table('chart_simulated_orders')->insertGetId([
                'account_id' => $account->id, 'trend_line_id' => $zoneId, 'symbol' => $symbol, 'side' => $side,
                'status' => 'open', 'risk_percent' => $effectiveRisk, 'risk_amount' => $budget['remaining_balance'] * $effectiveRisk / 100,
                'last_price' => $price, 'state' => json_encode($state, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return ['id' => $id, 'state' => $state];
        });
    }

    public function close(int $userId, int $orderId, float $price): array
    {
        return $this->change($userId, $orderId, static fn ($engine, $state) => $engine->close($state, $price), $price);
    }

    public function advanceCandle(int $userId, int $orderId, array $candle): array
    {
        return DB::transaction(function () use ($userId, $orderId, $candle) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->lockForUpdate()->first();
            if (!$account) throw new InvalidArgumentException('Simulated account not found.');
            $order = DB::table('chart_simulated_orders')->where('id', $orderId)->where('account_id', $account->id)->lockForUpdate()->first();
            if (!$order) throw new InvalidArgumentException('Simulated order not found.');
            $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            $time = (int) ($candle['time'] ?? 0);
            if ($order->status !== 'open' || $time <= (int) ($state['last_candle_time'] ?? 0)) return $state;
            if (!empty($state['independent']) && (int) ($state['score_candle_time'] ?? 0) !== $time) {
                throw new InvalidArgumentException('A current candle score is required before execution.');
            }
            $previousFees = (float) ($state['entry_fees_paid'] ?? 0);
            $state = app(SimulatedZoneOrders::class)->advanceCandle(self::floorPendingEntries($state), $candle);
            $state['last_candle_time'] = $time;
            DB::table('chart_simulated_orders')->where('id', $orderId)->update(['status' => $state['status'], 'last_price' => (float) $candle['close'], 'state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            $this->settle($account, $state, $previousFees);
            return $state;
        });
    }

    public function advanceIndependentCandle(int $userId, int $orderId, array $candle, array $zones, array $trendZones, array $news, ?array $fees = null): array
    {
        return DB::transaction(function () use ($userId, $orderId, $candle, $zones, $trendZones, $news, $fees) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->lockForUpdate()->first();
            if (!$account) throw new InvalidArgumentException('Simulated account not found.');
            $order = DB::table('chart_simulated_orders')->where('id', $orderId)->where('account_id', $account->id)->lockForUpdate()->first();
            if (!$order) throw new InvalidArgumentException('Simulated order not found.');
            $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            if (empty($state['independent']) || count($state['entries'] ?? []) !== 1) throw new InvalidArgumentException('Independent order required.');
            if (!empty($state['candle_gap']) || !empty($state['candle_outage'])) return $state;
            $time = (int) ($candle['time'] ?? 0);
            $cursor = (int) ($state['last_candle_time'] ?? 0);
            if ($order->status !== 'open' || $time < $cursor || ($time === $cursor && empty($state['first_candle_pending']))) return $state;
            if (!preg_match('/^(\d+)([mhdw])$/i', $state['timeframe'] ?? '', $matches)) throw new InvalidArgumentException('Invalid order timeframe.');
            $analysisDuration = (int) $matches[1] * ['m' => 60, 'h' => 3600, 'd' => 86400, 'w' => 604800][strtolower($matches[2])];
            if ($analysisDuration <= 0) throw new InvalidArgumentException('Invalid order timeframe.');
            $duration = 60;
            if (($state['entries'][0]['status'] ?? null) === 'pending' && $time >= (int) $state['end_time']) {
                return $this->expireIndependentOrder($orderId, $state, $candle);
            }
            $otherRisk = (float) DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('status', 'open')->where('id', '!=', $orderId)->sum('risk_percent');
            $baseRisk = (float) $state['base_risk_percent'];
            $riskBalance = (float) $state['risk_balance'];
            if ($riskBalance <= 0 || $baseRisk <= 0) throw new InvalidArgumentException('Original risk balance is unavailable.');
            $this->refreshPendingFees($state, $fees);
            [$effective, $filledRisk] = $this->scoreIndependentState($state, $zones, $trendZones, $news, $time, $analysisDuration, $otherRisk);
            $state['score_candle_time'] = $time;
            $state['score_revision'] = (int) ($state['score_revision'] ?? 0) + 1;
            $previousFees = (float) ($state['entry_fees_paid'] ?? 0);
            if (($state['entries'][0]['status'] ?? null) !== 'pending' || $time + $duration > (int) $state['start_time']) {
                $state = app(SimulatedZoneOrders::class)->advanceCandle($state, $candle);
            }
            $state['last_candle_time'] = $time;
            unset($state['first_candle_pending']);
            if (($state['entries'][0]['status'] ?? null) === 'pending' && $time + $duration > (int) $state['start_time']) {
                $remainingStart = min((int) $state['end_time'], $time + $duration);
                if ($remainingStart >= (int) $state['end_time']) {
                    return $this->expireIndependentOrder($orderId, $state, $candle);
                }
                $state['start_time'] = $remainingStart;
                $state['consumed_until'] = $remainingStart;
                [$effective, $filledRisk] = $this->scoreIndependentState($state, $zones, $trendZones, $news, $time + $duration, $analysisDuration, $otherRisk);
            }
            DB::table('chart_simulated_orders')->where('id', $orderId)->update([
                'status' => $state['status'], 'last_price' => (float) $candle['close'],
                'risk_percent' => max($effective, $filledRisk * 100 / $riskBalance),
                'risk_amount' => max($riskBalance * $effective / 100, $filledRisk),
                'state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ]);
            $this->settle($account, $state, $previousFees);
            return $state;
        });
    }

    private function expireIndependentOrder(int $orderId, array $state, array $candle): array
    {
        $state['status'] = 'expired';
        $state['entries'][0]['status'] = 'cancelled';
        $state['last_candle_time'] = (int) $candle['time'];
        unset($state['first_candle_pending']);
        DB::table('chart_simulated_orders')->where('id', $orderId)->update([
            'status' => 'expired', 'risk_percent' => 0, 'risk_amount' => 0,
            'last_price' => (float) $candle['close'], 'state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now(),
        ]);
        return $state;
    }

    private function refreshPendingFees(array &$state, ?array $fees): void
    {
        if (($state['entries'][0]['status'] ?? null) !== 'pending' || $fees === null) return;
        foreach (['maker', 'taker'] as $type) {
            if (!isset($fees[$type]) || !is_numeric($fees[$type]) || !is_finite((float) $fees[$type]) || (float) $fees[$type] < 0) throw new InvalidArgumentException('Invalid exchange fees.');
        }
        $state['maker_fee'] = (float) $fees['maker'];
        $state['taker_fee'] = (float) $fees['taker'];
        $sizing = app(ZoneOrderSizing::class)->calculateAllocated(
            [['price' => $state['entries'][0]['price'], 'volume' => 100]], (float) $state['stop_loss'], (float) $state['take_profit'],
            (float) $state['risk_balance'], (float) $state['base_risk_percent'], $state['maker_fee'], $state['taker_fee']
        );
        $state['entries'][0]['score_base_quantity'] = $sizing['quantity'];
    }

    private function scoreIndependentState(array &$state, array $zones, array $trendZones, array $news, int $time, int $analysisDuration, float $otherRisk): array
    {
        $entry = &$state['entries'][0];
        $zoneTime = intdiv($time, $analysisDuration) * $analysisDuration;
        $details = app(OrderScore::class)->evaluate([
            'side' => $state['side'], 'entry' => $entry['price'], 'stop_loss' => $state['stop_loss'], 'take_profit' => $state['take_profit'], 'start_time' => $state['start_time'],
        ], app(OrderTradeZones::class)->beforeCandle($zones, $zoneTime), $trendZones, $news, $time, ['maker' => $state['maker_fee'], 'taker' => $state['taker_fee']]);
        $baseRisk = (float) $state['base_risk_percent'];
        $effective = round(app(ZoneScoreRisk::class)->effective($baseRisk, (float) $details['score'], 30 - $otherRisk), 4);
        $filledRisk = 0.0;
        if (($entry['status'] ?? 'pending') === 'filled') {
            $unitRisk = abs((float) $entry['price'] - (float) $state['stop_loss']) + (float) $entry['price'] * (float) $state['maker_fee'] + (float) $state['stop_loss'] * (float) $state['taker_fee'];
            $filledRisk = $unitRisk * (float) $entry['quantity'];
        } elseif (($entry['status'] ?? 'pending') === 'pending') {
            $entry['quantity'] = self::floorQuantity((float) $entry['score_base_quantity'] * $effective / $baseRisk);
            $entry['score_disabled'] = $entry['quantity'] <= 0;
        }
        unset($entry);
        $state['score'] = $details['score'];
        $state['score_details'] = $details;
        return [$effective, $filledRisk];
    }

    private function change(int $userId, int $orderId, callable $operation, float $price): array
    {
        return DB::transaction(function () use ($userId, $orderId, $operation, $price) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->lockForUpdate()->first();
            if (!$account) {
                throw new InvalidArgumentException('Simulated account not found.');
            }
            $order = DB::table('chart_simulated_orders')->where('id', $orderId)->where('account_id', $account->id)->lockForUpdate()->first();
            if (!$order) {
                throw new InvalidArgumentException('Simulated order not found.');
            }
            $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            if ($order->status !== 'open') {
                return $state;
            }
            $previousFees = (float) ($state['entry_fees_paid'] ?? 0);
            $state = $operation(app(SimulatedZoneOrders::class), self::floorPendingEntries($state), (float) $order->last_price);
            DB::table('chart_simulated_orders')->where('id', $orderId)->update(['status' => $state['status'], 'last_price' => $price, 'state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            $this->settle($account, $state, $previousFees);
            return $state;
        });
    }

    private function settle($account, array $state, float $previousFees): void
    {
        $entryFees = (float) ($state['entry_fees_paid'] ?? 0);
        $delta = $previousFees - $entryFees;
        if ($state['status'] === 'closed') $delta += (float) $state['realized_profit'] + $entryFees;
        if ($delta != 0.0) DB::table('chart_simulated_accounts')->where('id', $account->id)->update(['balance' => (float) $account->balance + $delta, 'updated_at' => now()]);
    }

}
