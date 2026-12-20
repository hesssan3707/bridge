<?php

namespace App\Services\DecentralizedExchanges;

use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class LighterAccountData
{
    public function find(string $accountIndex): array
    {
        $response = Http::timeout(10)->acceptJson()->get('https://mainnet.zklighter.elliot.ai/api/v1/account', [
            'by' => 'index',
            'value' => $accountIndex,
        ])->throw()->json();

        if (! is_array($response) || ($response['code'] ?? null) !== 200 || ! isset($response['accounts'][0]) || ! is_array($response['accounts'][0])) {
            throw new UnexpectedValueException('Invalid Lighter account response.');
        }

        $account = $response['accounts'][0];
        if ((string) ($account['index'] ?? '') !== $accountIndex || ! isset($account['available_balance'], $account['total_asset_value'])) {
            throw new UnexpectedValueException('Unexpected Lighter account data.');
        }

        foreach (['assets', 'positions'] as $field) {
            if (isset($account[$field]) && ! is_array($account[$field])) {
                throw new UnexpectedValueException('Invalid Lighter account data.');
            }
        }

        return [
            'available_balance' => $account['available_balance'],
            'total_asset_value' => $account['total_asset_value'],
            'l1_address' => $account['l1_address'] ?? null,
            'assets' => $account['assets'] ?? [],
            'positions' => $account['positions'] ?? [],
        ];
    }
}
