<?php

namespace Tests\Feature;

use App\Http\Controllers\WalletBalanceController;
use App\Models\User;
use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\Trading\BalanceView;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\TestCase;

class DexBalanceViewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.dex_balance_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('dex_balance_test');
        Schema::create('disabled_exchanges', function (Blueprint $table): void {
            $table->string('name')->primary();
        });
        Schema::create('user_exchanges', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('exchange_name');
            $table->boolean('is_active');
            $table->string('status');
            $table->timestamps();
        });
        $user = new User(['role' => 'user']);
        $user->id = 1;
        $this->actingAs($user);
    }

    public function test_existing_balance_page_displays_selected_owned_dex_account(): void
    {
        $exchange = UserExchange::create(['user_id' => 1, 'exchange_name' => 'aster', 'is_active' => true, 'status' => 'approved']);
        $this->mock(BalanceView::class)->shouldReceive('read')->once()->withArgs(fn ($value) => $value->id === $exchange->id)
            ->andReturn(['total' => null, 'balances' => [['coin' => 'USDT', 'walletBalance' => 5, 'availableToWithdraw' => 4, 'usdValue' => null]]]);
        $request = Request::create('/balance?exchange_id='.$exchange->id);
        $request->setUserResolver(fn () => auth()->user());

        $view = (new WalletBalanceController)->balance($request);
        $this->assertSame('aster', $view->getData()['exchangeInfo']['name']);
        $this->assertSame('USDT', $view->getData()['perpetualBalances'][0]['coin']);
        $this->assertNull($view->getData()['perpetualTotalEquity']);
    }

    public function test_another_users_account_cannot_be_selected(): void
    {
        $exchange = UserExchange::create(['user_id' => 2, 'exchange_name' => 'lighter', 'is_active' => true, 'status' => 'approved']);
        $request = Request::create('/balance?exchange_id='.$exchange->id);
        $request->setUserResolver(fn () => auth()->user());

        $this->expectException(ModelNotFoundException::class);
        (new WalletBalanceController)->balance($request);
    }
}
