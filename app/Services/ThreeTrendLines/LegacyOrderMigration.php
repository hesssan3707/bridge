<?php

namespace App\Services\ThreeTrendLines;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class LegacyOrderMigration
{
    public function run(): array
    {
        $migrated = 0;
        $skipped = [];
        $ids = DB::table('chart_simulated_orders')->whereNotNull('trend_line_id')->where('status', 'open')->orderBy('id')->pluck('id');
        foreach ($ids as $id) {
            try {
                $migrated += DB::transaction(fn () => $this->migrateOrder((int) $id));
            } catch (Throwable $exception) {
                $skipped[(int) $id] = $exception->getMessage();
            }
        }
        return ['migrated' => $migrated, 'skipped' => $skipped];
    }

    private function migrateOrder(int $id): int
    {
        $order = DB::table('chart_simulated_orders')->where('id', $id)->lockForUpdate()->first();
        if (!$order || $order->trend_line_id === null || $order->status !== 'open') return 0;
        $zone = DB::table('strategy_trend_lines')->where('id', $order->trend_line_id)->first();
        $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
        $entries = array_values(array_filter($state['entries'] ?? [], static fn ($entry) => in_array($entry['status'] ?? 'pending', ['pending', 'filled'], true)));
        if (!$zone || !$entries || empty($state['exchange']) || empty($state['timeframe']) || !isset($state['last_candle_time'])
            || empty($state['base_risk_percent']) || empty($state['risk_balance']) || !isset($state['stop_loss'], $state['take_profit'])) {
            throw new InvalidArgumentException('Missing zone, entry, risk, exchange or candle history.');
        }
        $start = min((int) $zone->start_time, (int) $zone->end_time);
        $end = max((int) $zone->start_time, (int) $zone->end_time);
        if ($start < 1 || $end <= $start) throw new InvalidArgumentException('Invalid order width.');
        $maker = (float) ($state['maker_fee'] ?? 0);
        $taker = (float) ($state['taker_fee'] ?? 0);
        $entryFees = array_sum(array_map(static fn ($entry) => (float) ($entry['entry_fee'] ?? 0), $entries));
        if (abs($entryFees - (float) ($state['entry_fees_paid'] ?? 0)) > 0.00000001) {
            throw new InvalidArgumentException('Paid entry fees cannot be allocated unambiguously.');
        }
        $weights = [];
        foreach ($entries as $entry) {
            $price = (float) ($entry['price'] ?? 0);
            $quantity = (float) ($entry['quantity'] ?? 0);
            $baseQuantity = (float) ($entry['score_base_quantity'] ?? $quantity);
            if ($price <= 0 || $baseQuantity <= 0 || $quantity < 0 || ($order->side === 'buy'
                ? !((float) $state['stop_loss'] < $price && $price < (float) $state['take_profit'])
                : !((float) $state['take_profit'] < $price && $price < (float) $state['stop_loss']))) {
                throw new InvalidArgumentException('Entry geometry or base quantity is unavailable.');
            }
            $weights[] = $baseQuantity * (abs($price - (float) $state['stop_loss']) + $price * $maker + (float) $state['stop_loss'] * $taker);
        }
        $weightTotal = array_sum($weights);
        if ($weightTotal <= 0) throw new InvalidArgumentException('Entry risk allocation is unavailable.');
        $first = true;
        foreach ($entries as $index => $entry) {
            $share = $weights[$index] / $weightTotal;
            $entryState = $state;
            $entryState['independent'] = true;
            $entryState['strategy'] = (int) ($zone->strategy_id ?? 1);
            $entryState['start_time'] = $start;
            $entryState['end_time'] = $end;
            $entryState['legacy_order_id'] = $id;
            $entryState['base_risk_percent'] = (float) $state['base_risk_percent'] * $share;
            $entryState['score_candle_time'] = null;
            $entryState['score_revision'] = 0;
            $entryState['entry_fees_paid'] = (float) ($entry['entry_fee'] ?? 0);
            $entry['score_base_quantity'] = (float) ($entry['score_base_quantity'] ?? $entry['quantity']);
            $riskAmount = 0.0;
            if (($entry['status'] ?? 'pending') === 'pending') {
                $entry['quantity'] = 0;
                $entry['score_disabled'] = true;
                $entryState['score'] = 0;
                unset($entryState['score_details']);
            } else {
                $riskAmount = (float) $entry['quantity'] * ($weights[$index] / $entry['score_base_quantity']);
            }
            $entryState['entries'] = [$entry];
            $values = ['trend_line_id' => null, 'risk_amount' => $riskAmount,
                'risk_percent' => $riskAmount * 100 / (float) $state['risk_balance'],
                'state' => json_encode($entryState, JSON_THROW_ON_ERROR), 'updated_at' => now()];
            if ($first) {
                DB::table('chart_simulated_orders')->where('id', $id)->update($values);
                $first = false;
            } else {
                DB::table('chart_simulated_orders')->insert($values + [
                    'account_id' => $order->account_id, 'symbol' => $order->symbol, 'side' => $order->side,
                    'status' => 'open', 'last_price' => $order->last_price, 'created_at' => $order->created_at,
                ]);
            }
        }
        return count($entries);
    }
}
