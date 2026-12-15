<?php

namespace App\Services\Exchanges;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class WeexApiService implements ExchangeApiServiceInterface
{
    private ?string $apiKey = null;
    private ?string $apiSecret = null;
    private ?string $passphrase = null;
    private bool $isDemo;

    public function __construct(?bool $isDemo = null)
    {
        $this->isDemo = (bool) $isDemo;
    }

    public function setCredentials(string $apiKey, string $apiSecret): void
    {
        $this->apiKey = $apiKey;
        $this->apiSecret = $apiSecret;
    }

    public function setPassphrase(?string $passphrase): void
    {
        $this->passphrase = $passphrase;
    }

    private function request(string $product, string $method, string $path, array $params = [], bool $private = false): array
    {
        if ($product === 'spot' && $private && $this->isDemo) {
            throw new \RuntimeException('WEEX does not document a Spot simulation API.');
        }

        $params = array_filter($params, static fn ($value) => $value !== null);
        $query = in_array($method, ['GET', 'DELETE'], true) ? http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '';
        $body = $method === 'POST' ? json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : '';
        $base = $product === 'spot' ? 'https://api-spot.weex.com' : ($this->isDemo ? 'https://api-sim.weex.com' : 'https://api-contract.weex.com');
        $url = $base . $path . ($query !== '' ? '?' . $query : '');
        $headers = ['Accept' => 'application/json'];

        if ($private) {
            if (!$this->apiKey || !$this->apiSecret || $this->passphrase === null || $this->passphrase === '') {
                throw new \RuntimeException('WEEX API key, secret and passphrase are required.');
            }
            $timestamp = (string) (int) floor(microtime(true) * 1000);
            $signature = base64_encode(hash_hmac('sha256', $timestamp . $method . $path . ($query !== '' ? '?' . $query : '') . $body, $this->apiSecret, true));
            $headers += ['ACCESS-KEY' => $this->apiKey, 'ACCESS-SIGN' => $signature, 'ACCESS-TIMESTAMP' => $timestamp, 'ACCESS-PASSPHRASE' => $this->passphrase];
        }

        $client = Http::withHeaders($headers)->timeout(20)->connectTimeout(5);
        $response = $method === 'POST'
            ? $client->withBody($body, 'application/json')->send('POST', $url)
            : $client->send($method, $url);
        $data = $response->json();
        if (!is_array($data)) {
            throw new \RuntimeException("Invalid WEEX response for {$path}; HTTP {$response->status()}.");
        }
        $code = isset($data['code']) ? (string) $data['code'] : (isset($data['errorCode']) ? (string) $data['errorCode'] : '');
        if ($response->failed() || (array_key_exists('success', $data) && $data['success'] === false) || ($code !== '' && !in_array($code, ['0', '200', '00000'], true))) {
            $message = $data['errorMessage'] ?? $data['msg'] ?? $data['message'] ?? 'Request failed';
            throw new \RuntimeException("WEEX request {$path} failed: {$message} (" . ($code ?: $response->status()) . ').');
        }
        if (array_is_list($data)) {
            foreach ($data as $item) {
                if (is_array($item) && ($item['success'] ?? null) === false) {
                    throw new \RuntimeException("WEEX request {$path} failed: " . ($item['errorMessage'] ?? 'Request failed') . '.');
                }
            }
        }
        return $data;
    }

    private function symbol(string $symbol): string
    {
        return strtoupper(str_replace(['-', '_', '/'], '', $symbol));
    }

    private function rows(array $data): array
    {
        if (array_is_list($data)) return $data;
        foreach (['items', 'list', 'orders', 'symbols', 'data'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) return $data[$key];
        }
        return isset($data['symbol']) ? [$data] : [];
    }

    private function wrap(array $rows): array
    {
        return ['list' => $rows, 'result' => ['list' => $rows]];
    }

