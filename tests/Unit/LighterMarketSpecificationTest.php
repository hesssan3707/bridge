<?php

namespace Tests\Unit;

use App\Services\DecentralizedExchanges\Trading\LighterMarketSpecification;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class LighterMarketSpecificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['code' => 200, 'order_books' => [[
            'symbol' => 'BTC', 'market_id' => 1, 'market_type' => 'perp', 'status' => 'active', 'is_frozen' => false,
            'supported_size_decimals' => 4, 'supported_price_decimals' => 2, 'min_base_amount' => '0.0010', 'min_quote_amount' => '10.00',
        ]]])]);
    }

    public function test_decimal_amounts_are_scaled_without_floating_point(): void
    {
        $this->assertSame(['market_index' => 1, 'base_amount' => 123, 'price' => 2000000],
            (new LighterMarketSpecification)->limitOrder('BTCUSDT', '0.012300', '20000.00'));
    }

    public function test_excess_precision_is_not_silently_rounded(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new LighterMarketSpecification)->limitOrder('BTCUSDT', '0.01234', '20000.00');
    }

    public function test_market_minimum_is_enforced(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new LighterMarketSpecification)->limitOrder('BTCUSDT', '0.0010', '100.00');
    }

    public function test_long_order_converts_protection_prices_with_market_precision(): void
    {
        $order = (new LighterMarketSpecification)->protectedLimitOrder('BTCUSDT', '0.0123', '20000', '19000', '22000', false);

        $this->assertSame(['market_index' => 1, 'base_amount' => 123, 'price' => 2000000,
            'is_ask' => false, 'stop_loss' => 1900000, 'take_profit' => 2200000], $order);
    }

    public function test_short_order_requires_stop_above_and_profit_below_entry(): void
    {
        $order = (new LighterMarketSpecification)->protectedLimitOrder('BTCUSDT', '0.0123', '20000', '21000', '18000', true);

        $this->assertSame(2100000, $order['stop_loss']);
        $this->assertSame(1800000, $order['take_profit']);
    }

    public function test_protection_on_the_wrong_side_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new LighterMarketSpecification)->protectedLimitOrder('BTCUSDT', '0.0123', '20000', '21000', '22000', false);
    }

    public function test_protection_cannot_exceed_market_precision(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new LighterMarketSpecification)->protectedLimitOrder('BTCUSDT', '0.0123', '20000', '19000.001', '22000', false);
    }
}
