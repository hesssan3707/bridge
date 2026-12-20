<?php

namespace App\Services\DecentralizedExchanges\Trading;

use App\Models\UserExchange;
use RuntimeException;

class DexSpotBalance
{
    public function read(UserExchange $exchange): array
    {
        if ($exchange->exchange_name === 'aster') {
            $account = app(SignedTradingTransport::class)->execute($exchange, 'spot_account', []);
            $assets = $account['balances'] ?? null;
        } elseif ($exchange->exchange_name === 'lighter') {
            $assets = (new LighterAccountService($exchange))->balance()['assets'] ?? null;
        } else {
            throw new RuntimeException('Unsupported exchange.');
        }

        if (! is_array($assets)) throw new RuntimeException('Invalid spot balance response.');
        $balances = [];
        foreach ($assets as $asset) {
            if (! is_array($asset)) throw new RuntimeException('Invalid spot asset response.');
            if ($exchange->exchange_name === 'aster') {
                if (! is_string($asset['asset'] ?? null) || ! is_numeric($asset['free'] ?? null) || ! is_numeric($asset['locked'] ?? null)) {
                    throw new RuntimeException('Invalid spot asset response.');
                }
                $symbol = $asset['asset'];
                $total = (float) $asset['free'] + (float) $asset['locked'];
                $available = (float) $asset['free'];
            } else {
                if (! is_string($asset['symbol'] ?? null) || ! is_numeric($asset['balance'] ?? null)) {
                    throw new RuntimeException('Invalid spot asset response.');
                }
                $symbol = $asset['symbol'];
                $total = (float) $asset['balance'];
                $available = isset($asset['available_balance']) && is_numeric($asset['available_balance']) ? (float) $asset['available_balance'] : null;
            }
            if ($total > 0) $balances[] = [
                'currency' => $symbol, 'walletBalance' => $total, 'transferBalance' => $available,
                'bonus' => 0, 'usdValue' => null,
            ];
        }
        return $balances;
    }
}
