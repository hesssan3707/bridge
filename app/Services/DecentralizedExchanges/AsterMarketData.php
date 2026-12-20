<?php

namespace App\Services\DecentralizedExchanges;

use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class AsterMarketData implements MarketDataProvider
{
    public function spotMarkets(): array
    {
        $response = Http::timeout(10)->acceptJson()->get('https://sapi.asterdex.com/api/v3/exchangeInfo')->throw()->json();

        if (! is_array($response) || ! is_array($response['symbols'] ?? null)) {
            throw new UnexpectedValueException('Invalid Aster spot market response.');
        }

        return array_values(array_filter($response['symbols'], fn ($market) =>
            is_array($market) && ($market['status'] ?? null) === 'TRADING'
            && isset($market['symbol'], $market['baseAsset'], $market['quoteAsset'])));
    }

    public function markets(): array
    {
        $response = Http::timeout(10)->acceptJson()->get('https://fapi.asterdex.com/fapi/v1/exchangeInfo')->throw()->json();

        if (! is_array($response) || ! isset($response['symbols']) || ! is_array($response['symbols'])) {
            throw new UnexpectedValueException('Invalid Aster market response.');
        }

        return collect($response['symbols'])->filter(fn ($market) => is_array($market) && isset($market['symbol']))
            ->map(fn ($market) => [
                'id' => $market['symbol'],
                'symbol' => $market['symbol'],
                'status' => $market['status'] ?? null,
            ])->values()->all();
    }
}
