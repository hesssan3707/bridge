<?php

namespace App\Services\DecentralizedExchanges;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class AsterSignedClient
{
    public function __construct(private AsterSigner $signer) {}

    public function request(array $credentials, string $operation, array $parameters = []): array
    {
        $operations = [
            'account' => ['GET', '/fapi/v3/account'],
            'balance' => ['GET', '/fapi/v3/balance'],
            'positions' => ['GET', '/fapi/v3/positionRisk'],
            'open_orders' => ['GET', '/fapi/v3/openOrders'],
            'order_history' => ['GET', '/fapi/v3/allOrders'],
            'create_limit_order' => ['POST', '/fapi/v3/order'],
            'cancel_order' => ['DELETE', '/fapi/v3/order'],
            'amend_order' => ['PUT', '/fapi/v3/order'],
            'get_order' => ['GET', '/fapi/v3/order'],
            'spot_account' => ['GET', '/api/v3/account'],
            'spot_create_order' => ['POST', '/api/v3/order'],
            'spot_get_order' => ['GET', '/api/v3/order'],
            'spot_cancel_order' => ['DELETE', '/api/v3/order'],
        ];
        if (!isset($operations[$operation]) || !isset($credentials['wallet_address'], $credentials['signer_address'], $credentials['private_key'])
            || !preg_match('/^0x[0-9a-fA-F]{40}$/', $credentials['wallet_address'])
            || array_intersect(array_keys($parameters), ['user', 'signer', 'nonce', 'signature'])) {
            throw new InvalidArgumentException('Invalid Aster request.');
        }

        $lock = fopen(storage_path('framework/dex-'.hash('sha256', 'aster:'.strtolower($credentials['signer_address'])).'.lock'), 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Unable to acquire the exchange account lock.');
        }

        try {
            $isSpot = str_starts_with($operation, 'spot_');
            if (! $isSpot) {
                $parameters['user'] = $credentials['wallet_address'];
            }
            $parameters['signer'] = $credentials['signer_address'];
            $parameters['nonce'] = (string) (int) (microtime(true) * 1000000);
            $query = http_build_query($parameters, '', '&', PHP_QUERY_RFC1738);
            $signature = $this->signer->sign($query, $credentials['private_key'], $credentials['signer_address']);
            [$method, $path] = $operations[$operation];
            try {
                $host = $isSpot ? 'https://sapi.asterdex.com' : 'https://fapi3.asterdex.com';
                $response = Http::timeout(15)->connectTimeout(10)->send($method, $host.$path.'?'.$query.'&signature='.$signature);
            } catch (\Throwable $exception) {
                throw new RuntimeException('Exchange operation outcome is unknown; reconcile before retrying.');
            }
            if ($response->status() >= 400 && $response->status() < 500 && $response->status() !== 408) {
                throw new RuntimeException('Exchange rejected the request.');
            }
            $data = $response->json();
            $listOperation = in_array($operation, ['balance', 'positions', 'open_orders', 'order_history'], true);
            if (!$response->successful() || !is_array($data)
                || ($operation === 'account' && (!is_bool($data['canTrade'] ?? null) || !is_array($data['assets'] ?? null)))
                || ($operation === 'spot_account' && (!is_bool($data['canTrade'] ?? null) || !is_array($data['balances'] ?? null)))
                || ($listOperation && !array_is_list($data))
                || (!$listOperation && !in_array($operation, ['account', 'spot_account'], true) && (!isset($data['orderId'], $data['symbol'])))) {
                throw new RuntimeException('Exchange operation outcome is unknown; reconcile before retrying.');
            }

            return $data;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
