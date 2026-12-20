<?php

namespace App\Services\DecentralizedExchanges\Trading;

use App\Models\UserExchange;
use InvalidArgumentException;

class AsterTradingService
{
    public function __construct(private UserExchange $exchange, private SignedTradingTransport $transport)
    {
        if ($exchange->exchange_name !== 'aster') throw new InvalidArgumentException('Aster account required.');
    }

    public function createLimitOrder(string $symbol, string $side, string $quantity, string $price, string $clientOrderId): array
    {
        if (!preg_match('/^[A-Z0-9]{2,30}$/', $symbol) || !in_array($side, ['BUY', 'SELL'], true)
            || !$this->positiveDecimal($quantity) || !$this->positiveDecimal($price)
            || !preg_match('/^[.A-Za-z0-9_:\/-]{1,36}$/', $clientOrderId)) {
            throw new InvalidArgumentException('Invalid Aster order parameters.');
        }
        return $this->transport->execute($this->exchange, 'create_limit_order', [
            'symbol' => $symbol, 'side' => $side, 'type' => 'LIMIT', 'quantity' => $quantity,
            'price' => $price, 'timeInForce' => 'GTC', 'newClientOrderId' => $clientOrderId,
        ]);
    }

    public function cancelOrder(string $symbol, string $orderId): array
    {
        if (!preg_match('/^[A-Z0-9]{2,30}$/', $symbol) || !preg_match('/^[0-9]+$/', $orderId)) {
            throw new InvalidArgumentException('Invalid Aster order identifier.');
        }
        return $this->transport->execute($this->exchange, 'cancel_order', ['symbol' => $symbol, 'orderId' => $orderId]);
    }

    public function getOrder(string $symbol, string $clientOrderId): array
    {
        if (!preg_match('/^[A-Z0-9]{2,30}$/', $symbol) || !preg_match('/^[.A-Za-z0-9_:\/-]{1,36}$/', $clientOrderId)) {
            throw new InvalidArgumentException('Invalid Aster order identifier.');
        }
        return $this->transport->execute($this->exchange, 'get_order', ['symbol' => $symbol, 'origClientOrderId' => $clientOrderId]);
    }

    public function amendOrder(string $symbol, string $orderId, string $quantity, string $price): array
    {
        if (!preg_match('/^[A-Z0-9]{2,30}$/', $symbol) || !preg_match('/^[0-9]+$/', $orderId)
            || !$this->positiveDecimal($quantity) || !$this->positiveDecimal($price)) {
            throw new InvalidArgumentException('Invalid Aster order parameters.');
        }
        return $this->transport->execute($this->exchange, 'amend_order', [
            'symbol' => $symbol, 'orderId' => $orderId, 'quantity' => $quantity, 'price' => $price,
        ]);
    }

    private function positiveDecimal(string $value): bool
    {
        return (bool) preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/', $value) && (bool) preg_match('/[1-9]/', $value);
    }
}
