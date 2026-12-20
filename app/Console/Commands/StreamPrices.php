<?php

namespace App\Console\Commands;

use App\Models\ExchangeAvailability;
use App\Models\ManagedMarket;
use App\Services\BybitCandles;
use Illuminate\Console\Command;
use App\Services\DecentralizedExchanges\Providers;
use App\Services\DecentralizedExchanges\Candles\ReconciliationProvider;

class StreamPrices extends Command
{
    private array $asterSymbols = [];
    private int $asterDiscoveryAt = 0;
    private array $lighterMarkets = [];
    private int $lighterDiscoveryAt = 0;
    protected $signature = 'prices:stream';
    protected $description = 'Stream public futures candles until stopped';

    public function handle(BybitCandles $store): int
    {
        $lock = fopen(storage_path('framework/prices-stream.lock'), 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            $this->error('Cannot acquire stream lock.');
            return self::FAILURE;
        }
        $delay = 1;
        while (true) {
            try {
                $markets = $this->markets();
                if (!$markets) {
                    sleep(2);
                    continue;
                }
                $this->info('Subscribing to active exchanges: '.implode(', ', array_keys($markets)));
                $process = proc_open(['node', resource_path('stream/bybit.cjs'), json_encode($markets, JSON_THROW_ON_ERROR)],
                    [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
                if (!is_resource($process)) {
                    throw new \RuntimeException('Cannot start Node.js');
                }
                try {
                    while (($line = fgets($pipes[1])) !== false) {
                        if ($markets !== $this->markets()) {
                            continue 2;
                        }
                        foreach (json_decode($line, true, flags: JSON_THROW_ON_ERROR) as $event) {
                            $subscriptions = $markets[$event['exchange'] ?? ''] ?? [];
                            if (($event['exchange'] ?? '') === 'lighter' ? array_key_exists($event['symbol'] ?? '', $subscriptions) : in_array($event['symbol'] ?? '', $subscriptions, true)) {
                                $store->record($event);
                                $delay = 1;
                            }
                        }
                    }
                } finally {
                    fclose($pipes[1]);
                    proc_terminate($process);
                    proc_close($process);
                }
                $this->warn('Stream disconnected.');
            } catch (\Throwable $error) {
                $this->error($error->getMessage());
            }
            sleep($delay);
            $delay = min(30, $delay * 2);
        }
    }

    private function markets(): array
    {
        $symbols = ManagedMarket::activeSymbols();
        if (!$symbols) return [];
        $markets = [];
        foreach (['bybit', 'weex'] as $exchange) {
            if (ExchangeAvailability::enabled($exchange)) $markets[$exchange] = $symbols;
        }
        if (Providers::enabled('aster')) {
            if (time() - $this->asterDiscoveryAt >= 300) {
                $this->asterDiscoveryAt = time();
                try {
                    $provider = ReconciliationProvider::discover('aster');
                    $this->asterSymbols = array_values(array_filter($symbols, fn ($symbol) => $provider->supports($symbol)));
                } catch (\Throwable $error) {
                    report($error);
                }
            }
            $supported = array_values(array_intersect($symbols, $this->asterSymbols));
            if ($supported) $markets['aster'] = $supported;
        }
        if (Providers::enabled('lighter')) {
            if (time() - $this->lighterDiscoveryAt >= 300) {
                $this->lighterDiscoveryAt = time();
                try {
                    $provider = ReconciliationProvider::discover('lighter');
                    $this->lighterMarkets = [];
                    foreach ($symbols as $symbol) if ($provider->supports($symbol)) $this->lighterMarkets[$symbol] = $provider->marketId($symbol);
                } catch (\Throwable $error) {
                    report($error);
                }
            }
            $supported = array_intersect_key($this->lighterMarkets, array_flip($symbols));
            if ($supported) $markets['lighter'] = $supported;
        }
        return $markets;
    }
}
