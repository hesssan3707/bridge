<?php

namespace App\Services\Exchanges;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BinanceApiService implements ExchangeApiServiceInterface
{
    private $apiKey;
    private $apiSecret;
    private $baseUrl;
    private $recvWindow = 5000;

    public function __construct(?bool $isDemo = null)
    {
        // Use parameter if provided, otherwise default to false (real account)
        $isDemo = $isDemo ?? false;
        
        // Testnet URL: https://testnet.binancefuture.com
        $this->baseUrl = $isDemo ? 'https://testnet.binancefuture.com' : 'https://fapi.binance.com';
    }

    public function setCredentials(string $apiKey, string $apiSecret): void
    {
        $this->apiKey = $apiKey;
        $this->apiSecret = $apiSecret;
    }

    private function generateSignature(string $query): string
    {
        if (!$this->apiSecret) {
            throw new \Exception('API secret is not set');
        }
        return hash_hmac('sha256', $query, $this->apiSecret);
    }

    private function sendRequestWithoutCredentials(string $method, string $endpoint, array $params = [])
    {
        $headers = [];
        $client = Http::withHeaders($headers)->timeout(10)->connectTimeout(5);

        $response = $client->{$method}("{$this->baseUrl}{$endpoint}", $params);

        $responseData = $response->json();

        if ($response->failed() || (isset($responseData['code']) && $responseData['code'] != 200)) {
            $errorCode = $responseData['code'] ?? 'N/A';
            $errorMsg = $responseData['msg'] ?? 'Unknown error';
            $requestBody = json_encode($params);
            $fullResponse = $response->body();
            
            // Provide better error messages for demo account issues
            $isDemoMode = strpos($this->baseUrl, 'testnet') !== false;
            $userFriendlyMessage = $this->getUserFriendlyErrorMessage($errorCode, $errorMsg, $isDemoMode);
            
            throw new \Exception($userFriendlyMessage);
        }

        return $responseData;
    }

    private function sendRequest(string $method, string $endpoint, array $params = [], $isPost = false)
    {
        if (!$this->apiKey || !$this->apiSecret) {
            throw new \Exception('API credentials not set. Please ensure the exchange is properly configured.');
        }

        $timestamp = intval(microtime(true) * 1000);
        $params['timestamp'] = $timestamp;
        $params['recvWindow'] = $this->recvWindow;

        $queryString = http_build_query($params, '', '&');
        $signature = $this->generateSignature($queryString);
        $params['signature'] = $signature;

        $headers = [
            'X-MBX-APIKEY' => $this->apiKey,
        ];

        $client = Http::withHeaders($headers)->timeout(10)->connectTimeout(5);

        if ($isPost) {
            $response = $client->post("{$this->baseUrl}{$endpoint}", $params);
        } else if ($method === 'delete') {
            $response = $client->delete("{$this->baseUrl}{$endpoint}", $params);
        }
        else {
            $response = $client->get("{$this->baseUrl}{$endpoint}", $params);
        }

        $responseData = $response->json();

        if ($response->failed() || (isset($responseData['code']) && $responseData['code'] != 200)) {
            $errorCode = $responseData['code'] ?? 'N/A';
            $errorMsg = $responseData['msg'] ?? 'Unknown error';
            $isDemoMode = strpos($this->baseUrl, 'testnet') !== false;
            $userFriendlyMessage = $this->getUserFriendlyErrorMessage($errorCode, $errorMsg, $isDemoMode);
            throw new \Exception($userFriendlyMessage);
        }

        return $responseData;
    }

    public function getInstrumentsInfo(string $symbol = null): array
    {
        $info = $this->sendRequest('get', '/fapi/v1/exchangeInfo');
        $symbols = collect($info['symbols']);

        if ($symbol) {
            $symbols = $symbols->where('symbol', $symbol);
        }

        return ['list' => $symbols->values()->all()];
    }

    public function createOrder(array $orderData): array
    {
        return $this->sendRequest('post', '/fapi/v1/order', $orderData, true);
    }

    public function getOpenOrdersBySymbol(string $symbol): array
    {
        return $this->sendRequest('get', '/fapi/v1/openOrders', ['symbol' => $symbol]);
    }

