<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Models\User;
use App\Models\UserExchange;
use Illuminate\Support\Facades\Http;

class MarketApiTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->token = $this->user->generateApiToken();

        UserExchange::factory()->withExchangeName('bybit')->create([
            'user_id' => $this->user->id,
            'is_active' => true,
        ]);
    }

    public function test_can_get_best_price()
    {
        Http::fake(['*' => Http::response(['retCode' => 0, 'result' => ['list' => [['lastPrice' => '42000']]]])]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->postJson('/api/v1/best-price', [
            'markets' => ['BTCUSDT'],
            'type' => 'spot',
            'side' => 'buy',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => [
                        'market',
                        'best_price',
                        'exchange',
                    ]
                ]
            ])
            ->assertJsonPath('data.0.market', 'BTCUSDT')
            ->assertJsonPath('data.0.best_price', 42000)
            ->assertJsonPath('data.0.exchange', 'bybit');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v5/market/tickers') && $request['category'] === 'spot' && $request['symbol'] === 'BTCUSDT');
    }
}