    private function order(array $row): array
    {
        $status = strtoupper((string) ($row['status'] ?? $row['orderStatus'] ?? $row['algoStatus'] ?? 'UNKNOWN'));
        $side = strtoupper((string) ($row['side'] ?? ''));
        $row['symbol'] = $this->symbol((string) ($row['symbol'] ?? ''));
        $row['orderId'] = (string) ($row['orderId'] ?? $row['algoId'] ?? '');
        $row['orderLinkId'] = $row['clientOrderId'] ?? $row['clientAlgoId'] ?? null;
        $row['orderStatus'] = $status === 'CANCELLED' ? 'CANCELED' : $status;
        $row['status'] = $row['orderStatus'];
        $row['side'] = $side === 'BUY' ? 'Buy' : ($side === 'SELL' ? 'Sell' : $side);
        $row['orderType'] = ucfirst(strtolower((string) ($row['type'] ?? $row['orderType'] ?? '')));
        $row['qty'] = (string) ($row['origQty'] ?? $row['quantity'] ?? $row['qty'] ?? '0');
        $row['cumExecQty'] = (string) ($row['executedQty'] ?? $row['cumExecQty'] ?? '0');
        $executed = (float) ($row['executedQty'] ?? 0);
        $row['avgPrice'] = (string) ($row['avgPrice'] ?? ($executed > 0 ? (float) ($row['cummulativeQuoteQty'] ?? 0) / $executed : '0'));
        $row['triggerPrice'] = (string) ($row['triggerPrice'] ?? $row['stopPrice'] ?? '0');
        return $row;
    }

    private function position(array $row): array
    {
        $side = strtoupper((string) ($row['side'] ?? ''));
        $size = (float) ($row['size'] ?? 0);
        $row['positionSide'] = $side;
        $row['positionIdx'] = $side === 'LONG' ? 1 : ($side === 'SHORT' ? 2 : 0);
        $row['side'] = $side === 'LONG' ? 'Buy' : ($side === 'SHORT' ? 'Sell' : '');
        $row['positionAmt'] = $side === 'SHORT' ? -$size : $size;
        $row['avgPrice'] = $size > 0 ? (string) ((float) ($row['openValue'] ?? 0) / $size) : '0';
        $row['entryPrice'] = $row['avgPrice'];
        $row['unrealizedPnl'] = (string) ($row['unrealizePnl'] ?? '0');
        $row['stopLoss'] = $row['stopLoss'] ?? '0';
        $row['takeProfit'] = $row['takeProfit'] ?? '0';
        return $row;
    }

    private function instrument(array $row): array
    {
        $row['baseCoin'] = $row['baseAsset'] ?? '';
        $row['quoteCoin'] = $row['quoteAsset'] ?? '';
        $row['priceScale'] = (int) ($row['pricePrecision'] ?? 0);
        $row['status'] = strtoupper((string) ($row['status'] ?? 'TRADING')) === 'TRADING' ? 'Trading' : 'PreLaunch';
        $row['lotSizeFilter'] = ['qtyStep' => (string) (10 ** -(int) ($row['quantityPrecision'] ?? $row['baseAssetPrecision'] ?? 8)), 'minOrderQty' => (string) ($row['minOrderSize'] ?? $row['minTradeAmount'] ?? '0'), 'maxOrderQty' => (string) ($row['maxOrderSize'] ?? $row['maxTradeAmount'] ?? '0')];
        $row['priceFilter'] = ['tickSize' => (string) (10 ** -(int) ($row['pricePrecision'] ?? 8)), 'minPrice' => '0'];
        foreach ($row['filters'] ?? [] as $filter) {
            if (($filter['filterType'] ?? '') === 'LOT_SIZE') {
                $row['lotSizeFilter'] = ['qtyStep' => (string) ($filter['stepSize'] ?? '0'), 'minOrderQty' => (string) ($filter['minQty'] ?? '0'), 'maxOrderQty' => (string) ($filter['maxQty'] ?? '0')];
            }
            if (($filter['filterType'] ?? '') === 'PRICE_FILTER') {
                $row['priceFilter'] = ['tickSize' => (string) ($filter['tickSize'] ?? '0'), 'minPrice' => (string) ($filter['minPrice'] ?? '0')];
            }
        }
        return $row;
    }

