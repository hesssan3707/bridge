<?php

namespace App\Services\DecentralizedExchanges\Trading;

use App\Models\UserExchange;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class LighterAccountService implements AccountReader
{
    public function __construct(private UserExchange $exchange)
    {
        if ($exchange->exchange_name !== 'lighter') {
            throw new InvalidArgumentException('Lighter account required.');
        }
    }

    public function balance(): array
    {
        $account = $this->account();

        return [
            'available_balance' => $account['available_balance'],
            'collateral' => $account['collateral'],
            'total_asset_value' => $account['total_asset_value'],
            'assets' => $account['assets'],
        ];
    }

    public function positions(?string $symbol = null): array
    {
        if ($symbol !== null && !preg_match('/^[A-Z0-9]{2,30}$/', $symbol)) {
            throw new InvalidArgumentException('Invalid Lighter symbol.');
        }

        $positions = $this->account()['positions'];
        if ($symbol === null) {
            return $positions;
        }

        return array_values(array_filter($positions, fn ($position) => is_array($position)
            && strtoupper((string) ($position['symbol'] ?? '')).'USDT' === $symbol));
    }

    private function account(): array
    {
        $index = (string) ($this->exchange->dex_credentials['account_index'] ?? '');
        if (!$this->exchange->is_active || !preg_match('/^(0|[1-9][0-9]{0,18})$/', $index)
            || gmp_cmp($index, '9223372036854775807') > 0) {
            throw new InvalidArgumentException('An active Lighter account is required.');
        }

        $response = Http::acceptJson()->timeout(15)->connectTimeout(10)->get('https://mainnet.zklighter.elliot.ai/api/v1/account', [
            'by' => 'index', 'value' => $index,
        ]);
        $data = $response->json();
        $accounts = $data['accounts'] ?? null;
        if (!$response->successful() || ($data['code'] ?? null) !== 200 || !is_array($accounts) || count($accounts) !== 1
            || !is_array($accounts[0]) || (string) ($accounts[0]['account_index'] ?? '') !== $index
            || !is_string($accounts[0]['available_balance'] ?? null) || !is_string($accounts[0]['collateral'] ?? null)
            || !is_string($accounts[0]['total_asset_value'] ?? null) || !is_array($accounts[0]['assets'] ?? null)
            || !is_array($accounts[0]['positions'] ?? null)) {
            throw new RuntimeException('Invalid Lighter account response.');
        }

        return $accounts[0];
    }
}
