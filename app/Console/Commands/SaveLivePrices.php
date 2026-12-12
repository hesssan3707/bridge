<?php

namespace App\Console\Commands;

use App\Models\Price;
use App\Services\Exchanges\BybitApiService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\ManagedMarket;

class SaveLivePrices extends Command
{
    protected $signature = 'prices:live';

    protected $description = 'Refresh current futures candles from batched Bybit linear tickers.';

    private const TIMEFRAMES = [
        '1m' => 60,
        '5m' => 300,
        '15m' => 900,
        '1h' => 3600,
        '4h' => 14400,
        '1d' => 86400,
    ];

    public function handle(): int
    {
        $activeMarkets = ManagedMarket::activeSymbols();
        if ($activeMarkets === []) {
            $this->warn('No active markets are configured; no live candles were updated.');

            return self::SUCCESS;
        }

        $this->info('Refreshing active-market candles with six Bybit ticker snapshots, 10 seconds apart...');

        $bybit = new BybitApiService();
        $commandStartedAt = microtime(true);

        for ($cycle = 0; $cycle < 6; $cycle++) {
            try {
                $tickerData = $bybit->getLinearTickers();
                $tickerRows = array_values(array_filter($tickerData['list'] ?? [], 'is_array'));
                $updatedCandles = $this->updateLiveCandles($tickerRows, $activeMarkets);

                $this->info('Ticker snapshot ' . ($cycle + 1) . '/6 updated ' . $updatedCandles . ' candles.');
            } catch (\Throwable $exception) {
                $message = 'Bybit live ticker snapshot failed: ' . $exception->getMessage();
                $this->error($message);
                Log::error($message);
            }

            if ($cycle < 5) {
                $nextCycleAt = $commandStartedAt + (($cycle + 1) * 10);
                $sleepMicroseconds = (int) (($nextCycleAt - microtime(true)) * 1_000_000);
                if ($sleepMicroseconds > 0) {
                    usleep($sleepMicroseconds);
                }
            }
        }

        return self::SUCCESS;
    }

    /** @param array<int, array<string, mixed>> $tickerRows */
    private function updateLiveCandles(array $tickerRows, array $activeMarkets): int
    {
        $trackedMarkets = array_fill_keys($activeMarkets, true);
        $currentTime = time();
        $updatedCandles = 0;
        foreach ($tickerRows as $ticker) {
            $market = strtoupper((string) ($ticker['symbol'] ?? ''));
            $lastPrice = $ticker['lastPrice'] ?? null;
            if (!isset($trackedMarkets[$market]) || !is_numeric($lastPrice) || (float) $lastPrice <= 0) {
                continue;
            }

            $lastPrice = (float) $lastPrice;
            try {
                $updatedCandles += DB::transaction(function () use ($market, $lastPrice, $currentTime): int {
                    return $this->updateMarketCandles($market, $lastPrice, $currentTime);
                }, 5);
            } catch (\Throwable $exception) {
                Log::error("Failed to update live Bybit candles for {$market}: {$exception->getMessage()}");
            }
        }

        return $updatedCandles;
    }

    private function updateMarketCandles(string $market, float $lastPrice, int $currentTime): int
    {
        $bucketTimestamps = [];
        foreach (self::TIMEFRAMES as $timeframe => $duration) {
            $bucketStart = intdiv($currentTime, $duration) * $duration;
            $bucketTimestamps[$timeframe] = Carbon::createFromTimestamp($bucketStart);
        }

        $currentCandles = Price::where('market', $market)
            ->where(function ($query) use ($bucketTimestamps): void {
                foreach ($bucketTimestamps as $timeframe => $timestamp) {
                    $query->orWhere(function ($timeframeQuery) use ($timeframe, $timestamp): void {
                        $timeframeQuery->where('timeframe', $timeframe)
                            ->where('timestamp', $timestamp);
                    });
                }
            })
            ->get(['id', 'timeframe', 'timestamp', 'open', 'high', 'low', 'price', 'source'])
            ->keyBy('timeframe');

        foreach (self::TIMEFRAMES as $timeframe => $duration) {
            $timestamp = $bucketTimestamps[$timeframe];
            $candle = $currentCandles->get($timeframe);
            $open = $candle && $candle->open !== null
                ? (float) $candle->open
                : $this->findOpeningPrice($market, $timeframe, $timestamp, $lastPrice);
            $high = max($lastPrice, $open, $candle && $candle->high !== null ? (float) $candle->high : $lastPrice);
            $low = min($lastPrice, $open, $candle && $candle->low !== null ? (float) $candle->low : $lastPrice);
            $values = [
                'open' => $open,
                'high' => $high,
                'low' => $low,
                'price' => $lastPrice,
                'source' => 'bybit-ticker',
            ];

            if ($candle) {
                $candle->fill($values);
                $candle->save();
            } else {
                Price::create(array_merge($values, [
                    'market' => $market,
                    'timeframe' => $timeframe,
                    'timestamp' => $timestamp,
                ]));
            }
        }

        return count(self::TIMEFRAMES);
    }

    private function findOpeningPrice(string $market, string $timeframe, Carbon $timestamp, float $fallback): float
    {
        if ($timeframe !== '1m') {
            $minuteAtBucketStart = Price::where('market', $market)
                ->where('timeframe', '1m')
                ->where('timestamp', $timestamp)
                ->whereNotNull('open')
                ->first(['open']);

            if ($minuteAtBucketStart) {
                return (float) $minuteAtBucketStart->open;
            }
        }

        $previousCandle = Price::where('market', $market)
            ->where('timeframe', $timeframe)
            ->where('timestamp', '<', $timestamp)
            ->whereNotNull('price')
            ->orderByDesc('timestamp')
            ->first(['price']);

        if ($previousCandle) {
            return (float) $previousCandle->price;
        }

        if ($timeframe !== '1m') {
            $previousMinute = Price::where('market', $market)
                ->where('timeframe', '1m')
                ->where('timestamp', '<', $timestamp)
                ->whereNotNull('price')
                ->orderByDesc('timestamp')
                ->first(['price']);

            if ($previousMinute) {
                return (float) $previousMinute->price;
            }
        }

        return $fallback;
    }
}
