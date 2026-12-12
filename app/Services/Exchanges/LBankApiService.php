<?php

namespace App\Services\Exchanges;

use Illuminate\Support\Facades\Http;

/**
 * LBank's V3 REST adapter.
 *
 * Responses are normalized to the shapes used by the application (Bybit-style
 * list/order/position fields) so the trading and lifecycle code can share its
 * existing exchange-independent paths.
 */
class LBankApiService implements ExchangeApiServiceInterface
{
    private ?string $apiKey = null;
    private ?string $apiSecret = null;
    private string $baseUrl = 'https://openapi.lbank.com';
    private bool $isDemo;
    private array $positionModeCache = [];

    public function __construct(?bool $isDemo = null)
    {
        $this->isDemo = (bool) ($isDemo ?? false);

        if ($this->isDemo) {
            throw new \InvalidArgumentException(
                'LBank does not currently document a separate V3 sandbox endpoint. Demo mode is unavailable.'
            );
        }
    }

    public function setCredentials(string $apiKey, string $apiSecret): void
    {
        $this->apiKey = $apiKey;
        $this->apiSecret = $apiSecret;
    }

    private function requireCredentials(): void
    {
        if (!$this->apiKey || !$this->apiSecret) {
            throw new \Exception('LBank API credentials are not set.');
        }
    }

    private function timestampNs(): string
    {
        [$fraction, $seconds] = explode(' ', microtime());
        $nanoseconds = (int) floor((float) $fraction * 1000000000);

        return (string) (((int) $seconds * 1000000000) + $nanoseconds);
    }