    public function getHistoryOrder(string $orderId): array
    {
        throw new \Exception('Binance requires symbol to get order history. Use getOrder with symbol.');
    }

    public function cancelOrderWithSymbol(string $orderId, string $symbol): array
    {
        return $this->sendRequest('delete', '/fapi/v1/order', ['symbol' => $symbol, 'orderId' => $orderId]);
    }

    public function amendOrder(array $params): array
    {
        // Binance Futures API uses PUT /fapi/v1/order to amend
        // Required: symbol, orderId (or origClientOrderId)
        // Optional: side, quantity, price, etc.
        return $this->sendRequest('put', '/fapi/v1/order', $params, true);
    }

    public function getPositions(string $symbol = null): array
    {
        $params = [];
        if ($symbol) {
            $params['symbol'] = $symbol;
        }
        $positions = $this->sendRequest('get', '/fapi/v2/positionRisk', $params);
        return ['list' => $positions];
    }

    public function setTradingStop(array $params): array
    {
        // Binance uses the 'STOP_MARKET' or 'TAKE_PROFIT_MARKET' order type to set SL/TP
        // This requires creating a new order.
        $orderParams = [
            'symbol' => $params['symbol'],
            'side' => $params['side'] === 'Buy' ? 'SELL' : 'BUY', // Opposite side to close
            'positionSide' => $params['positionSide'],
            'type' => 'STOP_MARKET',
            'stopPrice' => (string)$params['stopLoss'],
            'closePosition' => 'true', // This indicates it's a SL/TP order
        ];
        return $this->createOrder($orderParams);
    }

    public function switchPositionMode(bool $hedgeMode, ?string $symbol = null): array
    {
        $result = $this->sendRequest('post', '/fapi/v1/positionSide/dual', [
            'dualSidePosition' => $hedgeMode ? 'true' : 'false'
        ], true);

        // Duplicate info log removed; rely on higher-level controller logging

        return $result;
    }

    public function getPositionIdx(array $position): int
    {
        if (isset($position['positionSide'])) {
            $side = strtoupper($position['positionSide']);
            if ($side === 'LONG') {
                return 1;
            } elseif ($side === 'SHORT') {
                return 2;
            }
        }
        return 0; // One-way mode
    }

    public function getClosedPnl(string $symbol, int $limit = 50, ?int $startTime = null): array
    {
        $params = [
            'symbol' => $symbol,
            'limit' => $limit,
        ];

        if ($startTime) {
            $params['startTime'] = $startTime;
        }

        return $this->sendRequest('get', '/fapi/v1/userTrades', $params);
    }

    public function getWalletBalance(string $accountType = 'FUTURES', ?string $coin = null): array
    {
        // Binance futures balance is fetched from /fapi/v2/balance
        $balanceInfo = $this->sendRequest('get', '/fapi/v2/balance');
        $filteredBalance = [];
        if($coin) {
            foreach($balanceInfo as $balance) {
                if($balance['asset'] === $coin) {
                    $filteredBalance[] = $balance;
                }
            }
            return ['list' => $filteredBalance];
        }
        return ['list' => $balanceInfo];
    }

    public function getTickerInfo(string $symbol): array
    {
        $ticker = $this->sendRequestWithoutCredentials('get', '/fapi/v1/ticker/24hr', ['symbol' => $symbol]);
        // Binance returns a single object for a single symbol, not a list
        return ['list' => [$ticker]];
    }
    public function getKlines(string $symbol , string $interval , $limit): array
    {
        // Normalize interval for Binance: expects strings like '1m','3m','5m','15m','30m','1h','2h','4h','6h','8h','12h','1d','3d','1w','1M'
        $normalized = $interval;
        $lower = strtolower($interval);
        if (preg_match('/^\d+$/', $lower)) {
            // numeric minutes -> append 'm'
            $normalized = $lower . 'm';
        } elseif (preg_match('/^\d+m$/', $lower)) {
            $normalized = $lower;
        } elseif (preg_match('/^\d+h$/', $lower)) {
            $normalized = $lower;
        } elseif (in_array(strtoupper($interval), ['D','W','M'])) {
            // Map Bybit-style 'D','W','M' to Binance equivalents
            $map = ['D' => '1d', 'W' => '1w', 'M' => '1M'];
            $normalized = $map[strtoupper($interval)];
        } elseif ($lower === '1day') {
            $normalized = '1d';
        } elseif ($lower === '60min') {
            $normalized = '1h';
        }
    
        return $this->sendRequestWithoutCredentials('GET', '/api/v3/klines', ['interval' => $normalized, 'symbol' => $symbol , 'limit' => $limit]);
    }

