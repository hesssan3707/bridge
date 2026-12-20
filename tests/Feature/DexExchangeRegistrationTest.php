<?php

namespace Tests\Feature;

use App\Http\Controllers\ExchangeController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Models\User;
use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\ConnectionValidator;
use App\Services\Exchanges\ExchangeFactory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DexExchangeRegistrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.dex_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('dex_test');
        Schema::create('disabled_exchanges', function (Blueprint $table): void {
            $table->string('name')->primary();
        });
        Schema::create('user_exchanges', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('exchange_name');
            $table->text('api_key');
            $table->text('api_secret');
            $table->longText('dex_credentials')->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('is_default')->default(false);
            $table->string('status')->default('pending');
            $table->timestamp('activation_requested_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->unsignedBigInteger('activated_by')->nullable();
            $table->json('validation_results')->nullable();
            $table->timestamp('last_validation_at')->nullable();
            $table->text('user_reason')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamps();
        });
        $user = new User(['role' => 'user']);
        $user->id = 1;
        $this->actingAs($user);
    }

    public function test_both_providers_store_encrypted_credentials_and_preserve_key_on_edit(): void
    {
        foreach (['lighter', 'aster'] as $provider) {
            $key = str_repeat($provider === 'lighter' ? 'a' : 'b', $provider === 'lighter' ? 80 : 64);
            $fields = $provider === 'lighter'
                ? ['account_index' => '123', 'key_index' => '2']
                : ['wallet_address' => '0x'.str_repeat('1', 40), 'signer_address' => '0x'.str_repeat('2', 40)];
            $request = Request::create('/exchanges', 'POST', $fields + ['exchange_name' => $provider, 'private_key' => $key]);
            (new ExchangeController)->store($request);
            $exchange = UserExchange::where('exchange_name', $provider)->firstOrFail();
            $this->assertSame('pending', $exchange->status);
            $this->assertFalse($exchange->is_active);
            $this->assertSame($key, $exchange->dex_credentials['private_key']);
            $this->assertStringNotContainsString($key, DB::table('user_exchanges')->where('id', $exchange->id)->value('dex_credentials'));
            $this->assertArrayNotHasKey('dex_credentials', $exchange->toArray());

            $edit = Request::create('/exchanges/'.$exchange->id, 'PUT', $fields + ['private_key' => '']);
            (new ExchangeController)->update($edit, $exchange);
            $this->assertSame($key, $exchange->fresh()->dex_credentials['private_key']);
            $this->assertSame('pending', $exchange->fresh()->status);
        }
    }

    public function test_admin_can_approve_when_connection_validation_fails(): void
    {
        $exchange = UserExchange::create([
            'user_id' => 1, 'exchange_name' => 'aster', 'api_key' => '', 'api_secret' => '',
            'dex_credentials' => ['private_key' => str_repeat('b', 64)], 'status' => 'pending',
        ]);
        $validator = $this->mock(ConnectionValidator::class);
        $validator->shouldReceive('validate')->once()->andReturn(false);
        $controller = new UserManagementController;
        $request = Request::create('/admin/exchanges/1/approve', 'POST');

        $controller->approveExchange($request, $exchange);
        $this->assertTrue($exchange->fresh()->is_active);
        $this->assertFalse($exchange->fresh()->is_default);
        $this->assertSame('approved', $exchange->fresh()->status);
    }

    public function test_dex_is_not_exposed_as_a_centralized_api_factory_provider(): void
    {
        $this->assertArrayHasKey('lighter', UserExchange::getAvailableExchanges());
        $this->assertArrayHasKey('aster', UserExchange::getAvailableExchanges());
        $this->assertNotContains('lighter', ExchangeFactory::getSupportedExchanges());
        $this->assertNotContains('aster', ExchangeFactory::getSupportedExchanges());
        $this->assertContains('bybit', ExchangeFactory::getSupportedExchanges());
    }

    public function test_api_switches_active_dex_to_default(): void
    {
        $exchange = UserExchange::create([
            'user_id' => 1, 'exchange_name' => 'aster', 'api_key' => '', 'api_secret' => '',
            'dex_credentials' => ['private_key' => str_repeat('b', 64)], 'status' => 'approved', 'is_active' => true,
        ]);
        $response = (new \App\Http\Controllers\Api\V1\ExchangeController)->switchTo($exchange);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($exchange->fresh()->is_active);
        $this->assertTrue($exchange->fresh()->is_default);
    }
}
