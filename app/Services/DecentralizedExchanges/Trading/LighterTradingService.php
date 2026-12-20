<?php

namespace App\Services\DecentralizedExchanges\Trading;

use App\Models\UserExchange;
use InvalidArgumentException;

class LighterTradingService
{
    public function __construct(private UserExchange $exchange, private SignedTradingTransport $transport)
    {
        if ($exchange->exchange_name !== 'lighter') throw new InvalidArgumentException('Lighter account required.');
    }

    public function createLimitOrder(int $marketIndex, int $clientOrderIndex, int $baseUnits, int $priceUnits, bool $isAsk, bool $reduceOnly = false): array
    {
        if ($marketIndex < 0 || $clientOrderIndex < 1 || $baseUnits < 1 || $priceUnits < 1 || $priceUnits > 4294967295) {
            throw new InvalidArgumentException('Invalid Lighter order parameters.');
        }
        return $this->transport->execute($this->exchange, 'create_limit_order', [
            'market_index' => $marketIndex, 'client_order_index' => $clientOrderIndex, 'base_amount' => $baseUnits,
            'price' => $priceUnits, 'is_ask' => $isAsk, 'reduce_only' => $reduceOnly,
        ]);
    }

    public function createProtectedLimitOrder(int $marketIndex, int $clientOrderIndex, int $baseUnits, int $priceUnits, bool $isAsk, int $stopLoss, int $takeProfit): array
    {
        if ($marketIndex < 0 || $clientOrderIndex < 1 || $clientOrderIndex >= 281474976710656 || $baseUnits < 1
            || $priceUnits < 1 || $priceUnits > 4294967295 || $stopLoss < 1 || $stopLoss > 4294967295
            || $takeProfit < 1 || $takeProfit > 4294967295
            || ($isAsk ? ($stopLoss <= $priceUnits || $takeProfit >= $priceUnits) : ($stopLoss >= $priceUnits || $takeProfit <= $priceUnits))) {
            throw new InvalidArgumentException('Invalid protected Lighter order parameters.');
        }

        return $this->transport->execute($this->exchange, 'create_protected_limit_order', [
            'market_index' => $marketIndex, 'client_order_index' => $clientOrderIndex, 'base_amount' => $baseUnits,
            'price' => $priceUnits, 'is_ask' => $isAsk, 'stop_loss' => $stopLoss, 'take_profit' => $takeProfit,
        ]);
    }

    public function cancelOrder(int $marketIndex, int $orderIndex): array
    {
        if ($marketIndex < 0 || $orderIndex < 1) throw new InvalidArgumentException('Invalid Lighter order identifier.');
        return $this->transport->execute($this->exchange, 'cancel_order', ['market_index' => $marketIndex, 'order_index' => $orderIndex]);
    }

    public function amendOrder(int $marketIndex, int $orderIndex, int $baseUnits, int $priceUnits): array
    {
        if ($marketIndex < 0 || $orderIndex < 1 || $baseUnits < 1 || $priceUnits < 1 || $priceUnits > 4294967295) {
            throw new InvalidArgumentException('Invalid Lighter order parameters.');
        }
        return $this->transport->execute($this->exchange, 'amend_order', [
            'market_index' => $marketIndex, 'order_index' => $orderIndex, 'base_amount' => $baseUnits, 'price' => $priceUnits,
        ]);
    }

    public function getOrder(int $clientOrderIndex, ?int $marketIndex = null): array
    {
        if ($clientOrderIndex < 1) throw new InvalidArgumentException('Invalid Lighter client order identifier.');
        $parameters = ['client_order_index' => $clientOrderIndex];
        if ($marketIndex !== null) $parameters['market_index'] = $marketIndex;
        return $this->transport->execute($this->exchange, 'get_order', $parameters);
    }
}