    // Interface implementation methods that need to be adapted or implemented
    public function getAccountBalance(): array
    {
        return $this->getWalletBalance();
    }

    public function getOrder(string $orderId): array
    {
        throw new \Exception('Use getOrder with symbol parameter for Binance');
    }

    public function cancelOrder(string $orderId): array
    {
        throw new \Exception('Use cancelOrder with symbol parameter for Binance');
    }

    public function getOpenOrders(string $symbol = null): array
    {
        $params = [];
        if ($symbol) {
            $params['symbol'] = $symbol;
        }
        $orders = $this->sendRequest('get', '/fapi/v1/openOrders', $params);
        return ['list' => $orders];
    }

    public function getConditionalOrders(string $symbol): array
    {
        // Binance uses STOP_MARKET/TAKE_PROFIT_MARKET which are fetched as open orders
        return $this->getOpenOrders($symbol);
    }

    public function getOrderHistory(string $symbol = null, int $limit = 50, ?int $startTime = null): array
    {
        // Aggregate across 7-day chunks to respect Binance's allOrders time window requirement
        $nowMs = (int) (microtime(true) * 1000);
        $chunkSizeMs = 7 * 24 * 60 * 60 * 1000; // 7 days in ms
        $fromMs = $startTime ?? ($nowMs - $chunkSizeMs);

        // Ensure fromMs is not in the future
        if ($fromMs > $nowMs) {
            return ['list' => []];
        }

        $ordersById = [];

        for ($chunkStart = $fromMs; $chunkStart < $nowMs; $chunkStart += $chunkSizeMs) {
            $chunkEnd = min($chunkStart + $chunkSizeMs - 1, $nowMs);

            $params = [
                'limit' => $limit,
                'startTime' => $chunkStart,
                'endTime' => $chunkEnd,
            ];
            if ($symbol) {
                $params['symbol'] = $symbol;
            }

            try {
                $resp = $this->sendRequest('get', '/fapi/v1/allOrders', $params);
                // Binance returns a plain array of orders
                foreach ($resp as $item) {
                    $oid = $item['orderId'] ?? null;
                    if ($oid === null) {
                        // Fallback key to avoid losing entries without orderId
                        $ordersById[md5(json_encode($item))] = $item;
                    } else {
                        // Deduplicate by orderId
                        $ordersById[$oid] = $item;
                    }
                }
            } catch (\Exception $e) {
                // Best-effort aggregation: skip failed chunk and continue
                continue;
            }
        }

        return ['list' => array_values($ordersById)];
    }

    public function closePosition(string $symbol, string $side, float $qty): array
    {
        return $this->createOrder([
            'symbol' => $symbol,
            'side' => $side === 'Buy' ? 'Sell' : 'Buy', // Opposite side to close
            'type' => 'MARKET',
            'quantity' => (string)$qty,
            'reduceOnly' => 'true',
        ]);
    }

    public function setStopLoss(string $symbol, float $stopLoss, string $side): array
    {
        return $this->setTradingStop([
            'symbol' => $symbol,
            'stopLoss' => (string)$stopLoss,
            'side' => $side,
            'positionSide' => $side === 'Buy' ? 'LONG' : 'SHORT',
        ]);
    }

    public function setStopLossAdvanced(array $params): array
    {
        return $this->setTradingStop($params);
    }

    public function getExchangeName(): string
    {
        return 'binance';
    }

