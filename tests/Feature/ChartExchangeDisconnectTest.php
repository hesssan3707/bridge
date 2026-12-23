<?php

namespace Tests\Feature;

use App\Http\Controllers\ChartExchangeController;
use App\Models\User;
use App\Models\UserAccountSetting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ChartExchangeDisconnectTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.chart_exchange_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('chart_exchange_test');
        Schema::create('chart_simulated_accounts', function (Blueprint $table) { $table->id(); $table->integer('user_id'); });
        Schema::create('chart_simulated_orders', function (Blueprint $table) { $table->id(); $table->integer('account_id'); $table->string('status'); });
        Schema::create('user_account_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('key');
            $table->text('value')->nullable();
            $table->string('type');
            $table->boolean('is_demo');
            $table->timestamps();
        });
        $this->user = new User();
        $this->user->id = 1;
        UserAccountSetting::setUserSetting(1, 'chart_exchange_connected_7', true, 'boolean', false);
    }

    private function controller(array $activity, bool $fail = false): ChartExchangeController
    {
        return new class($activity, $fail) extends ChartExchangeController {
            public function __construct(private array $response, private bool $fail) {}

            protected function exchange(Request $request)
            {
                return (object) ['id' => 7, 'is_demo_active' => false];
            }

            protected function activity($exchange): array
            {
                if ($this->fail) {
                    throw new \RuntimeException('Exchange unavailable');
                }
                return $this->response;
            }
        };
    }

    private function disconnect(ChartExchangeController $controller)
    {
        $request = Request::create('/', 'POST', ['connected' => false]);
        $request->setUserResolver(fn () => $this->user);
        return $controller->update($request);
    }

    public function test_disconnect_is_blocked_when_orders_or_positions_are_open(): void
    {
        foreach ([['orders' => [['id' => 1]], 'positions' => []], ['orders' => [], 'positions' => [['size' => 1]]]] as $activity) {
            $response = $this->disconnect($this->controller($activity));
            $this->assertSame(422, $response->getStatusCode());
            $this->assertTrue(UserAccountSetting::getUserSetting(1, 'chart_exchange_connected_7', false, false));
        }
    }

    public function test_disconnect_is_blocked_when_internal_order_is_open(): void
    {
        DB::table('chart_simulated_accounts')->insert(['id' => 1, 'user_id' => 1]);
        DB::table('chart_simulated_orders')->insert(['account_id' => 1, 'status' => 'open']);
        $this->assertSame(409, $this->disconnect($this->controller(['orders' => [], 'positions' => []]))->getStatusCode());
    }

    public function test_disconnect_stays_connected_if_exchange_cannot_be_checked(): void
    {
        $response = $this->disconnect($this->controller([], true));

        $this->assertSame(503, $response->getStatusCode());
        $this->assertTrue(UserAccountSetting::getUserSetting(1, 'chart_exchange_connected_7', false, false));
    }

    public function test_disconnect_succeeds_when_account_has_no_activity(): void
    {
        $response = $this->disconnect($this->controller(['orders' => [], 'positions' => []]));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertFalse($response->getData(true)['connected']);
        $this->assertFalse(UserAccountSetting::getUserSetting(1, 'chart_exchange_connected_7', true, false));
    }
}
