<?php

namespace App\Services\DecentralizedExchanges\Candles;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class ReconciliationProvider
{
    public function __construct(private readonly string $provider, private readonly array $markets) {}

    public static function discover(string $provider): self
    {
        if ($provider === 'lighter') {
            $response = Http::timeout(15)->get('https://mainnet.zklighter.elliot.ai/api/v1/orderBooks')->throw()->json();
            if (($response['code'] ?? null) !== 200 || ! is_array($response['order_books'] ?? null)) throw new RuntimeException('Invalid Lighter markets response.');
            $markets = [];
            foreach ($response['order_books'] as $market) {
                if (($market['market_type'] ?? null) !== 'perp' || ($market['status'] ?? null) !== 'active' || ! isset($market['symbol'], $market['market_id'])) continue;
                $markets[strtoupper($market['symbol']).'USDT'] = (string) $market['market_id'];
            }
            return new self($provider, $markets);
        }
        if ($provider === 'aster') {
            $response = Http::timeout(15)->get('https://fapi.asterdex.com/fapi/v1/exchangeInfo')->throw()->json();
            if (! is_array($response['symbols'] ?? null)) throw new RuntimeException('Invalid Aster markets response.');
            $markets = [];
            foreach ($response['symbols'] as $market) {
                if (($market['status'] ?? null) !== 'TRADING' || ($market['contractType'] ?? null) !== 'PERPETUAL' || ! isset($market['symbol'])) continue;
                $markets[$market['symbol']] = $market['symbol'];
            }
            return new self($provider, $markets);
        }
        throw new RuntimeException('Unsupported exchange.');
    }

    public function supports(string $symbol): bool
    {
        return isset($this->markets[$symbol]);
    }

    public function marketId(string $symbol): ?string
    {
        return $this->markets[$symbol] ?? null;
    }

    public function getKlinesInRange(string $symbol, string $frame, int $start, int $end, int $limit): array
    {
        if ($this->provider === 'lighter') {
            $response = Http::timeout(15)->get('https://mainnet.zklighter.elliot.ai/api/v1/candles', [
                'market_id' => $this->markets[$symbol], 'resolution' => $frame,
                'start_timestamp' => $start, 'end_timestamp' => $end, 'count_back' => min($limit, 500),
            ])->throw()->json();
            if (($response['code'] ?? null) !== 200 || ! is_array($response['c'] ?? null)) throw new RuntimeException('Invalid Lighter candles response.');
            return ['list' => array_map(fn ($row) => [$row['t'] ?? null, $row['o'] ?? null, $row['h'] ?? null, $row['l'] ?? null, $row['c'] ?? null], $response['c'])];
        }
        $response = Http::timeout(15)->get('https://fapi.asterdex.com/fapi/v1/klines', [
            'symbol' => $symbol, 'interval' => $frame, 'startTime' => $start * 1000, 'endTime' => $end * 1000, 'limit' => $limit,
        ])->throw()->json();
        if (! is_array($response) || ! array_is_list($response)) throw new RuntimeException('Invalid Aster candles response.');
        return ['list' => $response];
    }
}