    public function testConnection(): bool
    {
        try {
            $this->sendRequest('get', '/fapi/v1/ping');
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function getRateLimits(): array
    {
        // These are example values, refer to Binance documentation for actual limits
        return [
            'requests_per_minute' => 2400,
            'orders_per_minute' => 1200,
            'orders_per_10_seconds' => 300,
        ];
    }

    public function checkFuturesAccess(): array
    {
        try {
            $this->getWalletBalance();
            return ['success' => true, 'message' => 'Futures access confirmed.'];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'Futures access validation failed: ' . $e->getMessage()];
        }
    }

    // Spot methods - should not be used for futures, but need to exist for the interface
    public function createSpotOrder(array $orderData): array
    {
        throw new \Exception('This service is for futures trading, not spot.');
    }

    public function getSpotAccountBalance(): array
    {
        throw new \Exception('This service is for futures trading, not spot.');
    }

    public function getSpotInstrumentsInfo(string $symbol = null): array
    {
        $endpoint = '/api/v3/exchangeInfo';
        $response = $this->sendRequestWithoutCredentials('GET', $endpoint);
        
        if (!isset($response['symbols'])) {
            throw new \Exception('خطا در دریافت اطلاعات نمادهای معاملاتی');
        }
        
        $instruments = [];
        foreach ($response['symbols'] as $symbol) {
            if ($symbol['status'] === 'TRADING' && $symbol['isSpotTradingAllowed']) {
                $instruments[] = [
                    'symbol' => $symbol['symbol'],
                    'baseAsset' => $symbol['baseAsset'],
                    'quoteAsset' => $symbol['quoteAsset'],
                    'status' => $symbol['status'],
                    'baseAssetPrecision' => $symbol['baseAssetPrecision'],
                    'quoteAssetPrecision' => $symbol['quoteAssetPrecision'],
                    'orderTypes' => $symbol['orderTypes'],
                    'filters' => $symbol['filters']
                ];
            }
        }
        
        return $instruments;
    }

    public function getSpotTickerInfo(string $symbol): array
    {
        throw new \Exception('This service is for futures trading, not spot.');
    }

    public function getSpotOrderHistory(string $symbol = null, int $limit = 50): array
    {
        throw new \Exception('This service is for futures trading, not spot.');
    }

    public function cancelSpotOrderWithSymbol(string $orderId, string $symbol): array
    {
        throw new \Exception('This service is for futures trading, not spot.');
    }

    public function getSpotOrder(string $orderId): array
    {
        throw new \Exception('This service is for futures trading, not spot.');
    }

    public function cancelSpotOrder(string $orderId): array
    {
        throw new \Exception('This service is for futures trading, not spot.');
    }

    public function getOpenSpotOrders(string $symbol = null): array
    {
        throw new \Exception('This service is for futures trading, not spot.');
    }

    public function checkSpotAccess(): array
    {
        return ['success' => false, 'message' => 'This is a futures-only service.'];
    }

    public function checkIPAccess(): array
    {
        try {
            $this->testConnection();
            return ['success' => true, 'message' => 'IP access confirmed.'];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'IP access validation failed: ' . $e->getMessage()];
        }
    }

    public function validateAPIAccess(): array
    {
        $futuresCheck = $this->checkFuturesAccess();
        $ipCheck = $this->checkIPAccess();

        return [
            'spot' => ['success' => false, 'message' => 'Not applicable.'],
            'futures' => $futuresCheck,
            'ip' => $ipCheck,
            'overall' => $futuresCheck['success'] && $ipCheck['success']
        ];
    }

    /**
     * Get account information including position mode status
     * For Binance, we check the position mode by examining existing positions
     */
    public function getAccountInfo(): array
    {
        try {
            // Try to get positions to determine position mode
            $positions = $this->getPositions();
            
            // Check if any position has positionSide indicating hedge mode
            $hedgeMode = false;
            $positionMode = 'one-way';
            
            if (isset($positions['list']) && !empty($positions['list'])) {
                foreach ($positions['list'] as $position) {
                    if (isset($position['positionSide']) && 
                        in_array(strtoupper($position['positionSide']), ['LONG', 'SHORT'])) {
                        $hedgeMode = true;
                        $positionMode = 'hedge';
                        break;
                    }
                }
            } else {
                // If no positions exist, we can't determine mode from positions
                // Don't assume mode - return unknown to avoid false validation errors
                return [
                    'hedgeMode' => false,
                    'details' => [
                        'exchange' => 'binance',
                        'method' => 'no_positions_found',
                        'note' => 'Cannot determine position mode without positions'
                    ]
                ];
            }
            
            return [
                'positionMode' => $positionMode,
                'hedgeMode' => $hedgeMode,
                'details' => [
                    'exchange' => 'binance',
                    'method' => 'position_analysis',
                    'positions_checked' => count($positions['list'] ?? [])
                ]
            ];
        } catch (\Exception $e) {
            return [
                'hedgeMode' => false,
                'details' => [
                    'error' => $e->getMessage(),
                    'exchange' => 'binance'
                ]
            ];
        }
    }

