<?php

namespace App\Console\Commands;

use App\Models\ManagedMarket;
use App\Models\ExchangeAvailability;
use App\Models\Price;
use App\Services\Exchanges\BybitApiService;
use App\Services\Exchanges\WeexApiService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SavePrices extends Command
{
    protected $signature = 'prices:save';

    protected $description = 'Reconcile closed exchange candles and rebuild higher timeframes.';

    private string $exchangeName = 'bybit';

    private const PAGE_SIZE = 1000;

    private const TIMEFRAMES = [
        '5m' => 300,
        '15m' => 900,
        '1h' => 3600,
        '4h' => 14400,
        '1d' => 86400,
    ];

    public function handle(): int
    {
        $lock = fopen(storage_path('framework/prices-save.lock'), 'c');
        if ($lock === false) {
            $this->error('Unable to open the candle reconciliation lock.');

            return self::FAILURE;
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            $this->warn('A candle reconciliation is already running.');

            return self::FAILURE;
        }

        try {
            return $this->syncMarkets();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function syncMarkets(): int
    {
        $markets = ManagedMarket::activeSymbols();
        if ($markets === []) {
            $this->warn('No active markets are configured.');

            return self::SUCCESS;
        }

        $lastClosedMinute = intdiv(time(), 60) * 60 - 60;
        $failed = false;

        foreach (['bybit' => new BybitApiService(), 'weex' => new WeexApiService()] as $name => $exchange) {
            if (!ExchangeAvailability::enabled($name)) continue;
            $this->exchangeName = $name;
            foreach ($markets as $market) {
            try {
                $this->syncMarket($exchange, $market, $lastClosedMinute);
            } catch (\Throwable $exception) {
                $failed = true;
                $message = "Failed to reconcile {$name} {$market}: {$exception->getMessage()}";
                $this->error($message);
                Log::error($message);
            }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function syncMarket(BybitApiService|WeexApiService $exchange, string $market, int $lastClosedMinute): void
    {
        $this->ensureMarketEnabled($market);
        $cutoff = intdiv(now('UTC')->subMonthNoOverflow()->getTimestamp() + 59, 60) * 60;
        $state = DB::table('candle_sync_states')->where('exchange', $this->exchangeName)->where('market', $market)->first();
        if (!$state) {
            $earliest = Price::where('exchange', $this->exchangeName)->where('market', $market)
                ->where('timeframe', '1m')->whereIn('source', [$this->exchangeName . '-linear', $this->exchangeName . '-ticker'])
                ->where('timestamp', '<=', Carbon::createFromTimestamp($lastClosedMinute))
                ->min('timestamp');

            if ($earliest) {
                $start = Carbon::parse($earliest, 'UTC')->getTimestamp();
            } else {
                $initial = $this->normalizeKlines($exchange->getKlines($market, '1m', self::PAGE_SIZE)['list'] ?? []);
                $closed = array_filter(array_keys($initial), static fn (int $timestamp): bool => $timestamp <= $lastClosedMinute);
                if ($closed === []) {
                    throw new \RuntimeException('No closed minute candles returned for initial synchronization.');
                }
                $start = min($closed);
            }

            $start = max($start, $cutoff);
            DB::table('candle_sync_states')->insertOrIgnore([
                'exchange' => $this->exchangeName,
                'market' => $market,
                'start_at' => Carbon::createFromTimestamp($start),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $state = DB::table('candle_sync_states')->where('exchange', $this->exchangeName)->where('market', $market)->first();
        }

        if (($state->verified_through && Carbon::parse($state->verified_through, 'UTC')->getTimestamp() + 60 < $cutoff)
            || (!$state->verified_through && Carbon::parse($state->start_at, 'UTC')->getTimestamp() < $cutoff)) {
            DB::table('candle_sync_states')->where('id', $state->id)->update([
                'start_at' => Carbon::createFromTimestampUTC($cutoff),
                'verified_from' => null,
                'verified_through' => null,
                'updated_at' => now(),
            ]);
            $state = DB::table('candle_sync_states')->where('id', $state->id)->first();
        }

        $next = $state->verified_through
            ? Carbon::parse($state->verified_through, 'UTC')->getTimestamp() + 60
            : Carbon::parse($state->start_at, 'UTC')->getTimestamp();

        while ($next <= $lastClosedMinute) {
            $this->ensureMarketEnabled($market);
            $pageSize = $this->exchangeName === 'weex' ? 100 : self::PAGE_SIZE;
            $end = min($lastClosedMinute, $next + ($pageSize - 1) * 60);
            $response = $exchange->getKlinesInRange($market, '1m', $next, $end + 59);
            $candles = $this->normalizeKlines($response['list'] ?? []);
            $contiguous = [];
            for ($timestamp = $next; $timestamp <= $end; $timestamp += 60) {
                if (!isset($candles[$timestamp])) {
                    break;
                }
                $contiguous[$timestamp] = $candles[$timestamp];
            }

            if ($contiguous === []) {
                throw new \RuntimeException('Missing or invalid minute candle at ' . Carbon::createFromTimestamp($next)->toIso8601String());
            }

            DB::transaction(function () use ($market, $contiguous): void {
                ManagedMarket::where('symbol', $market)->lockForUpdate()->firstOrFail();
                $this->saveMinuteCandles($market, $contiguous);
            }, 5);

            $this->rebuildDerivedCandles($exchange, $market, array_keys($contiguous), $lastClosedMinute);
            $verifiedThrough = array_key_last($contiguous);

            DB::transaction(function () use ($market, $next, $verifiedThrough): void {
                $state = DB::table('candle_sync_states')->where('exchange', $this->exchangeName)->where('market', $market)->lockForUpdate()->first();
                $expected = $state->verified_through
                    ? Carbon::parse($state->verified_through, 'UTC')->getTimestamp() + 60
                    : Carbon::parse($state->start_at, 'UTC')->getTimestamp();
                if ($expected !== $next) {
                    throw new \RuntimeException('Synchronization state changed during processing; retry this market.');
                }
                DB::table('candle_sync_states')->where('id', $state->id)->update([
                    'verified_from' => $state->verified_from ?? Carbon::createFromTimestamp($next),
                    'verified_through' => Carbon::createFromTimestamp($verifiedThrough),
                    'updated_at' => now(),
                ]);
            }, 5);

            $this->info("{$market}: verified through " . Carbon::createFromTimestamp($verifiedThrough)->toIso8601String());
            $next = $verifiedThrough + 60;
            if ($verifiedThrough < $end) {
                throw new \RuntimeException('Missing or invalid minute candle at ' . Carbon::createFromTimestamp($next)->toIso8601String());
            }
        }

        $this->auditHistory($exchange, $market, $lastClosedMinute, $cutoff);
    }

    private function auditHistory(BybitApiService|WeexApiService $exchange, string $market, int $lastClosedMinute, int $cutoff): void
    {
        $state = DB::table('candle_sync_states')->where('exchange', $this->exchangeName)->where('market', $market)->first();
        if (!$state->verified_through) return;
        $start = max($cutoff, Carbon::parse($state->verified_from ?? $state->start_at, 'UTC')->getTimestamp());
        $end = min($lastClosedMinute, Carbon::parse($state->verified_through, 'UTC')->getTimestamp());
        $oldest = Price::where('exchange', $this->exchangeName)->where('market', $market)
            ->where('timeframe', '1m')
            ->whereBetween('timestamp', [Carbon::createFromTimestampUTC($cutoff), Carbon::createFromTimestampUTC($end)])
            ->min('timestamp');
        if ($oldest) $start = max($cutoff, min($start, Carbon::parse($oldest, 'UTC')->getTimestamp()));
        if ($start > $end) return;

        $cursor = $state->audit_next ? Carbon::parse($state->audit_next, 'UTC')->getTimestamp() : $start;
        if ($cursor < $start || $cursor > $end) $cursor = $start;
        $gap = $this->firstMissingCandle($market, $start, $end);
        $from = $gap ?? $cursor;
        $pageSize = $this->exchangeName === 'weex' ? 100 : self::PAGE_SIZE;
        $to = min($end, $from + ($pageSize - 1) * 60);
        $this->ensureMarketEnabled($market);
        $candles = $this->normalizeKlines($exchange->getKlinesInRange($market, '1m', $from, $to + 59)['list'] ?? []);
        $verified = [];
        for ($timestamp = $from; $timestamp <= $to; $timestamp += 60) {
            if (!isset($candles[$timestamp])) {
                throw new \RuntimeException('Cannot audit missing or invalid candle at ' . Carbon::createFromTimestampUTC($timestamp)->toIso8601String());
            }
            $verified[$timestamp] = $candles[$timestamp];
        }

        DB::transaction(function () use ($market, $verified): void {
            $this->ensureMarketEnabled($market);
            ManagedMarket::where('symbol', $market)->lockForUpdate()->firstOrFail();
            $this->saveMinuteCandles($market, $verified);
        }, 5);
        $this->rebuildDerivedCandles($exchange, $market, array_keys($verified), $lastClosedMinute);
        if ($gap === null) {
            DB::table('candle_sync_states')->where('id', $state->id)->update([
                'audit_next' => Carbon::createFromTimestampUTC($to >= $end ? $start : $to + 60),
                'updated_at' => now(),
            ]);
        }
        $this->info("{$this->exchangeName} {$market}: audited " . Carbon::createFromTimestampUTC($from)->toIso8601String() . ' through ' . Carbon::createFromTimestampUTC($to)->toIso8601String());
    }

    private function firstMissingCandle(string $market, int $start, int $end): ?int
    {
        $firstGap = null;
        foreach (['1m' => 60] + self::TIMEFRAMES as $timeframe => $duration) {
            $first = intdiv($start + $duration - 1, $duration) * $duration;
            $last = intdiv($end + 60 - $duration, $duration) * $duration;
            if ($first > $last) continue;
            $times = Price::where('exchange', $this->exchangeName)->where('market', $market)->where('timeframe', $timeframe)
                ->whereBetween('timestamp', [Carbon::createFromTimestampUTC($first), Carbon::createFromTimestampUTC($last)])
                ->whereNotNull('open')->whereNotNull('high')->whereNotNull('low')
                ->where('open', '>', 0)->where('low', '>', 0)->where('price', '>', 0)
                ->whereColumn('high', '>=', 'open')->whereColumn('high', '>=', 'low')->whereColumn('high', '>=', 'price')
                ->whereColumn('low', '<=', 'open')->whereColumn('low', '<=', 'price')
                ->orderBy('timestamp')->get(['exchange', 'timestamp'])
                ->map(fn (Price $price) => $price->timestamp->getTimestamp())->unique()->values()->all();
            $expected = $first;
            foreach ($times as $time) {
                if ($time > $expected) break;
                if ($time === $expected) $expected += $duration;
            }
            if ($expected <= $last) $firstGap = min($firstGap ?? $expected, $expected);
        }
        return $firstGap;
    }

    private function normalizeKlines(array $rows): array
    {
        $candles = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row[0], $row[1], $row[2], $row[3], $row[4])) {
                continue;
            }
            if (!is_numeric($row[0]) || !is_numeric($row[1]) || !is_numeric($row[2]) || !is_numeric($row[3]) || !is_numeric($row[4])) {
                continue;
            }
            $timestamp = intdiv((int) $row[0], 1000);
            $open = (float) $row[1];
            $high = (float) $row[2];
            $low = (float) $row[3];
            $close = (float) $row[4];
            if ($timestamp <= 0 || $timestamp > time() || !is_finite($open) || !is_finite($high) || !is_finite($low) || !is_finite($close) || $open <= 0 || $low <= 0 || $close <= 0 || $high < max($open, $low, $close) || $low > min($open, $close)) {
                continue;
            }
            $candles[$timestamp] = ['open' => $open, 'high' => $high, 'low' => $low, 'price' => $close];
        }
        ksort($candles);

        return $candles;
    }

    private function saveCandle(string $market, string $timeframe, int $timestamp, array $values, string $source): void
    {
        $keys = [
            'exchange' => $this->exchangeName,
            'market' => $market,
            'timeframe' => $timeframe,
            'timestamp' => Carbon::createFromTimestamp($timestamp),
        ];
        $rows = Price::where($keys)->get();
        $values['source'] = $source;
        if ($rows->isEmpty()) {
            Price::create(array_merge($keys, $values));

            return;
        }
        foreach ($rows as $row) {
            $rowValues = $values;
            if ($row->source === $this->exchangeName . '-ws' && $timestamp + self::TIMEFRAMES[$timeframe] > time()) {
                $rowValues['high'] = max((float) $row->high, $values['high']);
                $rowValues['low'] = min((float) $row->low, $values['low']);
                $rowValues['price'] = $row->price;
                $rowValues['source'] = $this->exchangeName . '-ws';
            }
            $row->fill($rowValues);
            if ($row->isDirty()) {
                $row->save();
            }
        }
    }

    private function saveMinuteCandles(string $market, array $candles): void
    {
        $timestamps = array_map(static fn (int $timestamp) => Carbon::createFromTimestamp($timestamp), array_keys($candles));
        $existing = Price::where('exchange', $this->exchangeName)->where('market', $market)
            ->where('timeframe', '1m')->whereIn('timestamp', $timestamps)->get()
            ->groupBy(fn (Price $price) => $price->timestamp->getTimestamp());
        $inserts = [];
        foreach ($candles as $timestamp => $values) {
            $rows = $existing->get($timestamp);
            if (!$rows) {
                $inserts[] = array_merge($values, [
                    'exchange' => $this->exchangeName,
                    'market' => $market,
                    'timeframe' => '1m',
                    'timestamp' => Carbon::createFromTimestamp($timestamp),
                    'source' => $this->exchangeName . '-linear',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                continue;
            }
            foreach ($rows as $row) {
                $row->fill(array_merge($values, ['source' => $this->exchangeName . '-linear']));
                if ($row->isDirty()) {
                    $row->save();
                }
            }
        }
        foreach (array_chunk($inserts, 500) as $chunk) {
            Price::insert($chunk);
        }
    }

    private function rebuildDerivedCandles(BybitApiService|WeexApiService $exchange, string $market, array $minuteTimestamps, int $lastClosedMinute): void
    {
        $buckets = [];
        foreach ($minuteTimestamps as $timestamp) {
            foreach (self::TIMEFRAMES as $timeframe => $duration) {
                $start = intdiv($timestamp, $duration) * $duration;
                $buckets[$timeframe][$start] = $duration;
            }
        }

        foreach ($buckets as $timeframe => $starts) {
            foreach ($starts as $start => $duration) {
                $last = min($lastClosedMinute, $start + $duration - 60);
                $minutes = Price::where('exchange', $this->exchangeName)->where('market', $market)
                    ->where('timeframe', '1m')->where('source', $this->exchangeName . '-linear')
                    ->whereBetween('timestamp', [Carbon::createFromTimestamp($start), Carbon::createFromTimestamp($last)])
                    ->orderBy('timestamp')->get()->unique(fn (Price $price) => $price->timestamp->getTimestamp())->values();
                $expected = intdiv($last - $start, 60) + 1;
                $complete = $minutes->count() === $expected
                    && $minutes->first()?->timestamp->getTimestamp() === $start
                    && $minutes->last()?->timestamp->getTimestamp() === $last;
                if ($complete) {
                    foreach ($minutes as $offset => $minute) {
                        $open = (float) $minute->open;
                        $high = (float) $minute->high;
                        $low = (float) $minute->low;
                        $close = (float) $minute->price;
                        if ($minute->timestamp->getTimestamp() !== $start + $offset * 60
                            || $open <= 0 || $low <= 0 || $close <= 0
                            || $high < max($open, $low, $close) || $low > min($open, $close)) {
                            $complete = false;
                            break;
                        }
                    }
                }

                if ($complete && $start + $duration <= time()) {
                    $values = [
                        'open' => (float) $minutes->first()->open,
                        'high' => (float) $minutes->max('high'),
                        'low' => (float) $minutes->min('low'),
                        'price' => (float) $minutes->last()->price,
                    ];
                    $source = 'derived-1m';
                } else {
                    $this->ensureMarketEnabled($market);
                    $response = $exchange->getKlinesInRange($market, $timeframe, $start, $start + $duration - 1, 1);
                    $candles = $this->normalizeKlines($response['list'] ?? []);
                    if (!isset($candles[$start])) {
                        throw new \RuntimeException("Missing {$timeframe} fallback candle at " . Carbon::createFromTimestamp($start)->toIso8601String());
                    }
                    $values = $candles[$start];
                    $source = $this->exchangeName . '-linear';
                }

                DB::transaction(function () use ($market, $timeframe, $start, $values, $source): void {
                    ManagedMarket::where('symbol', $market)->lockForUpdate()->first();
                    $this->saveCandle($market, $timeframe, $start, $values, $source);
                }, 5);
            }
        }
    }

    private function ensureMarketEnabled(string $market): void
    {
        if (!ExchangeAvailability::enabled($this->exchangeName)
            || !ManagedMarket::where('symbol', $market)->where('is_active', true)->exists()) {
            throw new \RuntimeException('Exchange or market disabled during synchronization.');
        }
    }
}
