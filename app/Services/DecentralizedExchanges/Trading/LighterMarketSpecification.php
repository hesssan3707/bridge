<?php

namespace App\Services\DecentralizedExchanges\Trading;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class LighterMarketSpecification
{
    public function spotLimitOrder(array $market, string $quantity, string $price): array
    {
        if (!extension_loaded('bcmath')) throw new RuntimeException('BCMath is required for exact order calculations.');
        if (($market['market_type'] ?? null) !== 'spot' || ($market['status'] ?? null) !== 'active' || ($market['is_frozen'] ?? false)) {
            throw new InvalidArgumentException('Spot market is not active.');
        }
        return $this->limitOrderForMarket($market, $quantity, $price);
    }

    public function limitOrder(string $symbol, string $quantity, string $price): array
    {
        if (!extension_loaded('bcmath')) throw new RuntimeException('BCMath is required for exact order calculations.');
        $market = $this->market($symbol);
        return $this->limitOrderForMarket($market, $quantity, $price);
    }

    public function protectedLimitOrder(string $symbol, string $quantity, string $price, string $stopLoss, string $takeProfit, bool $isAsk): array
    {
        if (!extension_loaded('bcmath')) throw new RuntimeException('BCMath is required for exact order calculations.');
        $market = $this->market($symbol);
        $order = $this->limitOrderForMarket($market, $quantity, $price);
        $stopUnits = $this->units($stopLoss, $market['supported_price_decimals'], '4294967295');
        $profitUnits = $this->units($takeProfit, $market['supported_price_decimals'], '4294967295');

        if ($isAsk ? ($stopUnits <= $order['price'] || $profitUnits >= $order['price'])
            : ($stopUnits >= $order['price'] || $profitUnits <= $order['price'])) {
            throw new InvalidArgumentException('Stop loss and take profit must be on opposite sides of the entry price.');
        }

        return $order + ['is_ask' => $isAsk, 'stop_loss' => $stopUnits, 'take_profit' => $profitUnits];
    }

    private function market(string $symbol): array
    {
        if (!preg_match('/^[A-Z0-9]{2,30}USDT$/', $symbol)) throw new InvalidArgumentException('Invalid market symbol.');
        $response = Http::acceptJson()->timeout(15)->get('https://mainnet.zklighter.elliot.ai/api/v1/orderBooks')->throw()->json();
        if (($response['code'] ?? null) !== 200 || !is_array($response['order_books'] ?? null)) throw new RuntimeException('Invalid market response.');
        $markets = array_values(array_filter($response['order_books'], fn ($market) =>
            is_array($market) && ($market['market_type'] ?? null) === 'perp' && ($market['status'] ?? null) === 'active'
            && !($market['is_frozen'] ?? false) && strtoupper((string) ($market['symbol'] ?? '')).'USDT' === $symbol));
        if (count($markets) !== 1) throw new RuntimeException('Market is unavailable or ambiguous.');
        return $markets[0];
    }

    private function limitOrderForMarket(array $market, string $quantity, string $price): array
    {
        $sizeDecimals = $market['supported_size_decimals'] ?? null;
        $priceDecimals = $market['supported_price_decimals'] ?? null;
        if (!is_int($market['market_id'] ?? null) || !is_int($sizeDecimals) || !is_int($priceDecimals)
            || $sizeDecimals < 0 || $sizeDecimals > 18 || $priceDecimals < 0 || $priceDecimals > 18
            || !is_string($market['min_base_amount'] ?? null) || !is_string($market['min_quote_amount'] ?? null)) {
            throw new RuntimeException('Incomplete market specification.');
        }
        $baseUnits = $this->units($quantity, $sizeDecimals, (string) PHP_INT_MAX);
        $priceUnits = $this->units($price, $priceDecimals, '4294967295');
        if (!preg_match('/^[0-9]+(?:\.[0-9]+)?$/', $market['min_base_amount'])
            || !preg_match('/^[0-9]+(?:\.[0-9]+)?$/', $market['min_quote_amount'])) throw new RuntimeException('Invalid market minimum.');
        $baseScale = max($sizeDecimals, strlen(explode('.', $market['min_base_amount'], 2)[1] ?? ''));
        $quoteScale = max($sizeDecimals + $priceDecimals, strlen(explode('.', $market['min_quote_amount'], 2)[1] ?? ''));
        if (bccomp($quantity, $market['min_base_amount'], $baseScale) < 0
            || bccomp(bcmul($quantity, $price, $quoteScale), $market['min_quote_amount'], $quoteScale) < 0) {
            throw new InvalidArgumentException('Order does not meet the market minimum.');
        }
        return ['market_index' => $market['market_id'], 'base_amount' => $baseUnits, 'price' => $priceUnits];
    }

    private function units(string $value, int $decimals, string $maximum): int
    {
        if (!preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/', $value)) throw new InvalidArgumentException('Invalid decimal amount.');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = rtrim($fraction, '0');
        if (strlen($fraction) > $decimals) throw new InvalidArgumentException('Order precision exceeds the market limit.');
        $units = ltrim($whole.str_pad($fraction, $decimals, '0'), '0');
        if ($units === '' || bccomp($units, $maximum, 0) > 0) throw new InvalidArgumentException('Order amount is outside the supported range.');
        return (int) $units;
    }
}