    private function ticker(array $row): array
    {
        $row['ask1Price'] = (string) ($row['askPrice'] ?? '0');
        $row['bid1Price'] = (string) ($row['bidPrice'] ?? '0');
        $row['volume24h'] = (string) ($row['volume'] ?? '0');
        return $row;
    }

    private function balance(array $rows, bool $spot): array
    {
        $coins = [];
        $total = 0.0;
        $available = 0.0;
        foreach ($rows as $row) {
            $asset = (string) ($row['asset'] ?? '');
            $free = (float) ($spot ? ($row['free'] ?? 0) : ($row['availableBalance'] ?? 0));
            $wallet = $spot ? $free + (float) ($row['locked'] ?? 0) : (float) ($row['balance'] ?? 0);
            $coins[] = ['coin' => $asset, 'currency' => $asset, 'walletBalance' => (string) $wallet, 'availableToWithdraw' => (string) $free, 'equity' => (string) $wallet, 'unrealizedPnl' => (string) ($row['unrealizePnl'] ?? '0')];
            if ($asset === 'USDT') { $total = $wallet; $available = $free; }
        }
        $account = ['coin' => $coins, 'totalEquity' => (string) $total, 'totalWalletBalance' => (string) $total, 'availableBalance' => (string) $available, 'accountType' => $spot ? 'SPOT' : 'CONTRACT'];
        return ['success' => true, 'total' => (string) $total, 'available' => (string) $available, 'currencyWalletList' => $coins] + $this->wrap([$account]);
    }

    public function getAccountBalance(): array { return $this->balance($this->rows($this->request('futures', 'GET', '/capi/v3/account/balance', [], true)), false); }
    public function getSpotAccountBalance(): array { return $this->balance($this->request('spot', 'GET', '/api/v3/account', [], true)['balances'] ?? [], true); }
    public function getWalletBalance(string $accountType = 'UNIFIED', ?string $coin = null): array { return in_array(strtoupper($accountType), ['SPOT', 'CASH'], true) ? $this->getSpotAccountBalance() : $this->getAccountBalance(); }

    private function positionSide(array $data): string
    {
        $positionSide = strtoupper((string) ($data['positionSide'] ?? ''));
        if (in_array($positionSide, ['LONG', 'SHORT'], true)) return $positionSide;
        if (($data['positionIdx'] ?? 0) == 1) return 'LONG';
        if (($data['positionIdx'] ?? 0) == 2) return 'SHORT';
        $side = strtoupper((string) ($data['side'] ?? ''));
        if (!in_array($side, ['BUY', 'SELL'], true)) throw new \InvalidArgumentException('WEEX order side is required.');
        return ($side === 'BUY') !== !empty($data['reduceOnly']) ? 'LONG' : 'SHORT';
    }

    public function createOrder(array $orderData): array
    {
        $conditional = isset($orderData['triggerPrice']) && (float) $orderData['triggerPrice'] > 0;
        $type = strtoupper((string) ($orderData['orderType'] ?? 'MARKET'));
        if (!in_array($type, ['LIMIT', 'MARKET'], true)) throw new \InvalidArgumentException('Unsupported WEEX order type.');
        $side = strtoupper((string) ($orderData['side'] ?? ''));
        $conditionalType = null;
        if ($conditional) {
            $direction = (int) ($orderData['triggerDirection'] ?? 0);
            if (!in_array($direction, [1, 2], true)) throw new \InvalidArgumentException('WEEX conditional orders require triggerDirection.');
            $isStop = ($side === 'BUY' && $direction === 1) || ($side === 'SELL' && $direction === 2);
            $conditionalType = ($isStop ? 'STOP' : 'TAKE_PROFIT') . ($type === 'MARKET' ? '_MARKET' : '');
        }
        $data = [
            'symbol' => $this->symbol((string) ($orderData['symbol'] ?? '')),
            'side' => $side,
            'positionSide' => $this->positionSide($orderData),
            'type' => $conditional ? $conditionalType : $type,
            'quantity' => (string) ($orderData['qty'] ?? $orderData['quantity'] ?? ''),
            'price' => $type === 'LIMIT' ? (string) ($orderData['price'] ?? '') : null,
            'reduceOnly' => !empty($orderData['reduceOnly']),
        ];
        $clientId = (string) ($orderData['orderLinkId'] ?? Str::uuid());
        if ($conditional) {
            $data += ['clientAlgoId' => $clientId, 'triggerPrice' => (string) $orderData['triggerPrice']];
        } else {
            $data += ['newClientOrderId' => $clientId, 'timeInForce' => $type === 'LIMIT' ? strtoupper((string) ($orderData['timeInForce'] ?? 'GTC')) : null, 'tpTriggerPrice' => $orderData['takeProfit'] ?? null, 'slTriggerPrice' => $orderData['stopLoss'] ?? null];
        }
        $result = $this->request('futures', 'POST', $conditional ? '/capi/v3/algoOrder' : '/capi/v3/order', $data, true);
        return array_merge($result, ['orderId' => (string) ($result['orderId'] ?? $result['algoId'] ?? ''), 'orderLinkId' => $clientId]);
    }

