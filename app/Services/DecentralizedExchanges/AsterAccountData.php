<?php

namespace App\Services\DecentralizedExchanges;

use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class AsterAccountData
{
    public function find(string $address): array
    {
        $response = Http::timeout(10)->acceptJson()->post('https://tapi.asterdex.com/info', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'aster_getBalance',
            'params' => [$address, 'latest'],
        ])->throw()->json();

        $result = $response['result'] ?? null;
        if (! is_array($result) || ($response['jsonrpc'] ?? null) !== '2.0' || ($response['id'] ?? null) !== 1
            || ! is_string($result['address'] ?? null) || strcasecmp($result['address'], $address) !== 0
            || ! in_array($result['accountPrivacy'] ?? null, ['enabled', 'disabled'], true)) {
            throw new UnexpectedValueException('Invalid Aster account response.');
        }

        foreach (['perpAssets', 'spotAssets', 'positions'] as $field) {
            if (isset($result[$field]) && ! is_array($result[$field])) {
                throw new UnexpectedValueException('Invalid Aster account data.');
            }
        }

        return $result;
    }
}
