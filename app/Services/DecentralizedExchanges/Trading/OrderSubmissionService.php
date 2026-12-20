<?php

namespace App\Services\DecentralizedExchanges\Trading;

use App\Models\UserExchange;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class OrderSubmissionService
{
    public function __construct(private SignedTradingTransport $transport) {}

    public function submitLighterLimitOrder(UserExchange $exchange, string $clientOrderId, string $symbol, string $quantity, string $price, bool $isAsk): object
    {
        if ($exchange->exchange_name !== 'lighter') throw new InvalidArgumentException('Lighter account required.');
        $parameters = app(LighterMarketSpecification::class)->limitOrder($symbol, $quantity, $price);
        $parameters['is_ask'] = $isAsk;
        return $this->submit($exchange, $clientOrderId, $parameters);
    }

    public function submitLighterProtectedOrder(UserExchange $exchange, string $clientOrderId, string $symbol, string $quantity, string $price, string $stopLoss, string $takeProfit, bool $isAsk): object
    {
        if ($exchange->exchange_name !== 'lighter') throw new InvalidArgumentException('Lighter account required.');
        $parameters = app(LighterMarketSpecification::class)->protectedLimitOrder($symbol, $quantity, $price, $stopLoss, $takeProfit, $isAsk);
        return $this->submit($exchange, $clientOrderId, $parameters);
    }

    public function submit(UserExchange $exchange, string $clientOrderId, array $parameters): object
    {
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('Order submission cannot run inside a database transaction.');
        }
        if (!$exchange->is_active || !in_array($exchange->exchange_name, ['aster', 'lighter'], true)) {
            throw new InvalidArgumentException('An active DEX account is required.');
        }
        if ($exchange->exchange_name === 'lighter' && (array_key_exists('stop_loss', $parameters) xor array_key_exists('take_profit', $parameters))) {
            throw new InvalidArgumentException('Both stop loss and take profit are required for a protected order.');
        }
        $credentials = $exchange->dex_credentials;
        $account = $exchange->exchange_name === 'lighter' ? ($credentials['account_index'] ?? null) : ($credentials['wallet_address'] ?? null);
        if (!is_string($account) || $account === '' || $clientOrderId === '' || strlen($clientOrderId) > 36) {
            throw new InvalidArgumentException('Invalid exchange account or client order identifier.');
        }
        $fingerprint = hash('sha256', strtolower($account));
        $parameterHash = hash('sha256', json_encode($parameters, JSON_THROW_ON_ERROR));
        $identity = ['provider' => $exchange->exchange_name, 'account_fingerprint' => $fingerprint, 'client_order_id' => $clientOrderId];

        try {
            $id = DB::table('dex_order_submissions')->insertGetId($identity + [
                'user_exchange_id' => $exchange->id, 'parameter_hash' => $parameterHash,
                'parameters' => json_encode($parameters, JSON_THROW_ON_ERROR), 'state' => 'dispatching',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            $existing = DB::table('dex_order_submissions')->where($identity)->first();
            if (!$existing) throw $exception;
            if ((int) $existing->user_exchange_id !== (int) $exchange->id || !hash_equals($existing->parameter_hash, $parameterHash)) {
                throw new RuntimeException('Client order identifier is already in use.');
            }
            return $existing;
        }

        try {
            if ($exchange->exchange_name === 'aster') {
                $result = (new AsterTradingService($exchange, $this->transport))->createLimitOrder(
                    $parameters['symbol'], $parameters['side'], $parameters['quantity'], $parameters['price'], $clientOrderId,
                );
                if (($result['symbol'] ?? null) !== $parameters['symbol'] || ($result['clientOrderId'] ?? null) !== $clientOrderId
                    || !isset($result['orderId']) || !preg_match('/^[0-9]+$/', (string) $result['orderId'])) {
                    throw new RuntimeException('Exchange returned an unexpected order; reconcile before retrying.');
                }
                $updates = ['state' => 'submitted', 'exchange_order_id' => (string) $result['orderId'], 'exchange_status' => $result['status'] ?? null];
            } else {
                if (!ctype_digit($clientOrderId) || (string) (int) $clientOrderId !== $clientOrderId || (int) $clientOrderId < 1) {
                    throw new InvalidArgumentException('Invalid Lighter client order identifier.');
                }
                $trading = new LighterTradingService($exchange, $this->transport);
                $result = array_key_exists('stop_loss', $parameters) && array_key_exists('take_profit', $parameters)
                    ? $trading->createProtectedLimitOrder(
                        $parameters['market_index'], (int) $clientOrderId, $parameters['base_amount'], $parameters['price'],
                        $parameters['is_ask'], $parameters['stop_loss'], $parameters['take_profit'],
                    )
                    : $trading->createLimitOrder(
                        $parameters['market_index'], (int) $clientOrderId, $parameters['base_amount'], $parameters['price'], $parameters['is_ask'],
                        $parameters['reduce_only'] ?? false,
                    );
                if (!is_string($result['transaction_hash'] ?? null) || $result['transaction_hash'] === '') {
                    throw new RuntimeException('Exchange returned an invalid transaction; reconcile before retrying.');
                }
                $updates = ['state' => 'submitted', 'transaction_hash' => $result['transaction_hash']];
            }
            DB::table('dex_order_submissions')->where('id', $id)->where('state', '!=', 'reconciled')->update($updates + ['updated_at' => now()]);
        } catch (\Throwable $exception) {
            DB::table('dex_order_submissions')->where('id', $id)->where('state', '!=', 'reconciled')->update(['state' => 'unknown', 'updated_at' => now()]);
            throw $exception;
        }

        return DB::table('dex_order_submissions')->where('id', $id)->first();
    }

    public function reconcile(UserExchange $exchange, int $submissionId): object
    {
        $submission = DB::table('dex_order_submissions')->where('id', $submissionId)->where('user_exchange_id', $exchange->id)->first();
        if (!$submission || !$exchange->is_active || $submission->provider !== $exchange->exchange_name) {
            throw new InvalidArgumentException('Submission not found or exchange account is inactive.');
        }
        $credentials = $exchange->dex_credentials;
        $account = $submission->provider === 'lighter' ? ($credentials['account_index'] ?? null) : ($credentials['wallet_address'] ?? null);
        if (!is_string($account) || $account === '' || !hash_equals($submission->account_fingerprint, hash('sha256', strtolower($account)))) {
            throw new InvalidArgumentException('Submission belongs to a different exchange account.');
        }
        $parameters = json_decode($submission->parameters, true, flags: JSON_THROW_ON_ERROR);
        if ($submission->provider === 'aster') {
            $order = (new AsterTradingService($exchange, $this->transport))->getOrder($parameters['symbol'], $submission->client_order_id);
            if (($order['symbol'] ?? null) !== $parameters['symbol'] || ($order['clientOrderId'] ?? null) !== $submission->client_order_id) {
                throw new RuntimeException('Exchange returned an unexpected order.');
            }
            $orderId = $order['orderId'] ?? null;
            $status = $order['status'] ?? null;
        } else {
            if (!ctype_digit($submission->client_order_id) || (string) (int) $submission->client_order_id !== $submission->client_order_id
                || (int) $submission->client_order_id < 1 || !is_int($parameters['market_index'] ?? null)) {
                throw new RuntimeException('Invalid saved Lighter order identity.');
            }
            $result = (new LighterTradingService($exchange, $this->transport))->getOrder((int) $submission->client_order_id);
            if (!is_array($result['orders'] ?? null) || !array_is_list($result['orders'])) {
                throw new RuntimeException('Invalid exchange order response.');
            }
            $matches = array_values(array_filter($result['orders'], fn ($order) =>
                is_array($order) && (string) ($order['client_order_index'] ?? '') === $submission->client_order_id
                && isset($order['market_index']) && is_numeric($order['market_index'])
                && (string) $order['market_index'] === (string) $parameters['market_index']));
            if (count($matches) !== 1) throw new RuntimeException('Order status is not yet available.');
            $orderId = $matches[0]['order_index'] ?? null;
            $status = $matches[0]['status'] ?? null;
            if ((!is_int($orderId) && !is_string($orderId)) || !preg_match('/^[1-9][0-9]*$/', (string) $orderId)
                || (string) (int) $orderId !== (string) $orderId) {
                throw new RuntimeException('Invalid exchange order identifier.');
            }
        }
        if ($orderId === null || !is_string($status) || $status === '') throw new RuntimeException('Invalid exchange order response.');
        DB::table('dex_order_submissions')->where('id', $submissionId)->update([
            'state' => 'reconciled', 'exchange_order_id' => (string) $orderId, 'exchange_status' => $status, 'updated_at' => now(),
        ]);
        return DB::table('dex_order_submissions')->where('id', $submissionId)->first();
    }
}