    private function encodeQuery(array $params): string
    {
        $params = array_filter($params, static fn ($value) => $value !== null);
        ksort($params, SORT_STRING);

        return http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private function request(string $method, string $path, array $params = [], bool $private = false): array
    {
        $method = strtoupper($method);
        $params = array_filter($params, static fn ($value) => $value !== null);
        $timestamp = $this->timestampNs();
        $nonce = bin2hex(random_bytes(16));
        $query = $method === 'GET' ? $this->encodeQuery($params) : '';
        $body = $method === 'GET'
            ? ''
            : json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($body === false) {
            throw new \RuntimeException('Could not encode the LBank API request.');
        }

        $url = $this->baseUrl . $path . ($query !== '' ? '?' . $query : '');
        $headers = [
            'Accept' => 'application/json',
            'ex-timestamp' => $timestamp,
            'ex-client-type' => 'API',
        ];

        if ($private) {
            $this->requireCredentials();

            $bodyHash = $body === '' ? '' : hash('sha256', $body);
            $canonicalRequest = implode("\n", [
                $method,
                $path,
                $query,
                $bodyHash,
                $timestamp,
                $nonce,
            ]);

            $headers['ex-api-key'] = $this->apiKey;
            $headers['ex-nonce'] = $nonce;
            $headers['ex-signature'] = hash_hmac('sha256', $canonicalRequest, $this->apiSecret);
        }

        $pendingRequest = Http::withHeaders($headers)
            ->timeout(15)
            ->connectTimeout(5);

        $response = $method === 'GET'
            ? $pendingRequest->send('GET', $url)
            : $pendingRequest->withBody($body, 'application/json')->send($method, $url);

        $responseData = $response->json();
        if (!is_array($responseData)) {
            throw new \Exception(
                "LBank API Error on {$path}. HTTP {$response->status()}: invalid JSON response."
            );
        }

        $code = (string) ($responseData['code'] ?? '');
        $success = !$response->failed() && (
            $code === '' ||
            in_array($code, ['200', '0', '00000'], true) ||
            ($responseData['success'] ?? false) === true
        );

        if (!$success) {
            $message = (string) (
                $responseData['msg']
                ?? $responseData['message']
                ?? $responseData['retMsg']
                ?? 'Unknown error'
            );
            $errorCode = $code !== '' ? $code : (string) $response->status();

            throw new \Exception(
                "LBank API Error on {$path}. Code: {$errorCode}, Msg: {$message}"
            );
        }

        $data = $responseData['data'] ?? $responseData['result'] ?? $responseData;

        return is_array($data) ? $data : [];
    }

    private function listFrom(array $data, array $keys = ['list', 'itemList', 'items', 'orders', 'positions', 'perpetualPositions', 'instruments', 'symbols', 'currencyWalletList']): array
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                return array_is_list($data[$key]) ? $data[$key] : [$data[$key]];
            }
        }

        if (array_is_list($data)) {
            return $data;
        }

        return [];
    }

    private function canonicalSymbol(string $symbol): string
    {
        return strtoupper(str_replace(['_', '-', '/'], '', trim($symbol)));
    }

    private function spotSymbol(string $symbol): string
    {
        $symbol = strtolower(trim($symbol));
        if (str_contains($symbol, '_')) {
            return $symbol;
        }

        $canonical = strtoupper(str_replace(['-', '/'], '', $symbol));
        [$base, $quote] = $this->splitSymbol($canonical);

        return strtolower($base . '_' . $quote);
    }

    private function splitSymbol(string $symbol, ?array $row = null): array
    {
        $base = $row['baseCoin'] ?? $row['baseAsset'] ?? $row['base'] ?? null;
        $quote = $row['quoteCoin'] ?? $row['quoteAsset'] ?? $row['quote'] ?? null;

        if ($base && $quote) {
            return [strtoupper((string) $base), strtoupper((string) $quote)];
        }

        $pair = strtoupper(str_replace(['_', '-', '/'], '', $symbol));
        foreach (['USDT', 'USDC', 'BUSD', 'FDUSD', 'TUSD', 'USDD', 'USD', 'BTC', 'ETH', 'BNB', 'EUR', 'TRY'] as $quoteCandidate) {
            if (strlen($pair) > strlen($quoteCandidate) && str_ends_with($pair, $quoteCandidate)) {
                return [substr($pair, 0, -strlen($quoteCandidate)), $quoteCandidate];
            }
        }

        return [$pair, ''];
    }

    private function normalizeOrder(array $row): array
    {
        $symbol = (string) ($row['symbol'] ?? $row['instrumentId'] ?? '');
        $side = strtoupper((string) ($row['side'] ?? ''));
        $status = strtoupper((string) ($row['status'] ?? $row['orderStatus'] ?? ''));
        $status = match ($status) {
            '5' => 'REJECTED',
            '7' => 'CANCELED',
            '9' => 'FILLED',
            '10' => 'EXPIRED',
            '11' => 'CANCELED',
            'CANCELLED' => 'CANCELED',
            'DEACTIVATED' => 'EXPIRED',
            'PARTIALLYFILLED' => 'PARTIALLY_FILLED',
            'PARTIALLYFILLEDCANCELED' => 'CANCELED',
            'PARTIALLY_FILLED_CANCELED' => 'CANCELED',
            default => $status,
        };
        $orderType = strtoupper((string) ($row['type'] ?? $row['orderType'] ?? $row['businessOrderType'] ?? ''));

        $row['symbol'] = $this->canonicalSymbol($symbol);
        $row['side'] = in_array($side, ['BUY', 'LONG'], true) ? 'Buy' : (in_array($side, ['SELL', 'SHORT'], true) ? 'Sell' : ($row['side'] ?? null));
        $row['orderId'] = (string) ($row['orderId'] ?? $row['id'] ?? $row['entrustId'] ?? '');
        $row['orderLinkId'] = $row['orderLinkId'] ?? $row['clientOrderId'] ?? $row['clientOid'] ?? null;
        $row['orderStatus'] = $status !== '' ? $status : 'UNKNOWN';
        $row['status'] = $status !== '' ? $status : 'UNKNOWN';
        $row['orderType'] = in_array($orderType, ['MARKET', 'LIMIT'], true)
            ? ucfirst(strtolower($orderType))
            : ($row['orderType'] ?? $row['type'] ?? $row['businessOrderType'] ?? null);
        $row['qty'] = (string) ($row['qty'] ?? $row['orderQty'] ?? $row['origQty'] ?? $row['quantity'] ?? '0');
        $row['cumExecQty'] = (string) ($row['cumExecQty'] ?? $row['executedQty'] ?? $row['filledQty'] ?? $row['dealQty'] ?? '0');
        $row['executedQty'] = $row['cumExecQty'];
        $row['avgPrice'] = (string) ($row['avgPrice'] ?? $row['averagePrice'] ?? $row['orderAvgPrice'] ?? $row['dealPrice'] ?? '0');
        $row['price'] = (string) ($row['price'] ?? $row['orderPrice'] ?? '0');
        $triggerPrice = $row['triggerPrice'] ?? $row['triggerPx'] ?? null;
        $row['triggerPrice'] = $triggerPrice !== null && (float) $triggerPrice > 0
            ? (string) $triggerPrice
            : null;
        if (!array_key_exists('feeAmount', $row) && array_key_exists('cumExecFee', $row)) {
            $row['feeAmount'] = $row['cumExecFee'];
        }
        if (!array_key_exists('feeCurrency', $row)) {
            $row['feeCurrency'] = $row['feeToken'] ?? $row['settleCoin'] ?? $row['quoteTokenName'] ?? null;
        }
        if (array_key_exists('reduceOnly', $row)) {
            $row['reduceOnly'] = in_array($row['reduceOnly'], [true, 1, '1', 'true'], true);
        }
        if (array_key_exists('closeOnTrigger', $row)) {
            $row['closeOnTrigger'] = in_array($row['closeOnTrigger'], [true, 1, '1', 'true'], true);
        }

        return $row;
    }

    private function normalizePosition(array $row): array
    {
        $symbol = (string) ($row['symbol'] ?? $row['instrumentId'] ?? '');
        $rawSide = strtoupper((string) ($row['side'] ?? $row['positionSide'] ?? $row['posSide'] ?? ''));
        $amount = (float) ($row['positionAmt'] ?? $row['positionQty'] ?? $row['qty'] ?? $row['size'] ?? 0);

        if ($rawSide === '' || $rawSide === 'BOTH') {
            $rawSide = $amount < 0 ? 'SHORT' : 'LONG';
        }
        $side = in_array($rawSide, ['LONG', 'BUY'], true) ? 'Buy' : (in_array($rawSide, ['SHORT', 'SELL'], true) ? 'Sell' : null);
        $size = abs($amount);
        $mode = (int) ($row['positionMode'] ?? $row['mode'] ?? 0);
        $positionIdx = $mode === 3
            ? (array_key_exists('positionIdx', $row)
                ? (int) $row['positionIdx']
                : ($side === 'Buy' ? 1 : ($side === 'Sell' ? 2 : 0)))
            : 0;

        $row['symbol'] = $this->canonicalSymbol($symbol);
        $row['side'] = $side;
        $row['size'] = $size;
        $row['positionAmt'] = $amount;
        $row['positionSide'] = $rawSide;
        $row['positionIdx'] = $positionIdx;
        $row['entryPrice'] = (string) ($row['entryPrice'] ?? $row['avgPrice'] ?? $row['avgCostPrice'] ?? '0');
        $row['avgPrice'] = $row['entryPrice'];
        $row['unrealizedPnl'] = (string) ($row['unrealizedPnl'] ?? $row['positionUpl'] ?? $row['unRealizedProfit'] ?? '0');
        $row['takeProfit'] = (string) ($row['takeProfit'] ?? $row['tpPrice'] ?? '0');
        $row['stopLoss'] = (string) ($row['stopLoss'] ?? $row['slPrice'] ?? '0');
        $row['leverage'] = (string) ($row['leverage'] ?? $row['leverageRate'] ?? '1');

        return $row;
    }

    private function normalizeInstrument(array $row): array
    {
        $rawSymbol = (string) ($row['symbol'] ?? $row['instrumentId'] ?? '');
        [$baseCoin, $quoteCoin] = $this->splitSymbol($rawSymbol, $row);
        $priceStep = (string) ($row['pricePrecision'] ?? $row['tickSize'] ?? $row['priceStep'] ?? '0.01');
        $qtyStep = (string) ($row['quantityPrecision'] ?? $row['qtyStep'] ?? $row['basePrecision'] ?? '0.00000001');
        $status = strtoupper((string) ($row['status'] ?? ''));
        $state = $row['state'] ?? null;
        $priceDecimals = str_contains($priceStep, '.')
            ? strlen(rtrim(substr($priceStep, strpos($priceStep, '.') + 1), '0'))
            : 0;

        $row['symbol'] = $this->canonicalSymbol($rawSymbol);
        $row['baseCoin'] = $baseCoin;
        $row['quoteCoin'] = $quoteCoin;
        $row['status'] = in_array($status, ['ONLINE', 'TRADING', '1', 'LIVE'], true)
            || in_array((string) $state, ['1', 'ONLINE', 'TRADING'], true)
            ? 'Trading'
            : 'PreLaunch';
        $row['priceScale'] = $priceDecimals;
        $row['lotSizeFilter'] = array_merge($row['lotSizeFilter'] ?? [], [
            'qtyStep' => $qtyStep,
            'minOrderQty' => (string) ($row['minOrderQty'] ?? $row['minQty'] ?? $row['minimumOrderQty'] ?? '0'),
            'maxOrderQty' => (string) ($row['maxOrderQty'] ?? $row['maxQty'] ?? '0'),
            'minOrderAmount' => (string) ($row['minOrderAmount'] ?? '0'),
            'maxOrderAmount' => (string) ($row['maxOrderAmount'] ?? '0'),
        ]);
        $row['priceFilter'] = array_merge($row['priceFilter'] ?? [], [
            'tickSize' => $priceStep,
            'minPrice' => (string) ($row['minPrice'] ?? '0'),
        ]);

        return $row;
    }

    private function normalizeTicker(array $row): array
    {
        $row['symbol'] = $this->canonicalSymbol((string) ($row['symbol'] ?? ''));
        $row['lastPrice'] = (string) ($row['lastPrice'] ?? $row['last'] ?? $row['close'] ?? '0');
        $row['ask1Price'] = (string) ($row['ask1Price'] ?? $row['askPrice'] ?? '0');
        $row['bid1Price'] = (string) ($row['bid1Price'] ?? $row['bidPrice'] ?? '0');
        $row['volume24h'] = (string) ($row['volume24h'] ?? $row['volume24'] ?? $row['volume'] ?? '0');

        return $row;
    }

    private function normalizeRows(array $data, string $kind): array
    {
        $rows = $this->listFrom($data);
        $normalizer = match ($kind) {
            'order' => fn ($row) => $this->normalizeOrder($row),
            'position' => fn ($row) => $this->normalizePosition($row),
            'instrument' => fn ($row) => $this->normalizeInstrument($row),
            'ticker' => fn ($row) => $this->normalizeTicker($row),
            default => fn ($row) => $row,
        };

        return array_map($normalizer, array_filter($rows, 'is_array'));
    }

    private function wrapList(array $data, array $rows): array
    {
        $data['list'] = $rows;
        $data['result'] = array_merge($data['result'] ?? [], ['list' => $rows]);

        return $data;
    }

    private function fetchCursorPages(
        string $method,
        string $path,
        array $params,
        bool $private,
        string $kind,
        int $limit = 500
    ): array {
        $limit = min(max($limit, 1), 2000);
        $rows = [];
        $cursor = null;
        $data = [];

        for ($page = 0; $page < 20 && count($rows) < $limit; $page++) {
            $pageParams = $params;
            $pageParams['limit'] = min(100, $limit - count($rows));
            if ($cursor !== null) {
                $pageParams['cursor'] = $cursor;
            } else {
                unset($pageParams['cursor']);
            }

            $data = $this->request($method, $path, $pageParams, $private);
            $rows = array_merge($rows, $this->normalizeRows($data, $kind));

            $nextCursor = (string) ($data['cursor'] ?? $data['nextPageCursor'] ?? '');
            if ($nextCursor === '' || $nextCursor === $cursor) {
                break;
            }
            $cursor = $nextCursor;
        }

        return $this->wrapList($data, array_slice($rows, 0, $limit));
    }

    public function getAccountBalance(): array
    {
        return $this->getWalletBalance('FUTURES');
    }

    public function getWalletBalance(string $accountType = 'UNIFIED', ?string $coin = null): array
    {
        $category = in_array(strtolower($accountType), ['spot', 'cash'], true) ? 'spot' : 'linear';
        $data = $this->request('GET', '/api/v3/account/wallet-balance', [
            'category' => $category,
            'coins' => $coin,
        ], true);
        $rows = $this->listFrom($data, ['currencyWalletList', 'coin', 'list', 'balances']);

        $coins = [];
        $totalEquity = 0.0;
        $totalWallet = 0.0;
        $available = 0.0;
        $unrealized = 0.0;

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $currency = strtoupper((string) ($row['currency'] ?? $row['coin'] ?? $row['asset'] ?? ''));
            if ($currency === '') {
                continue;
            }
            if ($coin && $currency !== strtoupper($coin)) {
                continue;
            }

            $wallet = (float) ($row['walletBalance'] ?? $row['balance'] ?? $row['total'] ?? $row['equity'] ?? 0);
            $free = (float) ($row['availableBalance'] ?? $row['available'] ?? $row['free'] ?? $wallet);
            $equity = (float) ($row['equity'] ?? $row['marginBalance'] ?? $wallet);
            $pnl = (float) ($row['unrealizedPnl'] ?? $row['unRealizedProfit'] ?? 0);

            $coins[] = [
                'coin' => $currency,
                'currency' => $currency,
                'walletBalance' => (string) $wallet,
                'availableToWithdraw' => (string) $free,
                'transferBalance' => (string) $free,
                'usdValue' => isset($row['usdValue']) ? (string) $row['usdValue'] : null,
                'equity' => (string) $equity,
                'unrealizedPnl' => (string) $pnl,
            ];

            if ($currency === 'USDT') {
                $totalWallet += $wallet;
                $totalEquity += $equity;
                $available += $free;
                $unrealized += $pnl;
            } elseif (isset($row['usdValue'])) {
                $totalWallet += (float) $row['usdValue'];
                $totalEquity += (float) $row['usdValue'];
            }
        }

        $account = [
            'accountType' => strtoupper($category),
            'totalEquity' => (string) $totalEquity,
            'totalWalletBalance' => (string) $totalWallet,
            'crossWalletBalance' => (string) $totalWallet,
            'balance' => (string) $totalWallet,
            'availableBalance' => (string) $available,
            'marginBalance' => (string) $totalEquity,
            'crossUnPnl' => (string) $unrealized,
            'unrealizedPnl' => (string) $unrealized,
            'coin' => $coins,
        ];

        return [
            'success' => true,
            'total' => (string) $totalEquity,
            'available' => (string) $available,
            'list' => [$account],
            'currencyWalletList' => $coins,
            'result' => ['list' => [$account]],
        ];
    }

    public function getSpotAccountBalance(): array
    {
        return $this->getWalletBalance('SPOT');
    }

    public function createOrder(array $orderData): array
    {
        $category = strtolower((string) ($orderData['category'] ?? 'linear'));
        $params = [
            'category' => $category === 'spot' ? 'spot' : 'linear',
            'symbol' => $category === 'spot'
                ? $this->spotSymbol((string) ($orderData['symbol'] ?? ''))
                : $this->canonicalSymbol((string) ($orderData['symbol'] ?? '')),
            'side' => strtoupper((string) ($orderData['side'] ?? 'BUY')),
            'orderType' => ucfirst(strtolower((string) ($orderData['orderType'] ?? 'Market'))),
            'qty' => (string) ($orderData['qty'] ?? $orderData['quantity'] ?? ''),
        ];

        foreach ([
            'price', 'timeInForce', 'orderLinkId', 'reduceOnly', 'positionIdx',
            'triggerPrice', 'triggerDirection', 'triggerBy', 'stopLoss', 'takeProfit',
            'slTriggerBy', 'tpTriggerBy', 'closeOnTrigger', 'orderFilter',
        ] as $key) {
            if (array_key_exists($key, $orderData)) {
                $params[$key] = $orderData[$key];
            }
        }

        if ($params['category'] === 'linear') {
            $positionMode = $this->getPositionModeForSymbol($params['symbol']);
            $requestedIdx = isset($orderData['positionIdx']) ? (int) $orderData['positionIdx'] : null;
            $params['positionIdx'] = $positionMode === 3
                ? ($requestedIdx && in_array($requestedIdx, [1, 2], true)
                    ? $requestedIdx
                    : (in_array($params['side'], ['BUY', 'LONG'], true) ? 1 : 2))
                : 0;
        }

        $data = $this->request('POST', '/api/v3/order/create', $params, true);
        $row = is_array($data) ? $data : [];
        $row = $this->normalizeOrder($row);

        return array_merge($data, $row, [
            'orderId' => $row['orderId'] !== '' ? $row['orderId'] : (string) ($data['orderId'] ?? ''),
        ]);
    }

    public function createSpotOrder(array $orderData): array
    {
        $params = [
            'category' => 'spot',
            'symbol' => $this->spotSymbol((string) ($orderData['symbol'] ?? '')),
            'side' => strtoupper((string) ($orderData['side'] ?? 'BUY')),
            'orderType' => ucfirst(strtolower((string) ($orderData['orderType'] ?? 'Market'))),
            'qty' => (string) ($orderData['qty'] ?? ''),
            'timeInForce' => $orderData['timeInForce'] ?? 'GTC',
        ];
        if (isset($orderData['price'])) {
            $params['price'] = (string) $orderData['price'];
        }
        if (isset($orderData['orderLinkId'])) {
            $params['orderLinkId'] = $orderData['orderLinkId'];
        }

        // LBank market buys use quote/settlement currency for qty, while the
        // app's spot form accepts base-asset qty. Convert using the current ask.
        if ($params['orderType'] === 'Market' && $params['side'] === 'BUY') {
            $ticker = $this->getSpotTickerInfo((string) ($orderData['symbol'] ?? ''));
            $ask = (float) ($ticker['list'][0]['ask1Price'] ?? $ticker['list'][0]['lastPrice'] ?? 0);
            if ($ask <= 0) {
                throw new \Exception('LBank did not return a valid market ask price for this pair.');
            }
            $params['qty'] = (string) ((float) $params['qty'] * $ask);
        }

        $data = $this->request('POST', '/api/v3/order/create', $params, true);
        $row = $this->normalizeOrder(is_array($data) ? $data : []);

        return array_merge($data, $row, [
            'orderId' => $row['orderId'] !== '' ? $row['orderId'] : (string) ($data['orderId'] ?? ''),
            'requestedBaseQty' => (string) ($orderData['qty'] ?? ''),
        ]);
    }

    public function getOrder(string $orderId): array
    {
        return $this->getHistoryOrder($orderId);
    }

    public function getSpotOrder(string $orderId): array
    {
        return $this->getOrderDetails($orderId, null, 'spot');
    }

    private function getOrderDetails(string $orderId, ?string $symbol, string $category): array
    {
        $params = [
            'category' => $category,
            'orderId' => $orderId,
        ];
        if ($symbol) {
            $params['symbol'] = $category === 'spot'
                ? $this->spotSymbol($symbol)
                : $this->canonicalSymbol($symbol);
        }

        $data = $this->request('POST', '/api/v3/order/user/his/detail', $params, true);
        $item = $data['item'] ?? $data['order'] ?? $this->listFrom($data)[0] ?? $data;
        $order = $this->normalizeOrder(is_array($item) ? $item : []);

        return $this->wrapList($order, [$order]);
    }

    private function orderFilterFor(array $order, string $category): string
    {
        $stopOrderType = strtoupper((string) ($order['stopOrderType'] ?? ''));
        $orderType = strtoupper((string) ($order['orderType'] ?? ''));
        $businessOrderType = strtoupper((string) ($order['businessOrderType'] ?? ''));

        if ($category === 'spot') {
            return in_array($stopOrderType, ['8', '10', 'OCO', 'STOP_LOSS', 'TAKE_PROFIT', 'TRAILING_STOP'], true)
                || $businessOrderType === 'OCO'
                ? 'tpslOrder'
                : 'Order';
        }

        return ($stopOrderType !== '' && $stopOrderType !== '0')
            || in_array($orderType, ['STOP_LIMIT', 'TAKE_PROFIT_LIMIT'], true)
            || in_array($businessOrderType, ['PLAN_LIMIT', 'PLAN_MARKET', 'PROFITLOSS_LIMIT', 'PROFITLOSS_MARKET'], true)
            ? 'StopOrder'
            : 'Order';
    }

    private function cancelWithFilter(string $orderId, string $symbol, string $category, string $orderFilter): array
    {
        return $this->request('POST', '/api/v3/order/cancel', [
            'category' => $category,
            'symbol' => $category === 'spot' ? $this->spotSymbol($symbol) : $this->canonicalSymbol($symbol),
            'orderId' => $orderId,
            'orderFilter' => $orderFilter,
        ], true);
    }

    private function getCancelOrderFilter(string $orderId, string $symbol, string $category): string
    {
        try {
            $orders = $category === 'spot'
                ? $this->getOpenSpotOrders($symbol)
                : $this->getOpenOrders($symbol);
            foreach ($orders['list'] ?? [] as $order) {
                if ((string) ($order['orderId'] ?? '') === $orderId) {
                    return $this->orderFilterFor($order, $category);
                }
            }
        } catch (\Throwable $e) {
        }

        try {
            $details = $this->getOrderDetails($orderId, $symbol, $category);
            return $this->orderFilterFor($details['list'][0] ?? [], $category);
        } catch (\Throwable $e) {
            return 'Order';
        }
    }

    public function cancelOrder(string $orderId): array
    {
        foreach ($this->getOpenOrders()['list'] ?? [] as $item) {
            if ((string) ($item['orderId'] ?? '') !== $orderId) {
                continue;
            }
            $symbol = $item['symbol'] ?? null;
            if ($symbol) {
                return $this->cancelWithFilter($orderId, $symbol, 'linear', $this->orderFilterFor($item, 'linear'));
            }
        }

        throw new \Exception('LBank requires a symbol to cancel an order; the order could not be located among open orders.');
    }

    public function cancelOrderWithSymbol(string $orderId, string $symbol): array
    {
        return $this->cancelWithFilter(
            $orderId,
            $symbol,
            'linear',
            $this->getCancelOrderFilter($orderId, $symbol, 'linear')
        );
    }

    public function amendOrder(array $params): array
    {
        $body = [
            'category' => 'linear',
            'symbol' => $this->canonicalSymbol((string) ($params['symbol'] ?? '')),
            'orderId' => (string) ($params['orderId'] ?? ''),
        ];
        foreach ([
            'qty', 'price', 'triggerPrice', 'triggerBy', 'takeProfit', 'stopLoss',
            'tpTriggerBy', 'slTriggerBy',
        ] as $key) {
            if (array_key_exists($key, $params)) {
                $body[$key] = (string) $params[$key];
            }
        }

        return $this->request('POST', '/api/v3/order/amend', $body, true);
    }

    public function cancelSpotOrder(string $orderId): array
    {
        foreach ($this->getOpenSpotOrders()['list'] ?? [] as $item) {
            if ((string) ($item['orderId'] ?? '') !== $orderId) {
                continue;
            }
            $symbol = $item['symbol'] ?? null;
            if ($symbol) {
                return $this->cancelWithFilter($orderId, $symbol, 'spot', $this->orderFilterFor($item, 'spot'));
            }
        }

        throw new \Exception('LBank requires a symbol to cancel a spot order; the order could not be located among open orders.');
    }

    public function cancelSpotOrderWithSymbol(string $orderId, string $symbol): array
    {
        return $this->cancelWithFilter(
            $orderId,
            $symbol,
            'spot',
            $this->getCancelOrderFilter($orderId, $symbol, 'spot')
        );
    }

    public function getOpenOrders(string $symbol = null): array
    {
        $params = ['category' => 'linear'];
        if ($symbol) {
            $params['symbol'] = $this->canonicalSymbol($symbol);
        }

        return $this->fetchCursorPages('GET', '/api/v3/order/realtime', $params, true, 'order');
    }

    public function getConditionalOrders(string $symbol): array
    {
        $orders = $this->getOpenOrders($symbol);
        $filtered = array_values(array_filter($orders['list'] ?? [], static function ($order) {
            return (float) ($order['triggerPrice'] ?? 0) > 0
                || !empty($order['triggerDirection'])
                || !empty($order['stopOrderType']);
        }));

        return $this->wrapList($orders, $filtered);
    }

    public function getOpenSpotOrders(string $symbol = null): array
    {
        $params = ['category' => 'spot'];
        if ($symbol) {
            $params['symbol'] = $this->spotSymbol($symbol);
        }
        return $this->fetchCursorPages('GET', '/api/v3/order/realtime', $params, true, 'order');
    }

    public function getOrderHistory(string $symbol = null, int $limit = 50, ?int $startTime = null): array
    {
        return $this->fetchOrderHistory('linear', $symbol, $limit, $startTime);
    }

    public function getSpotOrderHistory(string $symbol = null, int $limit = 50): array
    {
        return $this->fetchOrderHistory('spot', $symbol, $limit);
    }

    private function fetchOrderHistory(string $category, ?string $symbol, int $limit, ?int $startTime = null): array
    {
        $limit = min(max($limit, 1), 500);
        $endTime = (int) floor(microtime(true) * 1000);
        $startTime = $startTime ?: ($endTime - 30 * 24 * 60 * 60 * 1000);
        $startTime = max($startTime, $endTime - 90 * 24 * 60 * 60 * 1000);
        $rows = [];
        $cursor = null;
        $pageIndex = 1;
        $data = [];

        do {
            $params = [
                'category' => $category,
                'startTime' => $startTime,
                'endTime' => $endTime,
                'pageSize' => min(100, $limit - count($rows)),
                'pageIndex' => $pageIndex,
                'cursor' => $cursor,
            ];
            if ($symbol) {
                $params['symbol'] = $category === 'spot'
                    ? $this->spotSymbol($symbol)
                    : $this->canonicalSymbol($symbol);
            }

            $data = $this->request('POST', '/api/v3/order/user/history', $params, true);
            $rows = array_merge($rows, $this->normalizeRows($data, 'order'));
            $cursor = $data['cursor'] ?? $data['nextPageCursor'] ?? null;
            $pageIndex++;
        } while (count($rows) < $limit && !empty($cursor) && $pageIndex <= 20);

        return $this->wrapList($data, array_slice($rows, 0, $limit));
    }

    public function getPositions(string $symbol = null): array
    {
        $params = ['category' => 'linear'];
        if ($symbol) {
            $params['symbol'] = $this->canonicalSymbol($symbol);
        }

        $rows = [];
        $cursor = null;
        $data = [];
        $rawMode = 0;

        for ($page = 0; $page < 20 && count($rows) < 2000; $page++) {
            $pageParams = $params + ['limit' => 100];
            if ($cursor !== null) {
                $pageParams['cursor'] = $cursor;
            }

            $data = $this->request('GET', '/api/v3/position/list', $pageParams, true);
            $rawMode = (int) ($data['positionMode'] ?? $data['mode'] ?? $rawMode);
            $rawRows = $this->listFrom($data);
            foreach ($rawRows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                if ($symbol && $rawMode === 0) {
                    $rawMode = (int) ($row['positionMode'] ?? $row['mode'] ?? 0);
                }
                if (!array_key_exists('positionMode', $row) && !array_key_exists('mode', $row) && $rawMode !== 0) {
                    $row['positionMode'] = $rawMode;
                }
                $rows[] = $this->normalizePosition($row);
            }

            $nextCursor = (string) ($data['cursor'] ?? $data['nextPageCursor'] ?? '');
            if ($nextCursor === '' || $nextCursor === $cursor) {
                break;
            }
            $cursor = $nextCursor;
        }

        if ($symbol) {
            $this->positionModeCache[$this->canonicalSymbol($symbol)] = $rawMode === 3 ? 3 : 0;
        }

        return $this->wrapList($data, $rows);
    }

    private function getPositionModeForSymbol(string $symbol): int
    {
        $symbol = $this->canonicalSymbol($symbol);
        if (!array_key_exists($symbol, $this->positionModeCache)) {
            $this->getPositions($symbol);
        }

        return $this->positionModeCache[$symbol] ?? 0;
    }

    public function closePosition(string $symbol, string $side, float $qty): array
    {
        $isLong = in_array(strtolower($side), ['buy', 'long'], true);
        $position = null;
        foreach ($this->getPositions($symbol)['list'] ?? [] as $candidate) {
            if (($candidate['symbol'] ?? '') === $this->canonicalSymbol($symbol)
                && strtolower((string) ($candidate['side'] ?? '')) === ($isLong ? 'buy' : 'sell')
                && (float) ($candidate['size'] ?? 0) > 0) {
                $position = $candidate;
                break;
            }
        }

        return $this->createOrder([
            'category' => 'linear',
            'symbol' => $symbol,
            'side' => $isLong ? 'Sell' : 'Buy',
            'orderType' => 'Market',
            'qty' => (string) $qty,
            'reduceOnly' => true,
            'positionIdx' => $position['positionIdx'] ?? ($isLong ? 1 : 2),
        ]);
    }

    public function setStopLoss(string $symbol, float $stopLoss, string $side): array
    {
        $positionIdx = $this->getPositionModeForSymbol($symbol) === 3
            ? (in_array(strtolower($side), ['buy', 'long'], true) ? 1 : 2)
            : 0;

        return $this->setTradingStop([
            'category' => 'linear',
            'symbol' => $symbol,
            'positionIdx' => $positionIdx,
            'stopLoss' => (string) $stopLoss,
        ]);
    }

    public function setStopLossAdvanced(array $params): array
    {
        if (empty($params['symbol'])) {
            throw new \InvalidArgumentException('Symbol is required for a LBank trading-stop request.');
        }

        return $this->setTradingStop($params);
    }

    public function getInstrumentsInfo(string $symbol = null): array
    {
        $params = ['category' => 'linear'];
        if ($symbol) {
            $params['symbol'] = $this->canonicalSymbol($symbol);
        }
        $data = $this->request('POST', '/api/v3/market/symbols', $params);

        return $this->wrapList($data, $this->normalizeRows($data, 'instrument'));
    }

    public function getSpotInstrumentsInfo(string $symbol = null): array
    {
        $params = ['category' => 'spot'];
        if ($symbol) {
            $params['symbol'] = $this->spotSymbol($symbol);
        }
        $data = $this->request('POST', '/api/v3/market/symbols', $params);

        return $this->wrapList($data, $this->normalizeRows($data, 'instrument'));
    }

    public function getTickerInfo(string $symbol, string $category = 'linear'): array
    {
        if (strtolower($category) === 'spot') {
            return $this->getSpotTickerInfo($symbol);
        }

        $data = $this->request('POST', '/api/v3/market/tickers', [
            'category' => 'linear',
            'symbols' => [$this->canonicalSymbol($symbol)],
        ]);

        return $this->wrapList($data, $this->normalizeRows($data, 'ticker'));
    }

    public function getSpotTickerInfo(string $symbol): array
    {
        $data = $this->request('POST', '/api/v3/market/tickers', [
            'category' => 'spot',
            'symbols' => [$this->spotSymbol($symbol)],
        ]);

        return $this->wrapList($data, $this->normalizeRows($data, 'ticker'));
    }

    public function getKlines(string $symbol, string $interval, $limit): array
    {
        $normalizedInterval = strtolower(trim($interval));
        $intervalMap = [
            '1' => '1m', '3' => '3m', '5' => '5m', '15' => '15m', '30' => '30m',
            '60' => '1h', '120' => '2h', '240' => '4h', '360' => '6h', '480' => '8h',
            '720' => '12h', 'd' => '1d', '1day' => '1d', 'w' => '1w',
            'm' => '1o', '1mo' => '1o', '1month' => '1o', '3mo' => '3o', '3month' => '3o',
        ];
        $normalizedInterval = $intervalMap[$normalizedInterval] ?? $normalizedInterval;
        $data = $this->request('POST', '/api/v3/market/kline', [
            'category' => 'linear',
            'symbol' => $this->canonicalSymbol($symbol),
            'interval' => $normalizedInterval,
            'limit' => min(max((int) $limit, 1), 1000),
        ]);

        return $this->listFrom($data, ['list', 'items', 'klines', 'candles']);
    }

    public function getClosedPnl(string $symbol, int $limit = 50, ?int $startTime = null): array
    {
        $limit = min(max($limit, 1), 500);
        $endTime = (int) floor(microtime(true) * 1000);
        $startTime = $startTime ?: ($endTime - 30 * 24 * 60 * 60 * 1000);
        $startTime = max($startTime, $endTime - 90 * 24 * 60 * 60 * 1000);
        $pageSize = min(max($limit, 1), 100);
        $pageIndex = 1;
        $cursor = null;
        $normalized = [];
        $data = [];

        do {
            $data = $this->request('POST', '/api/v3/order/user/trade-history', [
                'category' => 'linear',
                'symbol' => $this->canonicalSymbol($symbol),
                'startTime' => $startTime,
                'endTime' => $endTime,
                'pageSize' => min($pageSize, max(1, $limit - count($normalized))),
                'pageIndex' => $pageIndex,
                'cursor' => $cursor,
            ], true);

            $rows = $this->listFrom($data, ['itemList', 'list', 'trades', 'items', 'history']);
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $action = strtoupper((string) ($row['action'] ?? $row['positionAction'] ?? ''));
                $action = match ($action) {
                    '1' => 'OPEN_LONG',
                    '2' => 'OPEN_SHORT',
                    '3' => 'CLOSE_LONG',
                    '4' => 'CLOSE_SHORT',
                    default => $action,
                };
                if ($action !== '' && !str_starts_with($action, 'CLOSE')) {
                    continue;
                }

                $side = match ($action) {
                    'CLOSE_LONG' => 'Buy',
                    'CLOSE_SHORT' => 'Sell',
                    default => match (strtoupper((string) ($row['positionSide'] ?? $row['side'] ?? ''))) {
                        'BUY', 'LONG' => 'Buy',
                        'SELL', 'SHORT' => 'Sell',
                        default => null,
                    },
                };
                $normalized[] = array_merge($row, [
                    'orderId' => (string) ($row['orderId'] ?? $row['id'] ?? ''),
                    'symbol' => $this->canonicalSymbol((string) ($row['symbol'] ?? $symbol)),
                    'side' => $side,
                    'qty' => (string) ($row['execQty'] ?? $row['qty'] ?? $row['quantity'] ?? '0'),
                    'avgEntryPrice' => (string) ($row['avgEntryPrice'] ?? $row['entryPrice'] ?? '0'),
                    'avgExitPrice' => (string) ($row['execPrice'] ?? $row['avgExitPrice'] ?? $row['price'] ?? '0'),
                    'realizedPnl' => (string) ($row['cumClosedPnl'] ?? $row['realizedPnl'] ?? $row['closedPnl'] ?? '0'),
                    'closedAt' => $row['execTime'] ?? $row['updatedTime'] ?? $row['createdTime'] ?? null,
                ]);
                if (count($normalized) >= $limit) {
                    break;
                }
            }

            $cursor = $data['cursor'] ?? $data['nextPageCursor'] ?? null;
            $pageIndex++;
        } while (count($normalized) < $limit && !empty($cursor) && $pageIndex <= 20);

        return $this->wrapList($data, $normalized);
    }

    public function getHistoryOrder(string $orderId): array
    {
        return $this->getOrderDetails($orderId, null, 'linear');
    }

    public function setTradingStop(array $params): array
    {
        $symbol = $this->canonicalSymbol((string) ($params['symbol'] ?? ''));
        $mode = $this->getPositionModeForSymbol($symbol);
        $side = strtoupper((string) ($params['side'] ?? ''));
        $positionIdx = 0;
        if ($mode === 3) {
            $positionIdx = (int) ($params['positionIdx'] ?? 0);
            if (!in_array($positionIdx, [1, 2], true)) {
                $positionIdx = in_array($side, ['BUY', 'LONG'], true)
                    ? 1
                    : (in_array($side, ['SELL', 'SHORT'], true) ? 2 : 0);
            }
            if ($positionIdx === 0) {
                throw new \InvalidArgumentException('LBank hedge-mode trading stops require side or positionIdx (1 or 2).');
            }
        }
        $body = [
            'category' => 'linear',
            'symbol' => $symbol,
            'positionIdx' => $positionIdx,
        ];

        foreach (['takeProfit', 'stopLoss', 'tpTriggerBy', 'slTriggerBy'] as $key) {
            if (array_key_exists($key, $params)) {
                $body[$key] = $params[$key];
            }
        }

        return $this->request('POST', '/api/v3/position/trading-stop', $body, true);
    }

    public function switchPositionMode(bool $hedgeMode, ?string $symbol = null): array
    {
        $symbol = $symbol ?: (string) config('exchange.lbank.default_symbol', 'BTCUSDT');
        $canonicalSymbol = $this->canonicalSymbol($symbol);

        $result = $this->request('POST', '/api/v3/position/switch-mode', [
            'category' => 'linear',
            'symbol' => $canonicalSymbol,
            'mode' => $hedgeMode ? 3 : 0,
        ], true);
        $this->positionModeCache[$canonicalSymbol] = $hedgeMode ? 3 : 0;

        return $result;
    }

    public function getPositionIdx(array $position): int
    {
        if (isset($position['positionIdx'])) {
            return (int) $position['positionIdx'];
        }

        if ((int) ($position['positionMode'] ?? $position['mode'] ?? 0) !== 3) {
            return 0;
        }

        $side = strtoupper((string) ($position['side'] ?? $position['positionSide'] ?? ''));
        return in_array($side, ['BUY', 'LONG'], true) ? 1 : (in_array($side, ['SELL', 'SHORT'], true) ? 2 : 0);
    }

    public function getExchangeName(): string
    {
        return 'lbank';
    }

    public function testConnection(): bool
    {
        try {
            $this->getWalletBalance('SPOT');
            return true;
        } catch (\Throwable $spotError) {
            try {
                $this->getWalletBalance('FUTURES');
                return true;
            } catch (\Throwable $futuresError) {
                return false;
            }
        }
    }

    public function getRateLimits(): array
    {
        return [
            'requests_per_second' => 10,
            'requests_per_minute' => 600,
            'orders_per_second' => 5,
        ];
    }

    public function checkSpotAccess(): array
    {
        try {
            $balance = $this->getSpotAccountBalance();
            return [
                'success' => !empty($balance['list']),
                'message' => 'LBank spot account read access confirmed. Order permission is checked by LBank when an order is submitted.',
                'details' => [
                    'wallet_access' => !empty($balance['list']),
                    'permissions' => ['spot_read'],
                    'order_api_beta' => true,
                ],
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'details' => ['error_type' => 'permission_denied', 'raw_error' => $e->getMessage()],
            ];
        }
    }

    public function checkFuturesAccess(): array
    {
        try {
            $balance = $this->getWalletBalance('FUTURES');
            $positions = $this->getPositions();
            return [
                'success' => !empty($balance['list']),
                'message' => 'LBank futures account read access confirmed. Order permission is checked by LBank when an order is submitted.',
                'details' => [
                    'wallet_access' => !empty($balance['list']),
                    'positions_access' => is_array($positions),
                    'permissions' => ['futures_read'],
                    'order_api_beta' => true,
                ],
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'details' => ['error_type' => 'permission_denied', 'raw_error' => $e->getMessage()],
            ];
        }
    }

    public function checkIPAccess(): array
    {
        try {
            $this->getSpotAccountBalance();
            return [
                'success' => true,
                'message' => 'The signed LBank request succeeded from this server IP.',
                'details' => ['verified_by' => 'signed_private_request'],
            ];
        } catch (\Exception $e) {
            try {
                $this->getWalletBalance('FUTURES');
                return [
                    'success' => true,
                    'message' => 'The signed LBank futures request succeeded from this server IP.',
                    'details' => ['verified_by' => 'signed_private_request'],
                ];
            } catch (\Throwable $fallbackError) {
                $message = strtolower($fallbackError->getMessage());
                $errorMessage = $fallbackError->getMessage();
            }
            $blocked = str_contains($message, 'ip') && (
                str_contains($message, 'whitelist') || str_contains($message, 'allowed')
            );

            return [
                'success' => false,
                'message' => $errorMessage ?? $e->getMessage(),
                'details' => [
                    'error_type' => $blocked ? 'ip_blocked' : 'permission_denied',
                    'raw_error' => $errorMessage ?? $e->getMessage(),
                ],
            ];
        }
    }

    public function validateAPIAccess(): array
    {
        $spot = $this->checkSpotAccess();
        $futures = $this->checkFuturesAccess();
        $ip = $this->checkIPAccess();

        return [
            'spot' => $spot,
            'futures' => $futures,
            'ip' => $ip,
            'overall' => $ip['success'] && ($spot['success'] || $futures['success']),
        ];
    }

    public function getAccountInfo(): array
    {
        $symbol = (string) config('exchange.lbank.default_symbol', 'BTCUSDT');
        $positionData = $this->getPositions($symbol);
        $positions = $positionData['list'] ?? [];
        $position = $positions[0] ?? [];
        $mode = (int) (
            $position['positionMode']
            ?? $position['mode']
            ?? $positionData['positionMode']
            ?? $positionData['mode']
            ?? 0
        );
        $isHedge = $mode === 3 || in_array(strtoupper((string) ($position['positionMode'] ?? '')), ['HEDGE', 'HEDGE_MODE', 'DUAL_SIDE'], true);

        return [
            'positionMode' => $isHedge ? 'Hedge' : 'OneWay',
            'hedgeMode' => $isHedge,
            'details' => [
                'category' => 'linear',
                'symbol' => $symbol,
                'position' => $position,
            ],
        ];
    }

    public function getMaxLeverage(string $symbol): int
    {
        $data = $this->request('POST', '/api/v3/market/risk-limit', [
            'symbol' => $this->canonicalSymbol($symbol),
        ]);
        $rows = $this->listFrom($data, ['list', 'riskLimits', 'limits']);
        $max = 1;
        foreach ($rows as $row) {
            if (is_array($row)) {
                $max = max($max, (int) ($row['maxLeverage'] ?? $row['leverageLimit'] ?? $row['leverage'] ?? 1));
            }
        }

        return $max;
    }

    public function setLeverage(string $symbol, int $leverage): array
    {
        return $this->request('POST', '/api/v3/position/set-leverage', [
            'category' => 'linear',
            'symbol' => $this->canonicalSymbol($symbol),
            'buyLeverage' => (string) $leverage,
            'sellLeverage' => (string) $leverage,
        ], true);
    }
}