    /**
     * Get user-friendly error message for demo account issues
     */
    private function getUserFriendlyErrorMessage(string $errorCode, string $errorMsg, bool $isDemoMode): string
    {
        $errorMappings = [
            '-1022' => 'امضای API نامعتبر است',
            '-2014' => 'کلید API نامعتبر است',
            '-2015' => 'کلید API نامعتبر، آدرس IP یا مجوزها',
            '-1021' => 'زمان درخواست منقضی شده است',
            '-2010' => 'سفارش رد شد. لطفاً پارامترهای سفارش را بررسی کنید',
            '-1003' => 'تعداد درخواست‌ها بیش از حد مجاز است',
            '-2019' => 'مارجین کافی نیست. لطفاً موجودی خود را افزایش دهید',
            '-4028' => 'خطا در حالت معاملاتی. لطفاً حالت hedge را بررسی کنید',
            '-1013' => 'مقدار سفارش نامعتبر است. لطفاً مقدار صحیح وارد کنید',
            '-1111' => 'دقت اعشار بیش از حد مجاز است. لطفاً دقت کمتری وارد کنید',
            '-1015' => 'تعداد سفارش‌های جدید بیش از حد مجاز است. لطفاً کمی صبر کنید',
            '-1102' => 'پارامترهای ضروری ناقص هستند. لطفاً همه فیلدها را پر کنید',
            '-1104' => 'پارامترهای اضافی ارسال شده است. لطفاً پارامترهای صحیح را ارسال کنید',
            '-1106' => 'یکی از پارامترها خالی است. لطفاً همه فیلدها را پر کنید',
            '-1112' => 'هیچ سفارشی برای این جفت ارز وجود ندارد'
        ];

        if ($isDemoMode) {
            if (in_array($errorCode, ['-1022', '-2014', '-2015'])) {
                return 'اطلاعات حساب دمو نامعتبر است. لطفاً از کلیدهای API تست‌نت Binance استفاده کنید که از https://testnet.binance.vision ایجاد شده‌اند.';
            }
            if ($errorMsg === 'Unknown error' || empty($errorMsg)) {
                return 'خطا در اتصال به حساب دمو. لطفاً اطمینان حاصل کنید که از کلیدهای API تست‌نت Binance استفاده می‌کنید، نه کلیدهای حساب واقعی.';
            }
        }

        if (isset($errorMappings[$errorCode])) {
            return $errorMappings[$errorCode];
        }

        if ($isDemoMode) {
            return "خطا در حساب دمو: {$errorMsg} (کد: {$errorCode})";
        }
        return "خطا در API Binance: {$errorMsg} (کد: {$errorCode})";
    }

    /**
     * Get maximum leverage for a symbol
     */
    public function getMaxLeverage(string $symbol): int
    {
        try {
            $brackets = $this->sendRequest('GET', '/fapi/v1/leverageBracket', ['symbol' => $symbol]);
            // Response is array of objects, or single object if symbol passed?
            // Docs say: if symbol passed, returns array of 1 object.
            if (is_array($brackets) && isset($brackets[0]['brackets'])) {
                $max = 0;
                foreach ($brackets[0]['brackets'] as $b) {
                    if (isset($b['initialLeverage']) && $b['initialLeverage'] > $max) {
                        $max = $b['initialLeverage'];
                    }
                }
                return $max > 0 ? $max : 20;
            }
        } catch (\Exception $e) {
            // Fallback
        }
        return 20;
    }

    /**
     * Set leverage for a symbol
     */
    public function setLeverage(string $symbol, int $leverage): array
    {
        return $this->sendRequest('POST', '/fapi/v1/leverage', [
            'symbol' => $symbol,
            'leverage' => $leverage,
        ], true);
    }
}
