<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Models\User;
use App\Models\UserExchange;
use Illuminate\Support\Facades\Http;

class ExchangeApiTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->token = $this->user->generateApiToken();
    }

    public function test_can_get_exchanges()
    {
        UserExchange::factory()->withExchangeName('bybit')->create(['user_id' => $this->user->id, 'is_active' => true, 'status' => 'approved', 'is_default' => true]);
        UserExchange::factory()->withExchangeName('binance')->create(['user_id' => $this->user->id, 'is_active' => true, 'status' => 'approved']);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->getJson('/api/v1/exchanges');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    public function test_can_create_exchange()
    {
        $exchangeData = [
            'exchange_name' => 'bybit',
            'api_key' => 'test_key',
            'api_secret' => 'test_secret',
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->postJson('/api/v1/exchanges', $exchangeData);

        $response->assertStatus(200);
        
        // Check that the exchange was created and API key is properly encrypted/decrypted
        $exchange = UserExchange::where('user_id', $this->user->id)
            ->where('exchange_name', 'bybit')
            ->first();
        $this->assertNotNull($exchange);
        $this->assertEquals('test_key', $exchange->api_key);
    }

    public function test_can_update_exchange()
    {
        $exchange = UserExchange::factory()->create(['user_id' => $this->user->id, 'is_active' => true, 'status' => 'approved', 'is_default' => true]);

        $updateData = [
            'api_key' => 'updated_key',
            'api_secret' => 'updated_secret',
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->putJson("/api/v1/exchanges/{$exchange->id}", $updateData);

        $response->assertStatus(200);
        
        // Check that the exchange was updated and API key is properly encrypted/decrypted
        $exchange->refresh();
        $this->assertEquals('updated_key', $exchange->api_key);
    }

    public function test_can_delete_exchange()
    {
        $exchange = UserExchange::factory()->create(['user_id' => $this->user->id, 'is_active' => true, 'status' => 'approved', 'is_default' => true]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->deleteJson("/api/v1/exchanges/{$exchange->id}");

        $response->assertStatus(200);
        $this->assertDatabaseMissing('user_exchanges', ['id' => $exchange->id]);
    }

    public function test_can_switch_exchange()
    {
        Http::fake(['*' => Http::response(['code' => 200, 'msg' => 'success'])]);
        $exchange1 = UserExchange::factory()->withExchangeName('bybit')->create(['user_id' => $this->user->id, 'is_active' => true, 'status' => 'approved', 'is_default' => true]);
        $exchange2 = UserExchange::factory()->withExchangeName('binance')->create(['user_id' => $this->user->id, 'is_active' => false, 'status' => 'approved']);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->postJson("/api/v1/exchanges/{$exchange2->id}/switch");

        $response->assertStatus(200);
        $this->assertDatabaseHas('user_exchanges', ['id' => $exchange2->id, 'is_active' => true, 'is_default' => true]);
        $this->assertDatabaseHas('user_exchanges', ['id' => $exchange1->id, 'is_active' => true, 'is_default' => false]);
        $this->assertSame($exchange2->id, $this->user->fresh()->getCurrentExchange()->id);
    }

    public function test_can_test_exchange_connection()
    {
        $exchange = UserExchange::factory()->create(['user_id' => $this->user->id, 'is_active' => true, 'status' => 'approved', 'is_default' => true]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->postJson("/api/v1/exchanges/{$exchange->id}/test");

        $response->assertStatus(200);
    }
}
