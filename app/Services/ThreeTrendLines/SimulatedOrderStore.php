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

    public function hasFilledZone(int $zoneId): bool
    {
        $order = DB::table('chart_simulated_orders')->where('trend_line_id', $zoneId)->where('status', 'open')->first();
        if (!$order) return false;
        $state = json_decode($order->state ?? '', true);
        if (!is_array($state) || !isset($state['entries'])) return true;
        return app(SimulatedZoneOrders::class)->openQuantity($state) > 0;
    }

    public function discardPendingZone(int $zoneId): void
    {
        $order = DB::table('chart_simulated_orders')->where('trend_line_id', $zoneId)->where('status', 'open')->lockForUpdate()->first();
        if (!$order) return;
        $state = json_decode($order->state ?? '', true);
        if (!is_array($state) || !isset($state['entries']) || app(SimulatedZoneOrders::class)->openQuantity($state) > 0) {
            throw new InvalidArgumentException('An active simulated order prevents editing these settings.');
        }
        DB::table('chart_simulated_orders')->where('id', $order->id)->delete();
    }

    public function snapshot(int $userId): array
    {
        $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->first();
        if (!$account) {
            return ['balance' => 1000.0, 'orders' => []];
        }
        $orders = DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('status', 'open')->orderBy('id')->get();
        return [
            'balance' => (float) $account->balance,
            'orders' => $orders->map(static fn ($order) => [
                'id' => $order->id, 'trend_line_id' => $order->trend_line_id, 'symbol' => $order->symbol,
                'side' => $order->side, 'risk_percent' => (float) $order->risk_percent,
                'state' => json_decode($order->state, true, 512, JSON_THROW_ON_ERROR),
            ])->all(),
        ];
    }

    public function create(int $userId, int $zoneId, string $symbol, string $side, float $risk, ?float $defaultRisk, float $price, float $stopLoss, float $takeProfit, array $entries, ?string $timeframe = null, ?string $exchange = null, ?int $lastCandleTime = null, float $makerFee = 0, float $takerFee = 0, float $score = 5): array
    {
        if (!in_array($side, ['buy', 'sell'], true) || !is_finite($price) || $price <= 0 || !is_finite($risk) || $risk < 0.1) {
            throw new InvalidArgumentException('Invalid simulated order.');
        }

        return DB::transaction(function () use ($userId, $zoneId, $symbol, $side, $risk, $defaultRisk, $price, $stopLoss, $takeProfit, $entries, $timeframe, $exchange, $lastCandleTime, $makerFee, $takerFee, $score) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            if (!app(ChartTradingSessions::class)->enabled($userId)) {
                throw new InvalidArgumentException('Orders are disabled.');
            }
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
            $previous = DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('side', $side)->where('status', 'open')->orderBy('id')->pluck('risk_percent')->all();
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

    public function advance(int $userId, int $orderId, float $price): array
    {
        return $this->change($userId, $orderId, static fn ($engine, $state, $previous) => $engine->advance($state, $previous, $price), $price, true);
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
            $previousFees = (float) ($state['entry_fees_paid'] ?? 0);
            if (!app(ChartTradingSessions::class)->enabled($userId)) return $state;
            $state = app(SimulatedZoneOrders::class)->advanceCandle(self::floorPendingEntries($state), $candle);
            $state['last_candle_time'] = $time;
            DB::table('chart_simulated_orders')->where('id', $orderId)->update(['status' => $state['status'], 'last_price' => (float) $candle['close'], 'state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            $this->settle($account, $state, $previousFees);
            return $state;
        });
    }

    private function change(int $userId, int $orderId, callable $operation, float $price, bool $automatic = false): array
    {
        return DB::transaction(function () use ($userId, $orderId, $operation, $price, $automatic) {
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
            if ($automatic && !app(ChartTradingSessions::class)->enabled($userId)) return $state;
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

    public function applyScore(int $userId, int $zoneId, float $baseRisk, float $score): void
    {
        DB::transaction(function () use ($userId, $zoneId, $baseRisk, $score) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            $account = DB::table('chart_simulated_accounts')->where('user_id', $userId)->lockForUpdate()->first();
            if (!$account) return;
            $order = DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('trend_line_id', $zoneId)->where('status', 'open')->lockForUpdate()->first();
            if (!$order) return;
            $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            $oldRisk = (float) $order->risk_percent;
            $oldBase = (float) ($state['base_risk_percent'] ?? $oldRisk);
            $riskBalance = (float) ($state['risk_balance'] ?? ($oldRisk > 0 ? (float) $order->risk_amount * 100 / $oldRisk : 0));
            if ($oldBase <= 0 || $riskBalance <= 0) throw new InvalidArgumentException('Original risk balance is unavailable.');
            $otherRisk = (float) DB::table('chart_simulated_orders')->where('account_id', $account->id)->where('side', $order->side)->where('status', 'open')->where('id', '!=', $order->id)->sum('risk_percent');
            $effective = round(app(ZoneScoreRisk::class)->effective($baseRisk, $score, 30 - $otherRisk), 4);
            $filledRisk = 0.0;
            $pendingRisk = 0.0;
            foreach ($state['entries'] as &$entry) {
                $status = $entry['status'] ?? 'pending';
                if (!in_array($status, ['pending', 'filled'], true)) continue;
                $unitRisk = abs((float) $entry['price'] - (float) $state['stop_loss']) + (float) $entry['price'] * (float) ($state['maker_fee'] ?? 0) + (float) $state['stop_loss'] * (float) ($state['taker_fee'] ?? 0);
                if ($status === 'filled') $filledRisk += $unitRisk * (float) $entry['quantity'];
                else {
                    $entry['score_base_quantity'] ??= $oldRisk > 0 ? (float) $entry['quantity'] * $oldBase / $oldRisk : 0;
                    $pendingRisk += $unitRisk * (float) $entry['score_base_quantity'] * $effective / $oldBase;
                }
            }
            unset($entry);
            $targetRisk = $riskBalance * $effective / 100;
            $pendingScale = $pendingRisk > 0 ? min(1, max(0, $targetRisk - $filledRisk) / $pendingRisk) : 0;
            foreach ($state['entries'] as &$entry) {
                if (($entry['status'] ?? 'pending') !== 'pending') continue;
                $entry['quantity'] = self::floorQuantity((float) $entry['score_base_quantity'] * $effective / $oldBase * $pendingScale);
                $entry['score_disabled'] = $entry['quantity'] <= 0;
            }
            unset($entry);
            $state['base_risk_percent'] = $baseRisk;
            $state['risk_balance'] = $riskBalance;
            $state['score'] = $score;
            $reservedRisk = max($effective, $filledRisk * 100 / $riskBalance);
            DB::table('chart_simulated_orders')->where('id', $order->id)->update([
                'risk_percent' => $reservedRisk, 'risk_amount' => max($targetRisk, $filledRisk),
                'state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ]);
        });
    }

    public function updateStopLoss(int $zoneId, float $stopLoss): void
    {
        $order = DB::table('chart_simulated_orders')->where('trend_line_id', $zoneId)->where('status', 'open')->lockForUpdate()->first();
        if (!$order) throw new InvalidArgumentException('Simulated order not found.');
        $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
        $risk = 0.0;
        $oldRisk = 0.0;
        $filled = false;
        foreach ($state['entries'] as $entry) {
            if (!in_array($entry['status'] ?? 'pending', ['filled', 'pending'], true)) continue;
            $filled = $filled || ($entry['status'] ?? 'pending') === 'filled';
            $entryPrice = (float) $entry['price'];
            if ($state['side'] === 'buy' ? $stopLoss >= $entryPrice : $stopLoss <= $entryPrice) throw new InvalidArgumentException('Stop loss must remain on the loss side of every entry.');
            $quantity = (float) $entry['quantity'];
            if (!$this->hasFilledZone($zoneId) && !empty($entry['score_disabled'])) $quantity = (float) ($entry['score_base_quantity'] ?? 0);
            $risk += ((abs($entryPrice - $stopLoss)) + $entryPrice * (float) ($state['maker_fee'] ?? 0) + $stopLoss * (float) ($state['taker_fee'] ?? 0)) * $quantity;
            $oldRisk += (abs($entryPrice - (float) $state['stop_loss']) + $entryPrice * (float) ($state['maker_fee'] ?? 0) + (float) $state['stop_loss'] * (float) ($state['taker_fee'] ?? 0)) * $quantity;
        }
        if (!is_finite($stopLoss) || $stopLoss <= 0 || $risk <= 0 || ($filled && $risk > (float) $order->risk_amount + 0.00000001)) throw new InvalidArgumentException('Stop loss exceeds the registered risk.');
        if (!$filled) {
            if ($oldRisk <= 0 || ($order->risk_amount > 0 && $oldRisk > (float) $order->risk_amount + 0.00000001)) throw new InvalidArgumentException('Original order risk is invalid.');
            foreach ($state['entries'] as &$entry) {
                if (($entry['status'] ?? 'pending') === 'pending') {
                    $entry['quantity'] = self::floorQuantity((float) $entry['quantity'] * $oldRisk / $risk);
                    $entry['score_disabled'] = $entry['quantity'] <= 0;
                    if (isset($entry['score_base_quantity'])) $entry['score_base_quantity'] *= $oldRisk / $risk;
                }
            }
            unset($entry);
        }
        $state['stop_loss'] = $stopLoss;
        DB::table('chart_simulated_orders')->where('id', $order->id)->update(['state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
    }
}