    public function createSpotOrder(array $orderData): array
    {
        $type = strtoupper((string) ($orderData['orderType'] ?? 'MARKET'));
        $data = ['symbol' => $this->symbol((string) ($orderData['symbol'] ?? '')), 'side' => strtoupper((string) ($orderData['side'] ?? '')), 'type' => $type, 'quantity' => isset($orderData['qty']) ? (string) $orderData['qty'] : null, 'quoteOrderQty' => $orderData['quoteOrderQty'] ?? null, 'price' => $type === 'LIMIT' ? (string) ($orderData['price'] ?? '') : null, 'timeInForce' => $type === 'LIMIT' ? strtoupper((string) ($orderData['timeInForce'] ?? 'GTC')) : null, 'newClientOrderId' => $orderData['orderLinkId'] ?? null];
        return $this->request('spot', 'POST', '/api/v3/order', $data, true);
    }

    public function getOrder(string $orderId): array { $order = $this->order($this->request('futures', 'GET', '/capi/v3/order', ['orderId' => $orderId], true)); return array_merge($order, $this->wrap([$order])); }
    public function getSpotOrder(string $orderId): array { $order = $this->order($this->request('spot', 'GET', '/api/v3/order', ['orderId' => $orderId], true)); return array_merge($order, $this->wrap([$order])); }
    public function cancelOrder(string $orderId): array { return $this->request('futures', 'DELETE', '/capi/v3/order', ['orderId' => $orderId], true); }
    public function cancelOrderWithSymbol(string $orderId, string $symbol): array
    {
        foreach ($this->getConditionalOrders($symbol)['list'] as $order) {
            if ((string) $order['orderId'] === $orderId) return $this->request('futures', 'DELETE', '/capi/v3/algoOrder', ['orderId' => $orderId], true);
        }
        return $this->cancelOrder($orderId);
    }
    public function cancelSpotOrder(string $orderId): array { return $this->request('spot', 'DELETE', '/api/v3/order', ['orderId' => $orderId], true); }
    public function cancelSpotOrderWithSymbol(string $orderId, string $symbol): array { return $this->cancelSpotOrder($orderId); }
    public function amendOrder(array $params): array { throw new \RuntimeException('WEEX does not document amendment of a regular futures order.'); }

    private function orders(string $product, string $path, array $params): array
    {
        $data = $this->request($product, 'GET', $path, $params, true);
        return $this->wrap(array_map(fn ($row) => $this->order($row), $this->rows($data)));
    }

    private function openFuturesOrders(string $path, array $params, int $firstPage): array
    {
        $orders = [];
        for ($page = $firstPage; $page < $firstPage + 100; $page++) {
            $batch = $this->orders('futures', $path, $params + ['limit' => 100, 'page' => $page])['list'];
            $orders = array_merge($orders, $batch);
            if (count($batch) < 100) return $this->wrap($orders);
        }
        throw new \RuntimeException('WEEX open order pagination exceeded the safety limit.');
    }

