<?php

namespace App\Services\DecentralizedExchanges\Trading;

use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\AsterSignedClient;
use RuntimeException;
use Symfony\Component\Process\Process;

class SignedTradingTransport
{
    public function execute(UserExchange $exchange, string $operation, array $parameters): array
    {
        if (!$exchange->is_active || !in_array($exchange->exchange_name, ['aster', 'lighter'], true) || !$exchange->dex_credentials) {
            throw new RuntimeException('DEX account is not active or has no credentials.');
        }

        if ($exchange->exchange_name === 'aster') {
            return app(AsterSignedClient::class)->request($exchange->dex_credentials, $operation, $parameters);
        }

        $credentials = $exchange->dex_credentials;
        $identity = $exchange->exchange_name === 'lighter'
            ? ($credentials['account_index'] ?? '').':'.($credentials['key_index'] ?? '')
            : strtolower($credentials['signer_address'] ?? '');
        $lockPath = storage_path('framework/dex-'.hash('sha256', $exchange->exchange_name.':'.$identity).'.lock');
        $lock = fopen($lockPath, 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Unable to acquire the exchange account lock.');
        }

        try {
            $process = new Process([config('services.dex.python', 'python'), base_path('resources/dex/trading.py')]);
            $process->setTimeout(30);
            $process->setInput(json_encode([
                'provider' => $exchange->exchange_name,
                'credentials' => $exchange->dex_credentials,
                'operation' => $operation,
                'parameters' => $parameters,
            ], JSON_THROW_ON_ERROR));
            $process->run();
            $result = json_decode($process->getOutput(), true);
            if (!$process->isSuccessful() || !is_array($result) || !isset($result['state'])) {
                throw new RuntimeException('Exchange operation outcome is unknown; reconcile before retrying.');
            }
            if ($result['state'] === 'rejected') {
                throw new RuntimeException('Exchange rejected the request.');
            }
            if ($result['state'] !== 'accepted' || !is_array($result['data'] ?? null)) {
                throw new RuntimeException('Exchange operation outcome is unknown; reconcile before retrying.');
            }
            return $result['data'];
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $exception) {
            throw new RuntimeException('Exchange operation outcome is unknown; reconcile before retrying.');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
