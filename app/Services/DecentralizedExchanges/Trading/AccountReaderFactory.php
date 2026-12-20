<?php

namespace App\Services\DecentralizedExchanges\Trading;

use App\Models\UserExchange;
use InvalidArgumentException;

class AccountReaderFactory
{
    public function make(UserExchange $exchange): AccountReader
    {
        return match ($exchange->exchange_name) {
            'aster' => new AsterAccountService($exchange, app(SignedTradingTransport::class)),
            'lighter' => new LighterAccountService($exchange),
            default => throw new InvalidArgumentException('Unsupported decentralized account.'),
        };
    }
}
