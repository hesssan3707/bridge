<?php

namespace App\Services\DecentralizedExchanges;

use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class LighterMarketData implements MarketDataProvider
{
    public function spotMarkets(): array
    {
        $response = Http::timeout(10)->acceptJson()->get('https://mainnet.zklighter.elliot.ai/api/v1/orderBooks', ['filter' => 'spot'])->throw()->json();
        if (($response['code'] ?? null) !== 200 || !is_array($response['order_books'] ?? null)) {
            throw new UnexpectedValueException('Invalid Lighter spot market response.');
        }

        return array_values(array_filter($response['order_books'], fn ($market) =>
            is_array($market) && ($market['market_type'] ?? null) === 'spot'
            && ($market['status'] ?? null) === 'active' && !($market['is_frozen'] ?? false)
            && isset($market['market_id'], $market['symbol'])));
    }

    public function markets(): array
    {
        $response = Http::timeout(10)->acceptJson()->get('https://mainnet.zklighter.elliot.ai/api/v1/orderBooks')->throw()->json();

        if (! is_array($response) || ! isset($response['order_books']) || ! is_array($response['order_books'])) {
            throw new UnexpectedValueException('Invalid Lighter market response.');
        }

        return collect($response['order_books'])->filter(fn ($market) => is_array($market) && isset($market['symbol'], $market['market_id']))
            ->map(fn ($market) => [
                'id' => $market['market_id'],
                'symbol' => $market['symbol'],
                'status' => $market['status'] ?? null,
            ])->values()->all();
    }
}
