<?php

namespace App\Services\Exchanges;

use App\Models\Order;
use App\Models\UserExchange;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FuturesOrderDispatch
{
    public function recoverAccepted(int $dispatchId): Order
    {
        return DB::transaction(function () use ($dispatchId): Order {
            $dispatch = DB::table('futures_order_dispatches')->where('id', $dispatchId)->lockForUpdate()->first();
            if (!$dispatch || $dispatch->state !== 'accepted' || !$dispatch->exchange_order_id) {
                throw new RuntimeException('Accepted dispatch not found.');
            }
            $attributes = json_decode($dispatch->local_attributes, true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($attributes) || array_key_exists('order_id', $attributes)) {
                throw new RuntimeException('Invalid saved order attributes.');
            }
            $order = $dispatch->local_order_id ? Order::whereKey($dispatch->local_order_id)
                ->where('user_exchange_id', $dispatch->user_exchange_id)->where('status', 'expired')->firstOrFail() : new Order();
            if (!$dispatch->local_order_id && (int) ($attributes['user_exchange_id'] ?? 0) !== (int) $dispatch->user_exchange_id) {
                throw new RuntimeException('Invalid saved exchange account.');
            }
            $order->forceFill($attributes + ['order_id' => $dispatch->exchange_order_id])->save();
            DB::table('futures_order_dispatches')->where('id', $dispatchId)->update([
                'state' => 'recorded', 'local_order_id' => $order->id, 'updated_at' => now(),
            ]);

            return $order;
        });
    }

    public function dispatch(ExchangeApiServiceInterface $service, UserExchange $exchange, array $parameters, array $attributes, ?Order $existing = null): Order
    {
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('Order dispatch must run outside a database transaction.');
        }
        $clientId = $parameters['orderLinkId'] ?? null;
        $symbol = $parameters['symbol'] ?? null;
        if (!is_string($clientId) || $clientId === '' || !is_string($symbol) || $symbol === '') {
            throw new RuntimeException('Order dispatch requires a client identifier and symbol.');
        }
        $unresolved = DB::table('futures_order_dispatches')->where('user_exchange_id', $exchange->id)
            ->where('is_demo', (bool) $exchange->is_demo_active)->where('symbol', $symbol)
            ->whereIn('state', ['dispatching', 'accepted'])->exists();
        if ($unresolved) {
            throw new RuntimeException('A previous order has an unresolved outcome; reconcile it before submitting another order.');
        }

        $id = DB::table('futures_order_dispatches')->insertGetId([
            'user_exchange_id' => $exchange->id, 'is_demo' => (bool) $exchange->is_demo_active,
            'symbol' => $symbol, 'client_order_id' => $clientId, 'local_order_id' => $existing?->id,
            'order_parameters' => json_encode($parameters, JSON_THROW_ON_ERROR),
            'local_attributes' => json_encode($attributes, JSON_THROW_ON_ERROR),
            'state' => 'dispatching', 'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $response = $service->createOrder($parameters);
        } catch (\Throwable $exception) {
            throw new RuntimeException('نتیجه ارسال سفارش نامشخص است. پیش از ارسال مجدد، سفارش را در صرافی بررسی کنید.', previous: $exception);
        }
        $exchangeId = $response['orderId'] ?? null;
        if ((!is_string($exchangeId) && !is_int($exchangeId)) || (string) $exchangeId === '') {
            throw new RuntimeException('Order outcome is unknown; reconcile before retrying.');
        }
        DB::table('futures_order_dispatches')->where('id', $id)->update([
            'state' => 'accepted', 'exchange_order_id' => (string) $exchangeId, 'updated_at' => now(),
        ]);

        return DB::transaction(function () use ($id, $existing, $attributes, $exchangeId): Order {
            $order = $existing ?? new Order();
            $order->forceFill($attributes + ['order_id' => (string) $exchangeId])->save();
            DB::table('futures_order_dispatches')->where('id', $id)->update([
                'state' => 'recorded', 'local_order_id' => $order->id, 'updated_at' => now(),
            ]);
            return $order;
        });
    }
}