    public function getOpenOrders(?string $symbol = null): array { return $this->openFuturesOrders('/capi/v3/openOrders', ['symbol' => $symbol ? $this->symbol($symbol) : null], 0); }
    public function getConditionalOrders(string $symbol): array { return $this->openFuturesOrders('/capi/v3/openAlgoOrders', ['symbol' => $this->symbol($symbol)], 1); }
    public function getOpenSpotOrders(?string $symbol = null): array { return $this->orders('spot', '/api/v3/openOrders', ['symbol' => $symbol ? $this->symbol($symbol) : null]); }
    public function getOrderHistory(?string $symbol = null, int $limit = 50, ?int $startTime = null): array { return $this->orders('futures', '/capi/v3/order/history', ['symbol' => $symbol ? $this->symbol($symbol) : null, 'limit' => min(max($limit, 1), 100), 'startTime' => $startTime]); }
    public function getSpotOrderHistory(?string $symbol = null, int $limit = 50): array { return $this->orders('spot', '/api/v3/allOrders', ['symbol' => $symbol ? $this->symbol($symbol) : null, 'limit' => min(max($limit, 1), 200)]); }
    public function getPositions(?string $symbol = null): array { $rows = $this->request('futures', 'GET', $symbol ? '/capi/v3/account/position/singlePosition' : '/capi/v3/account/position/allPosition', $symbol ? ['symbol' => $this->symbol($symbol)] : [], true); return $this->wrap(array_map(fn ($row) => $this->position($row), $this->rows($rows))); }
    public function closePosition(string $symbol, string $side, float $qty): array { $long = in_array(strtoupper($side), ['LONG', 'BUY'], true); return $this->createOrder(['symbol' => $symbol, 'side' => $long ? 'SELL' : 'BUY', 'positionSide' => $long ? 'LONG' : 'SHORT', 'qty' => $qty, 'reduceOnly' => true]); }
    public function setStopLoss(string $symbol, float $stopLoss, string $side): array { return $this->setTradingStop(['symbol' => $symbol, 'stopLoss' => $stopLoss, 'positionSide' => in_array(strtoupper($side), ['LONG', 'BUY'], true) ? 'LONG' : 'SHORT']); }
    public function setStopLossAdvanced(array $params): array { return $this->setTradingStop($params); }

    public function getInstrumentsInfo(?string $symbol = null): array { $data = $this->request('futures', 'GET', '/capi/v3/market/exchangeInfo', ['symbol' => $symbol ? $this->symbol($symbol) : null]); return $this->wrap(array_map(fn ($row) => $this->instrument($row), $this->rows($data))); }
    public function getSpotInstrumentsInfo(?string $symbol = null): array { $data = $this->request('spot', 'GET', '/api/v3/exchangeInfo', ['symbol' => $symbol ? $this->symbol($symbol) : null]); return $this->wrap(array_map(fn ($row) => $this->instrument($row), $this->rows($data))); }
    public function getTickerInfo(string $symbol, string $category = 'linear'): array { if ($category === 'spot') return $this->getSpotTickerInfo($symbol); $data = $this->request('futures', 'GET', '/capi/v3/market/ticker/24hr', ['symbol' => $this->symbol($symbol)]); return $this->wrap(array_map(fn ($row) => $this->ticker($row), $this->rows($data))); }
    public function getSpotTickerInfo(string $symbol): array { $data = $this->request('spot', 'GET', '/api/v3/market/ticker/24hr', ['symbol' => $this->symbol($symbol)]); return $this->wrap(array_map(fn ($row) => $this->ticker($row), $this->rows($data))); }
    public function getKlines(string $symbol, string $interval, $limit): array { $intervals = ['1' => '1m', '3' => '3m', '5' => '5m', '15' => '15m', '30' => '30m', '60' => '1h', '120' => '2h', '240' => '4h', 'D' => '1d', 'W' => '1w']; return $this->wrap($this->rows($this->request('futures', 'GET', '/capi/v3/market/klines', ['symbol' => $this->symbol($symbol), 'interval' => $intervals[$interval] ?? $interval, 'limit' => min((int) $limit, 1000)]))); }
    public function getKlinesInRange(string $symbol, string $interval, int $start, int $end, int $limit = 100): array
    {
        return $this->wrap($this->rows($this->request('futures', 'GET', '/capi/v3/market/historyKlines', [
            'symbol' => $this->symbol($symbol), 'interval' => $interval, 'startTime' => $start * 1000,
            'endTime' => min($end, time()) * 1000, 'limit' => min($limit, 100), 'priceType' => 'LAST',
        ])));
    }
    public function getClosedPnl(string $symbol, int $limit = 50, ?int $startTime = null): array
    {
        $data = $this->request('futures', 'GET', '/capi/v3/userTrades', ['symbol' => $this->symbol($symbol), 'limit' => min(max($limit, 1), 100), 'startTime' => $startTime], true);
        $rows = [];
        foreach ($this->rows($data) as $row) {
            $positionSide = strtoupper((string) ($row['positionSide'] ?? ''));
            $side = strtoupper((string) ($row['side'] ?? ''));
            if (!(($positionSide === 'LONG' && $side === 'SELL') || ($positionSide === 'SHORT' && $side === 'BUY'))) continue;
            $row['orderId'] = (string) ($row['orderId'] ?? '');
            $row['side'] = $positionSide === 'LONG' ? 'Buy' : 'Sell';
            $row['closedPnl'] = (string) ($row['realizedPnl'] ?? '0');
            $row['avgExitPrice'] = (string) ($row['price'] ?? '0');
            $row['closedAt'] = $row['time'] ?? null;
            $row['updatedTime'] = $row['time'] ?? null;
            $rows[] = $row;
        }
        return $this->wrap($rows);
    }
    public function getHistoryOrder(string $orderId): array { return $this->getOrder($orderId); }

