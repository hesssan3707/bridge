<?php

namespace App\Services\DecentralizedExchanges\Trading;

use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\AsterMarketData;
use App\Services\DecentralizedExchanges\LighterMarketData;
use InvalidArgumentException;

class DexSpotTradingService
{
    public function __construct(private UserExchange $exchange) {}

    public function markets(): array
    {
        if ($this->exchange->exchange_name === 'aster') {
            return array_map(fn ($market) => [
                'symbol' => $market['symbol'], 'baseCoin' => $market['baseAsset'],
                'quoteCoin' => $market['quoteAsset'], 'raw' => $market,
            ], app(AsterMarketData::class)->spotMarkets());
        }

        $markets = [];
        foreach (app(LighterMarketData::class)->spotMarkets() as $market) {
            $assets = explode('/', $market['symbol']);
            if (count($assets) !== 2 || $assets[0] === '' || $assets[1] === '') continue;
            $markets[] = ['symbol' => $market['symbol'], 'baseCoin' => $assets[0], 'quoteCoin' => $assets[1], 'raw' => $market];
        }
        return $markets;
    }

    public function create(array $input): array
    {
        $market = collect($this->markets())->first(fn ($market) => $market['symbol'] === $input['symbol']);
        if (! $market) throw new InvalidArgumentException('Spot market is unavailable.');

        if ($this->exchange->exchange_name === 'aster') {
            if (($input['timeInForce'] ?? 'GTC') === 'FOK') throw new InvalidArgumentException('Unsupported time in force.');
            $parameters = ['symbol' => $input['symbol'], 'side' => strtoupper($input['side']),
                'type' => strtoupper($input['orderType']), 'quantity' => (string) $input['qty'],
                'newClientOrderId' => $input['client_id']];
            if ($input['orderType'] === 'Limit') {
                $parameters['price'] = (string) $input['price'];
                $parameters['timeInForce'] = $input['timeInForce'] ?? 'GTC';
            }
            $result = app(SignedTradingTransport::class)->execute($this->exchange, 'spot_create_order', $parameters);
        } else {
            if ($input['orderType'] !== 'Limit' || ($input['timeInForce'] ?? 'GTC') !== 'GTC') {
                throw new InvalidArgumentException('Unsupported Lighter order type.');
            }
            $specification = app(LighterMarketSpecification::class)->spotLimitOrder($market['raw'], (string) $input['qty'], (string) $input['price']);
            $result = (new LighterTradingService($this->exchange, app(SignedTradingTransport::class)))->createLimitOrder(
                $specification['market_index'], $input['client_index'], $specification['base_amount'], $specification['price'], $input['side'] === 'Sell'
            );
            $result['market_index'] = $specification['market_index'];
        }

        return ['market' => $market, 'result' => $result];
    }
}
