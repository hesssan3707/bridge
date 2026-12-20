<?php

namespace App\Services\DecentralizedExchanges;

use App\Models\UserExchange;
use Symfony\Component\Process\Process;

class ConnectionValidator
{
    public function validate(UserExchange $exchange): bool
    {
        if (!in_array($exchange->exchange_name, ['lighter', 'aster'], true) || !$exchange->dex_credentials) {
            return false;
        }

        if ($exchange->exchange_name === 'aster') {
            try {
                app(AsterSignedClient::class)->request($exchange->dex_credentials, 'account');
                return true;
            } catch (\Throwable $exception) {
                return false;
            }
        }

        $privateKey = $exchange->dex_credentials['private_key'] ?? '';
        if (is_string($privateKey) && preg_match('/^(?:0x)?[0-9a-fA-F]{64}$/i', $privateKey)) {
            try {
                return app(LighterKeyValidator::class)->validate($exchange->dex_credentials);
            } catch (\Throwable $exception) {
                return false;
            }
        }

        $process = new Process([
            config('services.dex.python', 'python'),
            base_path('resources/dex/validate_connection.py'),
        ]);
        $process->setTimeout(30);
        $process->setInput(json_encode([
            'provider' => $exchange->exchange_name,
            'credentials' => $exchange->dex_credentials,
        ], JSON_THROW_ON_ERROR));

        try {
            $process->run();
            $result = json_decode($process->getOutput(), true);
            return $process->isSuccessful() && ($result['valid'] ?? false) === true;
        } catch (\Throwable $exception) {
            return false;
        }
    }
}