    public function setTradingStop(array $params): array
    {
        $positionSide = $this->positionSide($params);
        $symbol = $this->symbol((string) ($params['symbol'] ?? ''));
        $existing = $this->getConditionalOrders($symbol)['list'];
        $matches = [];
        foreach (['TAKE_PROFIT' => 'takeProfit', 'STOP_LOSS' => 'stopLoss'] as $planType => $key) {
            if (!isset($params[$key]) || (float) $params[$key] <= 0) continue;
            foreach ($existing as $order) {
                $type = strtoupper((string) ($order['type'] ?? $order['orderType'] ?? ''));
                $matchesType = $planType === 'TAKE_PROFIT' ? str_starts_with($type, 'TAKE_PROFIT') : str_starts_with($type, 'STOP');
                if ($matchesType && strtoupper((string) ($order['positionSide'] ?? '')) === $positionSide && !empty($order['reduceOnly'])) {
                    $matches[$planType][] = $order;
                }
            }
            if (count($matches[$planType] ?? []) > 1) throw new \RuntimeException("WEEX has multiple {$planType} orders for this position; select the order to update on WEEX.");
            if (!empty($matches[$planType]) && isset($params['qty']) && (float) $params['qty'] !== (float) ($matches[$planType][0]['qty'] ?? 0)) {
                throw new \RuntimeException('WEEX TP/SL modification does not support changing quantity.');
            }
        }
        $result = [];
        foreach (['TAKE_PROFIT' => 'takeProfit', 'STOP_LOSS' => 'stopLoss'] as $planType => $key) {
            if (!isset($params[$key]) || (float) $params[$key] <= 0) continue;
            if (!empty($matches[$planType])) {
                $orderId = $matches[$planType][0]['orderId'];
                if (!ctype_digit($orderId) || (string) (int) $orderId !== $orderId) throw new \RuntimeException('Invalid WEEX conditional order ID.');
                $result[] = $this->request('futures', 'POST', '/capi/v3/modifyTpSlOrder', ['orderId' => (int) $orderId, 'triggerPrice' => (string) $params[$key], 'triggerPriceType' => 'CONTRACT_PRICE'], true);
            } else {
                $result[] = $this->request('futures', 'POST', '/capi/v3/placeTpSlOrder', ['symbol' => $symbol, 'clientAlgoId' => (string) Str::uuid(), 'planType' => $planType, 'triggerPrice' => (string) $params[$key], 'positionSide' => $positionSide, 'quantity' => isset($params['qty']) ? (string) $params['qty'] : null, 'triggerPriceType' => 'CONTRACT_PRICE'], true);
            }
        }
        if (!$result) throw new \InvalidArgumentException('WEEX TP/SL requires a positive trigger price.');
        return ['success' => true, 'result' => $result];
    }

