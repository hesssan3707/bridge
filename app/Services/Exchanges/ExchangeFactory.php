<?php

namespace App\Services\Exchanges;

use App\Models\UserExchange;
use App\Services\Exchanges\BybitApiService;
use App\Services\Exchanges\BinanceApiService;
use App\Services\Exchanges\BingXApiService;
use App\Services\Exchanges\LBankApiService;
use Illuminate\Support\Facades\Log;

class ExchangeFactory
{
    /**
     * Create an exchange API service instance based on exchange name
     */
    public static function create(string $exchangeName, ?string $apiKey = null, ?string $apiSecret = null, ?bool $isDemo = null, ?string $passphrase = null): ExchangeApiServiceInterface
    {
        switch (strtolower($exchangeName)) {
            case 'bybit':
                $service = new BybitApiService($isDemo);
                break;
                
            case 'binance':
                $service = new BinanceApiService($isDemo);
                break;
                
            case 'bingx':
                $service = new BingXApiService($isDemo);
                break;

            case 'lbank':
                $service = new LBankApiService($isDemo);
                break;

            case 'weex':
                $service = new WeexApiService($isDemo);
                $service->setPassphrase($passphrase);
                break;
                
            default:
                throw new \InvalidArgumentException("Unsupported exchange: {$exchangeName}");
        }

        // Set credentials if provided
        if ($apiKey && $apiSecret) {
            $service->setCredentials($apiKey, $apiSecret);
        }

        return $service;
    }

    /**
     * Create an exchange API service instance for a user's exchange account
     */
    public static function createForUserExchange(UserExchange $userExchange): ExchangeApiServiceInterface
    {
        if (!$userExchange->is_active) {
            throw new \Exception("Exchange account is not active");
        }

        // Get the correct credentials based on demo mode status
        $credentials = $userExchange->getCurrentApiCredentials();

        $service = self::create(
            $userExchange->exchange_name,
            $credentials['api_key'],
            $credentials['api_secret'],
            $credentials['is_demo'],
            $credentials['api_passphrase'] ?? null
        );

        return $service;
    }

    /**
     * Create an exchange API service instance for a user's exchange account with forced credential type
     */
    public static function createForUserExchangeWithCredentialType(UserExchange $userExchange, string $credentialType = 'auto'): ExchangeApiServiceInterface
    {
        if (!$userExchange->is_active) {
            throw new \Exception("Exchange account is not active");
        }

        // Get the specific credentials based on credential type
        $credentials = $userExchange->getApiCredentials($credentialType);

        $service = self::create(
            $userExchange->exchange_name,
            $credentials['api_key'],
            $credentials['api_secret'],
            $credentials['is_demo'],
            $credentials['api_passphrase'] ?? null
        );

        return $service;
    }

    /**
     * Create an exchange API service instance for a user's active exchange
     */
    public static function createForUser(int $userId, ?string $exchangeName = null): ExchangeApiServiceInterface
    {
        $user = \App\Models\User::find($userId);
        $credentialType = 'auto';
        
        if ($user && $user->isInvestor()) {
            // Investors always use real account credentials
            $credentialType = 'real';

            // If watcher has a specific exchange they are currently viewing, and no specific exchangeName is requested
            if (!$exchangeName && $user->current_exchange_id) {
                $userExchange = UserExchange::find($user->current_exchange_id);
                if ($userExchange && $userExchange->user_id == $user->parent_id && $userExchange->is_active) {
                    return self::createForUserExchangeWithCredentialType($userExchange, $credentialType);
                }
            }
            $userId = $user->parent_id;
        }

        $query = UserExchange::where('user_id', $userId)->active();
        
        if ($exchangeName) {
            $query->where('exchange_name', $exchangeName);
        } else {
            // Use default exchange if no specific exchange is requested
            $query->where('is_default', true);
        }

        $userExchange = $query->first();

        if (!$userExchange) {
            if ($exchangeName) {
                throw new \Exception("No active {$exchangeName} exchange found for user");
            } else {
                throw new \Exception("No active default exchange found for user");
            }
        }

        return self::createForUserExchangeWithCredentialType($userExchange, $credentialType);
    }

    /**
     * Get all supported exchange names
     */
    public static function getSupportedExchanges(): array
    {
        return array_values(array_intersect(array_keys(UserExchange::getAvailableExchanges()), ['bybit', 'binance', 'bingx', 'lbank', 'weex']));
    }

    /**
     * Check if an exchange is supported
     */
    public static function isSupported(string $exchangeName): bool
    {
        return in_array(strtolower($exchangeName), self::getSupportedExchanges());
    }

    /**
     * Test connection for a user exchange
     */
    public static function testUserExchangeConnection(UserExchange $userExchange): bool
    {
        try {
            $credentials = $userExchange->getCurrentApiCredentials();
            return app(ExchangeConnectionTester::class)->test(
                $userExchange->exchange_name,
                $credentials['api_key'],
                $credentials['api_secret'],
                $credentials['is_demo'],
                $credentials['api_passphrase'] ?? null
            );
        } catch (\Exception $e) {
            Log::error("Exchange connection test failed", [
                'user_exchange_id' => $userExchange->id,
                'exchange' => $userExchange->exchange_name,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
}
