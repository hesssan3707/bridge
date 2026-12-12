<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Price;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Services\Exchanges\BybitApiService;
use App\Models\ManagedMarket;

class SavePrices extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'prices:save';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fetch Bybit 1-minute k-lines and derive higher timeframes.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Fetching Bybit 1-minute k-lines for active markets in two 30-second cycles...');

        $markets = ManagedMarket::activeSymbols();
        if ($markets === []) {
            $this->warn('No active markets are configured; no Bybit k-lines were requested.');
        }
        $bybit = new BybitApiService();
        $commandStartedAt = microtime(true);

        for ($cycle = 0; $cycle < ($markets === [] ? 0 : 2); $cycle++) {
            $this->info('K-line batch ' . ($cycle + 1) . '/2');
            try {
                $batchResults = $bybit->getKlinesForSymbols($markets, '1m', 30);
            } catch (\Throwable $exception) {
                $message = 'Bybit k-line batch failed: ' . $exception->getMessage();
                $this->error($message);
                Log::error($message);
                $batchResults = [];
            }

            foreach ($markets as $market) {
                $klineData = $batchResults[$market] ?? [];
                if (isset($klineData['_error'])) {
                    $message = "Failed to fetch 1-minute k-lines for {$market}: {$klineData['_error']}";
                    $this->error($message);
                    Log::error($message);
                    continue;
                }

                $klines = array_values(array_filter($klineData['list'] ?? [], static function ($kline) {
                    return is_array($kline) && isset($kline[0], $kline[1], $kline[2], $kline[3], $kline[4]);
                }));
                usort($klines, static fn ($left, $right) => (int) $left[0] <=> (int) $right[0]);
                if ($klines === []) {
                    continue;
                }

                try {
                    $minuteTimestamps = array_map(
                        static fn (array $kline): int => intdiv((int) $kline[0], 1000),
                        $klines
                    );
                    DB::transaction(function () use ($market, $klines, $minuteTimestamps): void {
                        $this->saveMinuteKlines($market, $klines);
                        $this->rebuildDerivedCandles($market, $minuteTimestamps);
                    }, 5);
                } catch (\Throwable $exception) {
                    $message = "Failed to save or aggregate Bybit k-lines for {$market}: {$exception->getMessage()}";
                    $this->error($message);
                    Log::error($message);
                }
            }

            if ($cycle < 1) {
                $nextCycleAt = $commandStartedAt + (($cycle + 1) * 30);
                $sleepMicroseconds = (int) (($nextCycleAt - microtime(true)) * 1_000_000);
                if ($sleepMicroseconds > 0) {
                    usleep($sleepMicroseconds);
                }
            }
        }

        $this->info('Finished saving and aggregating Bybit k-lines.');

        // Retain enough 1-minute source data to rebuild daily candles while bounding table growth.
        $daysToKeep = 51; 
        $cutoffDate = Carbon::now()->subDays($daysToKeep);

        $deletedPrices = Price::where('timestamp', '<', $cutoffDate)->delete();

        if ($deletedPrices > 0) {
            $this->info("Cleaned up {$deletedPrices} old price records (older than {$daysToKeep} days).");
        }

        return 0;
    }

    /** Insert missing 1-minute candles and refresh the current or provisional bars. */
    private function saveMinuteKlines(string $market, array $klines): void
    {
        $timestamps = array_map(
            static fn (array $kline) => Carbon::createFromTimestampMs((int) $kline[0]),
            $klines
        );
        $existingPrices = Price::where('market', $market)
            ->where('timeframe', '1m')
            ->whereIn('timestamp', $timestamps)
            ->get()
            ->keyBy(static fn (Price $price) => $price->timestamp->getTimestamp());

        $latestTimestamp = (int) floor((int) $klines[count($klines) - 1][0] / 1000);
        $pricesToInsert = [];
        foreach ($klines as $kline) {
            $timestamp = Carbon::createFromTimestampMs((int) $kline[0]);
            $timestampKey = $timestamp->getTimestamp();
            $values = [
                'price' => (float) $kline[4],
                'open' => (float) $kline[1],
                'high' => (float) $kline[2],
                'low' => (float) $kline[3],
            ];
            $existingPrice = $existingPrices->get($timestampKey);

            if (!$existingPrice) {
                $pricesToInsert[] = array_merge($values, [
                    'market' => $market,
                    'timeframe' => '1m',
                    'source' => 'bybit-linear',
                    'timestamp' => $timestamp,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                continue;
            }

            if (
                $existingPrice->open === null
                || $existingPrice->high === null
                || $existingPrice->low === null
                || $existingPrice->source !== 'bybit-linear'
                || $timestampKey >= ($latestTimestamp - 60)
            ) {
                $existingPrice->fill(array_merge($values, ['source' => 'bybit-linear']));
                $existingPrice->save();
            }
        }

        if ($pricesToInsert !== []) {
            Price::insert($pricesToInsert);
        }

    }

    /**
     * Rebuild affected higher-timeframe candles from 1-minute Bybit data.
     * Incomplete buckets can update an existing exchange candle while their 1-minute history fills in.
     */
    private function rebuildDerivedCandles(string $market, array $minuteTimestamps): void
    {
        $timeframes = [
            '5m' => 300,
            '15m' => 900,
            '1h' => 3600,
            '4h' => 14400,
            '1d' => 86400,
        ];
        $buckets = [];

        foreach ($minuteTimestamps as $minuteTimestamp) {
            foreach ($timeframes as $timeframe => $duration) {
                $bucketStart = intdiv($minuteTimestamp, $duration) * $duration;
                $buckets[$timeframe . ':' . $bucketStart] = [
                    'timeframe' => $timeframe,
                    'duration' => $duration,
                    'start' => $bucketStart,
                ];
            }
        }

        foreach ($buckets as $bucket) {
            $timeframe = $bucket['timeframe'];
            $duration = $bucket['duration'];
            $bucketStart = $bucket['start'];
            $bucketEnd = $bucketStart + $duration;
            $bucketTimestamp = Carbon::createFromTimestamp($bucketStart);
            $minuteRows = Price::where('market', $market)
                ->where('timeframe', '1m')
                ->whereIn('source', ['bybit-linear', 'bybit-ticker'])
                ->where('timestamp', '>=', Carbon::createFromTimestamp($bucketStart))
                ->where('timestamp', '<', Carbon::createFromTimestamp($bucketEnd))
                ->orderBy('timestamp')
                ->get(['timestamp', 'open', 'high', 'low', 'price']);

            if ($minuteRows->isEmpty()) {
                continue;
            }

            $nowMinute = intdiv(time(), 60) * 60;
            $expectedLastMinute = min($nowMinute, $bucketEnd - 60);
            $expectedCount = $expectedLastMinute >= $bucketStart
                ? intdiv($expectedLastMinute - $bucketStart, 60) + 1
                : 0;
            $firstMinute = $minuteRows->first()->timestamp->getTimestamp();
            $lastMinute = $minuteRows->last()->timestamp->getTimestamp();
            $hasContinuousCoverage = $expectedCount > 0
                && $firstMinute === $bucketStart
                && $lastMinute === $expectedLastMinute
                && $minuteRows->count() === $expectedCount;

            $existingCandle = Price::where('market', $market)
                ->where('timeframe', $timeframe)
                ->where('timestamp', $bucketTimestamp)
                ->first();

            if ($hasContinuousCoverage) {
                $values = [
                    'open' => (float) $minuteRows->first()->open,
                    'high' => (float) $minuteRows->max('high'),
                    'low' => (float) $minuteRows->min('low'),
                    'price' => (float) $minuteRows->last()->price,
                    'source' => 'derived-1m',
                ];
            } else {
                $existingHigh = $existingCandle && $existingCandle->high !== null
                    ? (float) $existingCandle->high
                    : (float) $minuteRows->max('high');
                $existingLow = $existingCandle && $existingCandle->low !== null
                    ? (float) $existingCandle->low
                    : (float) $minuteRows->min('low');
                $values = [
                    'open' => $firstMinute === $bucketStart || !$existingCandle || $existingCandle->open === null
                        ? (float) $minuteRows->first()->open
                        : (float) $existingCandle->open,
                    'high' => max($existingHigh, (float) $minuteRows->max('high')),
                    'low' => min($existingLow, (float) $minuteRows->min('low')),
                    'price' => $lastMinute === $expectedLastMinute
                        ? (float) $minuteRows->last()->price
                        : ($existingCandle && $existingCandle->price !== null
                            ? (float) $existingCandle->price
                            : (float) $minuteRows->last()->price),
                    'source' => 'derived-1m',
                ];
            }

            if ($existingCandle) {
                $existingCandle->fill($values);
                $existingCandle->save();
            } else {
                Price::create(array_merge($values, [
                    'market' => $market,
                    'timeframe' => $timeframe,
                    'timestamp' => $bucketTimestamp,
                ]));
            }
        }
    }
}
