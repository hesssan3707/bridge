<?php

namespace Tests\Feature;

use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\Trading\OrderSubmissionService;
use App\Services\DecentralizedExchanges\Trading\SignedTradingTransport;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class DexOrderSubmissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.dex_submission_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('dex_submission_test');
        (require database_path('migrations/2026_12_16_000005_create_dex_order_submissions_table.php'))->up();
    }

    public function test_repeated_submission_is_not_sent_twice_and_can_be_reconciled(): void
    {
        $exchange = $this->exchange('aster', ['wallet_address' => '0x'.str_repeat('1', 40)]);
        $parameters = ['symbol' => 'BTCUSDT', 'side' => 'BUY', 'quantity' => '0.01', 'price' => '100'];
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->withArgs(fn ($account, $operation) => $operation === 'create_limit_order')
            ->andReturn(['symbol' => 'BTCUSDT', 'clientOrderId' => 'test-1', 'orderId' => 123, 'status' => 'NEW']);
        $transport->shouldReceive('execute')->once()->withArgs(fn ($account, $operation) => $operation === 'get_order')
            ->andReturn(['symbol' => 'BTCUSDT', 'clientOrderId' => 'test-1', 'orderId' => 123, 'status' => 'FILLED']);
        $service = new OrderSubmissionService($transport);
        $submission = $service->submit($exchange, 'test-1', $parameters);
        $this->assertSame($submission->id, $service->submit($exchange, 'test-1', $parameters)->id);
        $this->assertSame('submitted', $submission->state);
        $reconciled = $service->reconcile($exchange, $submission->id);
        $this->assertSame('reconciled', $reconciled->state);
        $this->assertSame('FILLED', $reconciled->exchange_status);
    }

    public function test_unknown_submission_is_not_retried(): void
    {
        $exchange = $this->exchange('lighter', ['account_index' => '123']);
        $parameters = ['market_index' => 1, 'base_amount' => 2, 'price' => 3, 'is_ask' => false];
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->andThrow(new RuntimeException('timeout'));
        $service = new OrderSubmissionService($transport);
        try {
            $service->submit($exchange, '42', $parameters);
            $this->fail('Submission must fail when the result is unknown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('timeout', $exception->getMessage());
        }
        $this->assertSame('unknown', $service->submit($exchange, '42', $parameters)->state);
    }

    public function test_lighter_protected_submission_is_recorded_and_not_sent_twice(): void
    {
        $exchange = $this->exchange('lighter', ['account_index' => '123']);
        $parameters = ['market_index' => 1, 'base_amount' => 2, 'price' => 100, 'is_ask' => false,
            'stop_loss' => 90, 'take_profit' => 110];
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->with($exchange, 'create_protected_limit_order', [
            'market_index' => 1, 'client_order_index' => 42, 'base_amount' => 2, 'price' => 100,
            'is_ask' => false, 'stop_loss' => 90, 'take_profit' => 110,
        ])->andReturn(['transaction_hash' => 'tx']);
        $service = new OrderSubmissionService($transport);

        $submission = $service->submit($exchange, '42', $parameters);
        $this->assertSame('submitted', $submission->state);
        $this->assertSame('tx', $submission->transaction_hash);
        $this->assertSame($submission->id, $service->submit($exchange, '42', $parameters)->id);
    }

    public function test_lighter_does_not_send_a_partially_protected_order(): void
    {
        $exchange = $this->exchange('lighter', ['account_index' => '123']);
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldNotReceive('execute');

        try {
            (new OrderSubmissionService($transport))->submit($exchange, '42', [
                'market_index' => 1, 'base_amount' => 2, 'price' => 100, 'is_ask' => false, 'stop_loss' => 90,
            ]);
            $this->fail('Incomplete protection must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame(0, DB::table('dex_order_submissions')->count());
        }
    }

    public function test_lighter_reconciliation_requires_matching_market_and_client_id(): void
    {
        $exchange = $this->exchange('lighter', ['account_index' => '123']);
        $parameters = ['market_index' => 1, 'base_amount' => 2, 'price' => 3, 'is_ask' => false];
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->withArgs(fn ($account, $operation) => $operation === 'create_limit_order')
            ->andReturn(['transaction_hash' => 'tx', 'status' => 'submitted']);
        $transport->shouldReceive('execute')->once()->withArgs(fn ($account, $operation) => $operation === 'get_order')
            ->andReturn(['orders' => [['client_order_index' => 42, 'market_index' => 2, 'order_index' => 7, 'status' => 'open']]]);
        $service = new OrderSubmissionService($transport);
        $submission = $service->submit($exchange, '42', $parameters);
        $this->expectException(RuntimeException::class);
        $service->reconcile($exchange, $submission->id);
    }

    public function test_lighter_reconciliation_saves_the_confirmed_order_identifier_and_status(): void
    {
        $exchange = $this->exchange('lighter', ['account_index' => '123']);
        $parameters = ['market_index' => 1, 'base_amount' => 2, 'price' => 3, 'is_ask' => false];
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->withArgs(fn ($account, $operation) => $operation === 'create_limit_order')
            ->andReturn(['transaction_hash' => 'tx']);
        $transport->shouldReceive('execute')->once()->withArgs(fn ($account, $operation) => $operation === 'get_order')
            ->andReturn(['orders' => [['client_order_index' => 42, 'market_index' => 1, 'order_index' => 7, 'status' => 'open']]]);
        $service = new OrderSubmissionService($transport);

        $submission = $service->submit($exchange, '42', $parameters);
        $this->assertNull($submission->exchange_order_id);
        $order = $service->reconcile($exchange, $submission->id);
        $this->assertSame('reconciled', $order->state);
        $this->assertSame('7', $order->exchange_order_id);
        $this->assertSame('open', $order->exchange_status);
    }

    public function test_lighter_reconciliation_rejects_an_account_changed_after_submission(): void
    {
        $exchange = $this->exchange('lighter', ['account_index' => '123']);
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->withArgs(fn ($account, $operation) => $operation === 'create_limit_order')
            ->andReturn(['transaction_hash' => 'tx']);
        $service = new OrderSubmissionService($transport);
        $submission = $service->submit($exchange, '42', ['market_index' => 1, 'base_amount' => 2, 'price' => 3, 'is_ask' => false]);
        $exchange->dex_credentials = ['account_index' => '456'];

        $this->expectException(\InvalidArgumentException::class);
        $service->reconcile($exchange, $submission->id);
    }

    public function test_lighter_reconciliation_rejects_malformed_order_index(): void
    {
        $exchange = $this->exchange('lighter', ['account_index' => '123']);
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->withArgs(fn ($account, $operation) => $operation === 'create_limit_order')
            ->andReturn(['transaction_hash' => 'tx']);
        $transport->shouldReceive('execute')->once()->withArgs(fn ($account, $operation) => $operation === 'get_order')
            ->andReturn(['orders' => [['client_order_index' => 42, 'market_index' => 1, 'order_index' => 'invalid', 'status' => 'open']]]);
        $service = new OrderSubmissionService($transport);
        $submission = $service->submit($exchange, '42', ['market_index' => 1, 'base_amount' => 2, 'price' => 3, 'is_ask' => false]);

        $this->expectException(RuntimeException::class);
        $service->reconcile($exchange, $submission->id);
    }

    public function test_submission_does_not_run_inside_a_database_transaction(): void
    {
        $exchange = $this->exchange('aster', ['wallet_address' => '0x'.str_repeat('1', 40)]);
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldNotReceive('execute');
        $service = new OrderSubmissionService($transport);
        DB::beginTransaction();
        try {
            $service->submit($exchange, 'test-1', []);
            $this->fail('Submission must be outside database transactions.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('database transaction', $exception->getMessage());
        } finally {
            DB::rollBack();
        }
    }

    public function test_same_client_id_cannot_be_reused_for_different_parameters(): void
    {
        $exchange = $this->exchange('aster', ['wallet_address' => '0x'.str_repeat('1', 40)]);
        $parameters = ['symbol' => 'BTCUSDT', 'side' => 'BUY', 'quantity' => '0.01', 'price' => '100'];
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->andReturn(['symbol' => 'BTCUSDT', 'clientOrderId' => 'test-1', 'orderId' => 1, 'status' => 'NEW']);
        $service = new OrderSubmissionService($transport);
        $service->submit($exchange, 'test-1', $parameters);
        $parameters['price'] = '101';
        $this->expectException(RuntimeException::class);
        $service->submit($exchange, 'test-1', $parameters);
    }

    public function test_unexpected_aster_order_response_is_not_marked_submitted_or_retried(): void
    {
        $exchange = $this->exchange('aster', ['wallet_address' => '0x'.str_repeat('1', 40)]);
        $parameters = ['symbol' => 'BTCUSDT', 'side' => 'BUY', 'quantity' => '0.01', 'price' => '100'];
        $transport = $this->mock(SignedTradingTransport::class);
        $transport->shouldReceive('execute')->once()->andReturn(['symbol' => 'ETHUSDT', 'clientOrderId' => 'test-1', 'orderId' => 1]);
        $service = new OrderSubmissionService($transport);

        try {
            $service->submit($exchange, 'test-1', $parameters);
            $this->fail('Unexpected order response must not be accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('reconcile', $exception->getMessage());
        }

        $this->assertSame('unknown', $service->submit($exchange, 'test-1', $parameters)->state);
    }

    private function exchange(string $provider, array $credentials): UserExchange
    {
        $exchange = new UserExchange(['exchange_name' => $provider, 'is_active' => true, 'dex_credentials' => $credentials]);
        $exchange->id = 1;
        return $exchange;
    }
}
