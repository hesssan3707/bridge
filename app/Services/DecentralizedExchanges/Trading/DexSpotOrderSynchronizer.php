<?php

namespace App\Services\DecentralizedExchanges\Trading;

use App\Models\SpotOrder;
use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\LighterMarketData;
use RuntimeException;

class DexSpotOrderSynchronizer
{
    public function sync(SpotOrder $order, UserExchange $exchange): bool
    {
        if ($order->is_demo || ! $exchange->is_active || (int) $order->user_exchange_id !== (int) $exchange->id) {
            throw new RuntimeException('Order account is unavailable.');
        }

        if ($exchange->exchange_name === 'aster') {
            $parameters = ['symbol' => $order->symbol];
            if ($order->order_id) $parameters['orderId'] = $order->order_id;
            elseif ($order->order_link_id) $parameters['origClientOrderId'] = $order->order_link_id;
            else throw new RuntimeException('Missing order identifier.');
            $item = app(SignedTradingTransport::class)->execute($exchange, 'spot_get_order', $parameters);
            if (($item['symbol'] ?? null) !== $order->symbol
                || ($order->order_id && (string) ($item['orderId'] ?? '') !== (string) $order->order_id)
                || (isset($item['clientOrderId']) && $order->order_link_id && $item['clientOrderId'] !== $order->order_link_id)) {
                throw new RuntimeException('Exchange returned a different order.');
            }
            $filled = $item['executedQty'] ?? null;
            $quote = $item['cummulativeQuoteQty'] ?? $item['cumulativeQuoteQty'] ?? null;
            $orderId = $item['orderId'] ?? null;
        } elseif ($exchange->exchange_name === 'lighter') {
            $clientId = (string) $order->order_link_id;
            if (! preg_match('/^[1-9][0-9]*$/', $clientId) || (string) (int) $clientId !== $clientId) {
                throw new RuntimeException('Missing Lighter client order identifier.');
            }
            $marketId = $order->raw_response['market_index'] ?? null;
            if ($marketId === null) {
                $markets = array_values(array_filter(app(LighterMarketData::class)->spotMarkets(), fn ($market) => $market['symbol'] === $order->symbol));
                if (count($markets) !== 1) throw new RuntimeException('Spot market identifier is unavailable.');
                $marketId = $markets[0]['market_id'];
            }
            $result = (new LighterTradingService($exchange, app(SignedTradingTransport::class)))->getOrder((int) $clientId, (int) $marketId);
            if (! is_array($result['orders'] ?? null)) throw new RuntimeException('Invalid exchange order response.');
            $matches = array_values(array_filter($result['orders'], fn ($item) => is_array($item)
                && (string) ($item['client_order_index'] ?? '') === $clientId
                && (string) ($item['market_index'] ?? '') === (string) $marketId
                && (! isset($item['market_kind']) || $item['market_kind'] === 'spot')
                && (! isset($item['owner_account_index']) || (string) $item['owner_account_index'] === (string) ($exchange->dex_credentials['account_index'] ?? ''))));
            if (count($matches) !== 1) return false;
            $item = $matches[0];
            $filled = $item['filled_base_amount'] ?? null;
            $quote = $item['filled_quote_amount'] ?? null;
            $orderId = $item['order_index'] ?? null;
        } else {
            throw new RuntimeException('Unsupported exchange.');
        }

        $status = strtoupper(str_replace('-', '_', (string) ($item['status'] ?? '')));
        $mapped = match (true) {
            in_array($status, ['NEW', 'OPEN', 'ACTIVE', 'PENDING'], true) => is_numeric($filled) && (float) $filled > 0 ? 'PartiallyFilled' : 'New',
            in_array($status, ['PARTIALLY_FILLED', 'PARTIALLYFILLED'], true) => 'PartiallyFilled',
            $status === 'FILLED' => 'Filled',
            in_array($status, ['CANCELED', 'CANCELLED', 'EXPIRED'], true), str_starts_with($status, 'CANCELED_') => 'cancelled',
            $status === 'REJECTED' => 'Rejected',
            default => null,
        };
        if ($mapped === null) return false;
        if ($orderId !== null && ! preg_match('/^[0-9]+$/', (string) $orderId)) throw new RuntimeException('Invalid order identifier.');
        if ($orderId !== null) $order->order_id = (string) $orderId;
        $order->status = $mapped;
        if (is_numeric($filled) && (float) $filled >= 0) $order->executed_qty = $filled;
        if (is_numeric($filled) && (float) $filled > 0 && is_numeric($quote) && (float) $quote >= 0) {
            $order->executed_price = (float) $quote / (float) $filled;
        }
        if ($mapped === 'Filled' && ! $order->filled_at) $order->filled_at = now();
        if ($mapped === 'cancelled' && ! $order->cancelled_at) $order->cancelled_at = now();
        $order->order_updated_at = now();
        $order->save();
        return true;
    }
}