    public function switchPositionMode(bool $hedgeMode, ?string $symbol = null): array
    {
        $account = $this->getAccountInfo();
        if ($account['hedgeMode'] !== $hedgeMode) throw new \RuntimeException('Change the WEEX account position mode in WEEX before trading.');
        return ['success' => true, 'positionMode' => $account['positionMode']];
    }

    public function getPositionIdx(array $position): int { return (int) ($position['positionIdx'] ?? match (strtoupper((string) ($position['positionSide'] ?? $position['side'] ?? ''))) { 'LONG', 'BUY' => 1, 'SHORT', 'SELL' => 2, default => 0 }); }
    public function getExchangeName(): string { return 'weex'; }
    public function testConnection(): bool { $this->getAccountBalance(); return true; }
    public function getRateLimits(): array { return ['requests_per_second' => 5, 'requests_per_minute' => 300, 'orders_per_second' => 1]; }

    public function checkSpotAccess(): array
    {
        try { $data = $this->request('spot', 'GET', '/api/v3/account', [], true); $ok = !empty($data['canTrade']) && in_array('SPOT_TRADING', $data['permissions'] ?? [], true); return ['success' => $ok, 'message' => $ok ? 'Spot trading enabled.' : 'Spot trading permission unavailable.', 'details' => []]; }
        catch (\Throwable $e) { return ['success' => false, 'message' => $e->getMessage(), 'details' => []]; }
    }
    public function checkFuturesAccess(): array { try { $data = $this->getAccountInfo()['details']; if (!array_key_exists('canTrade', $data)) return ['success' => false, 'message' => 'Connection succeeded, but futures trading permission could not be verified.', 'details' => ['error_type' => 'unknown']]; $ok = (bool) $data['canTrade']; return ['success' => $ok, 'message' => $ok ? 'Futures trading enabled.' : 'Futures trading permission unavailable.', 'details' => []]; } catch (\Throwable $e) { return ['success' => false, 'message' => $e->getMessage(), 'details' => []]; } }
    public function checkIPAccess(): array { try { $this->testConnection(); return ['success' => true, 'message' => 'Authenticated request accepted.', 'details' => []]; } catch (\Throwable $e) { return ['success' => false, 'message' => $e->getMessage(), 'details' => []]; } }
    public function validateAPIAccess(): array { $spot = $this->checkSpotAccess(); $futures = $this->checkFuturesAccess(); $ip = $this->checkIPAccess(); return ['spot' => $spot, 'futures' => $futures, 'ip' => $ip, 'overall' => $ip['success'] && ($spot['success'] || $futures['success'])]; }
    public function getAccountInfo(): array { $data = $this->request('futures', 'GET', '/capi/v3/account/accountConfig', [], true); $hedge = (bool) ($data['dualSidePosition'] ?? false); return ['positionMode' => $hedge ? 'HEDGE' : 'ONE_WAY', 'hedgeMode' => $hedge, 'details' => $data]; }
    public function getMaxLeverage(string $symbol): int { $data = $this->getInstrumentsInfo($symbol); return (int) ($data['list'][0]['maxLeverage'] ?? 1); }

    public function setLeverage(string $symbol, int $leverage): array
    {
        $symbol = $this->symbol($symbol);
        $config = $this->request('futures', 'GET', '/capi/v3/account/symbolConfig', ['symbol' => $symbol], true)[0] ?? null;
        if (!$config || !in_array($config['marginType'] ?? '', ['CROSSED', 'ISOLATED'], true)) throw new \RuntimeException('WEEX margin mode could not be determined.');
        $params = ['symbol' => $symbol, 'marginType' => $config['marginType']];
        if ($config['marginType'] === 'CROSSED') $params['crossLeverage'] = (string) $leverage;
        else { $params['isolatedLongLeverage'] = (string) $leverage; $params['isolatedShortLeverage'] = (string) $leverage; }
        return $this->request('futures', 'POST', '/capi/v3/account/leverage', $params, true);
    }
}
