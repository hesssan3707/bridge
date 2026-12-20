<?php

namespace App\Services\Exchanges;

class ExchangeConnectionTester
{
    public function test(string $name, string $key, string $secret, bool $demo, ?string $passphrase = null): bool
    {
        $service = ExchangeFactory::create($name, $key, $secret, $demo, $passphrase);

        try {
            $service->getAccountBalance();
            return true;
        } catch (\Throwable $exception) {
            if ($demo && $name === 'weex') return false;
        }

        try {
            if ($name === 'binance') {
                $service = new BinanceSpotApiService($demo);
                $service->setCredentials($key, $secret);
            }
            $service->getSpotAccountBalance();
            return true;
        } catch (\Throwable $exception) {
            return false;
        }
    }
}
