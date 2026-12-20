<?php

namespace App\Services\DecentralizedExchanges\Trading;

use App\Models\UserExchange;
use InvalidArgumentException;

class AsterAccountService implements AccountReader
{
    public function __construct(private UserExchange $exchange, private SignedTradingTransport $transport)
    {
        if ($exchange->exchange_name !== 'aster') {
            throw new InvalidArgumentException('Aster account required.');
        }
    }

    public function balance(): array
    {
        return $this->transport->execute($this->exchange, 'balance', []);
    }

    public function positions(?string $symbol = null): array
    {
        return $this->transport->execute($this->exchange, 'positions', $this->symbolParameters($symbol));
    }

    public function openOrders(?string $symbol = null): array
    {
        return $this->transport->execute($this->exchange, 'open_orders', $this->symbolParameters($symbol));
    }

    public function orderHistory(string $symbol, int $limit = 50): array
    {
        if ($limit < 1 || $limit > 1000) {
            throw new InvalidArgumentException('Invalid Aster order history limit.');
        }

        return $this->transport->execute($this->exchange, 'order_history', $this->symbolParameters($symbol) + ['limit' => $limit]);
    }

    private function symbolParameters(?string $symbol): array
    {
        if ($symbol !== null && !preg_match('/^[A-Z0-9]{2,30}$/', $symbol)) {
            throw new InvalidArgumentException('Invalid Aster symbol.');
        }

        return $symbol === null ? [] : ['symbol' => $symbol];
    }
}
