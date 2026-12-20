<?php

namespace App\Services\DecentralizedExchanges\Trading;

use App\Models\UserExchange;
use RuntimeException;

class BalanceView
{
    public function __construct(private AccountReaderFactory $readers) {}

    public function read(UserExchange $exchange): array
    {
        $balance = $this->readers->make($exchange)->balance();
        if ($exchange->exchange_name === 'lighter') {
            foreach (['collateral', 'available_balance', 'total_asset_value'] as $field) {
                if (!isset($balance[$field]) || !is_numeric($balance[$field])) {
                    throw new RuntimeException('Invalid Lighter balance response.');
                }
            }

            return ['total' => (float) $balance['total_asset_value'], 'balances' => [[
                'coin' => 'USD', 'walletBalance' => (float) $balance['collateral'],
                'availableToWithdraw' => null, 'usdValue' => null,
            ]]];
        }

        $assets = [];
        foreach ($balance as $item) {
            if (!is_array($item) || !is_string($item['asset'] ?? null)
                || !is_numeric($item['balance'] ?? null) || !is_numeric($item['maxWithdrawAmount'] ?? null)) {
                throw new RuntimeException('Invalid Aster balance response.');
            }
            $assets[] = ['coin' => $item['asset'], 'walletBalance' => (float) $item['balance'],
                'availableToWithdraw' => (float) $item['maxWithdrawAmount'], 'usdValue' => null];
        }

        return ['total' => null, 'balances' => $assets];
    }
}
