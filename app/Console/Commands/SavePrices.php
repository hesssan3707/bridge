<?php

namespace App\Console\Commands;

use App\Models\ExchangeAvailability;
use App\Models\ManagedMarket;
use App\Models\Price;
use App\Services\BybitCandles;
use App\Services\Exchanges\BybitApiService;
use App\Services\Exchanges\WeexApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Services\DecentralizedExchanges\Candles\ReconciliationProvider;
use App\Services\DecentralizedExchanges\Providers;

class SavePrices extends Command
{
    protected $signature = 'prices:save';
    protected $description = 'Reconcile closed candles independently for each timeframe.';
    private int $totalReceived = 0;
    private int $totalSaved = 0;

    public function handle(): int
    {
        $lock = fopen(storage_path('framework/prices-save.lock'), 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock) fclose($lock);
            $this->error('Cannot acquire candle reconciliation lock.');
            return self::FAILURE;
        }

        try {
            $failed = false;
            $jobs = [];
            foreach (['bybit' => new BybitApiService(), 'weex' => new WeexApiService()] as $name => $exchange) {
                if (!ExchangeAvailability::enabled($name)) continue;
                foreach (ManagedMarket::activeSymbols() as $market) {
                    foreach (BybitCandles::DURATIONS as $frame => $duration) {
                        $jobs[] = [$exchange, $name, $market, $frame, $duration];
                    }
                }
            }
            foreach (['lighter', 'aster'] as $name) {
                if (! Providers::enabled($name) || ! ManagedMarket::activeSymbols()) continue;
                try {
                    $exchange = ReconciliationProvider::discover($name);
                    foreach (ManagedMarket::activeSymbols() as $market) {
                        if (! $exchange->supports($market)) continue;
                        foreach (BybitCandles::DURATIONS as $frame => $duration) $jobs[] = [$exchange, $name, $market, $frame, $duration];
                    }
                } catch (\Throwable $exception) {
                    $failed = true;
                    $this->error("[ERROR] {$name} market discovery: ".$exception->getMessage());
                }
            }
            $this->info(now()->format('Y-m-d H:i:s') . ' [START] Candle reconciliation: ' . count($jobs) . ' exchange/market/timeframe combinations.');
            while ($jobs) {
                $remaining = [];
                foreach ($jobs as [$exchange, $name, $market, $frame, $duration]) {
                        try {
                            if ($this->syncFrame($exchange, $name, $market, $frame, $duration)) {
                                $remaining[] = [$exchange, $name, $market, $frame, $duration];
                            }
                        } catch (\Throwable $exception) {
                            $failed = true;
                            $message = "[ERROR] {$name} {$market} {$frame}: {$exception->getMessage()}";
                            $this->error(Str::limit(preg_replace('/\s+/', ' ', $message), 300));
                            Log::error($message);
                        }
                }
                $jobs = $remaining;
            }
            $this->newLine();
            $summary = "Received {$this->totalReceived}; saved or confirmed {$this->totalSaved} candles.";
            if ($failed) $this->error("[FINISHED WITH ERRORS] {$summary} See [ERROR] lines above.");
            else $this->info("[SUCCESS] {$summary}");
            return $failed ? self::FAILURE : self::SUCCESS;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function syncFrame(BybitApiService|WeexApiService|ReconciliationProvider $api, string $exchange, string $market, string $frame, int $duration): bool
    {
        $query = Price::where('exchange', $exchange)->where('market', $market)->where('timeframe', $frame);
        $lastClosed = intdiv(time(), $duration) * $duration - $duration;
        $limit = match ($exchange) { 'weex' => 100, 'lighter', 'aster' => 500, default => 1000 };
        $key = ['exchange' => $exchange, 'market' => $market, 'timeframe' => $frame];
        $progress = DB::table('candle_reconciliation_progress')->where($key)->first();
        if ($progress) {
            $first = (clone $query)->where('timestamp', '<=', gmdate('Y-m-d H:i:s', $lastClosed))->min('timestamp');
            $first = $first ? strtotime($first . ' UTC') : null;
            if ($first === null || (int) $progress->next_end < $first) {
                DB::table('candle_reconciliation_progress')->where($key)->delete();
                $progress = null;
            } elseif ((int) $progress->target < $first) {
                DB::table('candle_reconciliation_progress')->where($key)->update(['target' => $first]);
                $progress->target = $first;
            }
        }
        if (!$progress) {
            $gap = $this->firstGap($key, $duration, $lastClosed);
            $lastSuccess = DB::table('candle_reconciliation_checks')->where($key)->value('last_success');
            if ($gap === null && $lastSuccess !== null && time() - (int) $lastSuccess < 900) {
                $this->line("[SKIP] {$exchange} {$market} {$frame}: no gap and last successful check was less than 15 minutes ago.");
                return false;
            }
            $unconfirmed = (clone $query)->where('is_confirmed', false)->where('timestamp', '<=', gmdate('Y-m-d H:i:s', $lastClosed))->min('timestamp');
            $hasHistory = (clone $query)->where('timestamp', '<=', gmdate('Y-m-d H:i:s', $lastClosed))->exists();
            $target = $gap ?? ($hasHistory ? $lastClosed : max(0, $lastClosed - ($limit - 1) * $duration));
            if ($unconfirmed) $target = min($target, strtotime($unconfirmed . ' UTC'));
            DB::table('candle_reconciliation_progress')->insert($key + ['target' => $target, 'next_end' => $lastClosed]);
            $end = $lastClosed;
        } else {
            $target = (int) $progress->target;
            $end = (int) $progress->next_end;
        }
        while ($end >= $target) {
            if (!(in_array($exchange, ['lighter', 'aster'], true) ? Providers::enabled($exchange) : ExchangeAvailability::enabled($exchange)) || !ManagedMarket::where('symbol', $market)->where('is_active', true)->exists()) {
                throw new \RuntimeException('Exchange or market disabled during synchronization.');
            }
            $start = max($target, $end - ($limit - 1) * $duration);
            for ($attempt = 1; ; $attempt++) {
                try {
                    $response = $api->getKlinesInRange($market, $frame, $start, $end + $duration - 1, $limit);
                    break;
                } catch (\Throwable $exception) {
                    if ($exchange !== 'bybit' || !str_contains($exception->getMessage(), 'Code: 10006') || $attempt >= 3) throw $exception;
                    $this->warn("[RETRY] {$exchange} {$market} {$frame}: exchange rate limit; retrying in {$attempt} seconds.");
                    sleep($attempt);
                }
            }
            usleep(150000);
            $received = count($response['list'] ?? []);
            $candles = [];
            foreach ($response['list'] ?? [] as $row) {
                if (!is_array($row) || !isset($row[0], $row[1], $row[2], $row[3], $row[4]) || !is_numeric($row[0]) || !is_numeric($row[1]) || !is_numeric($row[2]) || !is_numeric($row[3]) || !is_numeric($row[4])) {
                    throw new \RuntimeException('Exchange returned an invalid candle; this page will be retried.');
                }
                $timestamp = intdiv((int) $row[0], 1000);
                [$open, $high, $low, $close] = array_map('floatval', array_slice($row, 1, 4));
                if ($timestamp < $start || $timestamp > $end) continue;
                if ($timestamp % $duration !== 0 || !is_finite($open) || !is_finite($high) || !is_finite($low) || !is_finite($close) || $open <= 0 || $low <= 0 || $close <= 0 || $high < max($open, $low, $close) || $low > min($open, $close)) {
                    throw new \RuntimeException('Exchange returned an invalid candle; this page will be retried.');
                }
                $candles[$timestamp] = ['open' => $open, 'high' => $high, 'low' => $low, 'price' => $close];
            }
            if (!$candles) {
                if (!empty($response['list'])) throw new \RuntimeException('Exchange returned invalid candles; this page will be retried.');
                $this->warn("[NO DATA] {$exchange} {$market} {$frame}: exchange returned no candles for this history.");
                DB::table('candle_reconciliation_progress')->where($key)->delete();
                return false;
            }
            ksort($candles);
            $oldest = array_key_first($candles);
            $finished = $oldest <= $target || $oldest > $start;
            DB::transaction(function () use ($exchange, $market, $frame, $candles, $key, $oldest, $duration, $finished): void {
                ManagedMarket::where('symbol', $market)->where('is_active', true)->lockForUpdate()->firstOrFail();
                $times = array_map(fn ($timestamp) => gmdate('Y-m-d H:i:s', $timestamp), array_keys($candles));
                $existing = Price::where('exchange', $exchange)->where('market', $market)->where('timeframe', $frame)->whereIn('timestamp', $times)->get()->groupBy(fn ($row) => $row->timestamp->getTimestamp());
                $records = [];
                foreach ($candles as $timestamp => $values) {
                    $rows = $existing->get($timestamp);
                    foreach ($rows ?: [null] as $row) {
                        $records[] = $values + ['id' => $row?->id, 'exchange' => $exchange, 'market' => $market, 'timeframe' => $frame, 'timestamp' => gmdate('Y-m-d H:i:s', $timestamp), 'source' => $exchange . '-linear', 'is_confirmed' => true, 'created_at' => $row?->created_at ?? now(), 'updated_at' => now()];
                    }
                }
                foreach (array_chunk($records, 100) as $chunk) {
                    DB::table('prices')->upsert($chunk, ['id'], ['open', 'high', 'low', 'price', 'source', 'is_confirmed', 'updated_at']);
                }
                if ($finished) {
                    DB::table('candle_reconciliation_progress')->where($key)->delete();
                    DB::table('candle_reconciliation_checks')->updateOrInsert($key, ['last_success' => time()]);
                } else {
                    DB::table('candle_reconciliation_progress')->where($key)->update(['next_end' => $oldest - $duration]);
                }
            }, 5);
            $saved = count($candles);
            $this->totalReceived += $received;
            $this->totalSaved += $saved;
            $status = $finished ? 'DONE' : 'PROGRESS';
            $this->info("[{$status}] {$exchange} {$market} {$frame}: received {$received}, saved or confirmed {$saved}." . ($finished ? '' : ' More history remains.'));
            return !$finished;
        }
        DB::table('candle_reconciliation_progress')->where($key)->delete();
        return false;
    }

    private function firstGap(array $key, int $duration, int $lastClosed): ?int
    {
        $cutoff = gmdate('Y-m-d H:i:s', $lastClosed);
        $timestamps = DB::table('prices')->select('timestamp')->where($key)->where('timestamp', '<=', $cutoff)
            ->orderBy('timestamp')->cursor();
        $previous = null;
        foreach ($timestamps as $row) {
            $timestamp = strtotime($row->timestamp . ' UTC');
            if ($previous !== null && $timestamp > $previous + $duration) return $previous + $duration;
            $previous = $timestamp;
        }
        return $previous !== null && $previous < $lastClosed ? $previous + $duration : null;
    }
}
