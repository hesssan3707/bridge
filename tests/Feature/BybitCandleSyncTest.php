<?php

namespace Tests\Feature;

use App\Models\ManagedMarket;
use App\Models\Price;
use App\Models\UserExchange;
use App\Services\BybitCandles;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BybitCandleSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.candle_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::setDefaultConnection('candle_test');
        $storage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bridge-candle-test-' . bin2hex(random_bytes(6));
        mkdir($storage . DIRECTORY_SEPARATOR . 'framework', 0777, true);
        $this->app->useStoragePath($storage);
        $schema = Schema::connection('candle_test');
        $schema->create('markets', function (Blueprint $table): void {
            $table->id();
            $table->string('symbol')->unique();
            $table->boolean('is_active');
            $table->timestamps();
        });
        $schema->create('disabled_exchanges', function (Blueprint $table): void {
            $table->string('name')->primary();
        });
        DB::table('disabled_exchanges')->insert(['name' => 'weex']);
        $schema->create('prices', function (Blueprint $table): void {
            $table->id();
            $table->string('exchange');
            $table->string('market');
            $table->string('timeframe');
            $table->string('source');
            $table->decimal('open', 18, 8)->nullable();
            $table->decimal('high', 18, 8)->nullable();
            $table->decimal('low', 18, 8)->nullable();
            $table->decimal('price', 18, 8);
            $table->timestamp('timestamp');
            $table->timestamps();
        });
        $schema->create('candle_sync_states', function (Blueprint $table): void {
            $table->id();
            $table->string('exchange');
            $table->string('market');
            $table->timestamp('start_at');
            $table->timestamp('verified_from')->nullable();
            $table->timestamp('verified_through')->nullable();
            $table->timestamp('audit_next')->nullable();
            $table->timestamps();
            $table->unique(['exchange', 'market']);
        });
    }

    public function test_stream_stores_current_candle_and_stops_for_disabled_market_or_exchange(): void
    {
        ManagedMarket::query()->update(['is_active' => false]);
        $market = ManagedMarket::firstOrCreate(['symbol' => 'BTCUSDT'], ['is_active' => true]);
        $market->update(['is_active' => true]);
        $minute = intdiv(time(), 60) * 60;
        $event = ['symbol' => 'BTCUSDT', 'ts' => (time() * 1000), 'bar' => [
            'start' => $minute * 1000, 'open' => '100', 'high' => '105', 'low' => '99', 'close' => '104',
        ]];
        $service = new BybitCandles();
        $service->record($event);

        $candle = Price::where('exchange', 'bybit')->where('market', 'BTCUSDT')->where('timeframe', '1m')->firstOrFail();
        $this->assertSame($minute, $candle->timestamp->getTimestamp());
        $this->assertSame(104.0, (float) $candle->price);
        $expectedCount = count(array_filter(BybitCandles::DURATIONS, fn (int $duration) => $minute % $duration === 0));
        $this->assertSame($expectedCount, Price::where('market', 'BTCUSDT')->count());

        DB::table('disabled_exchanges')->insert(['name' => 'bybit']);
        $event['ts']++;
        $event['bar']['close'] = '101';
        $service->record($event);
        $this->assertSame(104.0, (float) $candle->fresh()->price);
    }

    public function test_sync_resumes_and_repairs_verified_history(): void
    {
        ManagedMarket::query()->update(['is_active' => false]);
        $market = ManagedMarket::firstOrCreate(['symbol' => 'BTCUSDT'], ['is_active' => true]);
        $market->update(['is_active' => true]);
        $lastClosed = intdiv(time(), 60) * 60 - 60;
        $verified = $lastClosed - 41 * 60;
        Price::create(['exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'source' => 'bybit-linear', 'timestamp' => Carbon::createFromTimestampUTC($verified), 'open' => 100, 'high' => 105, 'low' => 99, 'price' => 104]);
        $liveBucket = intdiv($lastClosed + 60, 300) * 300;
        Price::create(['exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => '5m', 'source' => 'bybit-linear', 'timestamp' => Carbon::createFromTimestampUTC($liveBucket), 'open' => 100, 'high' => 105, 'low' => 99, 'price' => 104]);
        (new BybitCandles())->record([
            'symbol' => 'BTCUSDT', 'ts' => time() * 1000,
            'bar' => ['start' => ($lastClosed + 60) * 1000, 'open' => '100', 'high' => '108', 'low' => '99', 'close' => '106'],
        ]);
        DB::table('candle_sync_states')->insert([
            'exchange' => 'bybit', 'market' => 'BTCUSDT',
            'start_at' => Carbon::createFromTimestamp($verified),
            'verified_from' => Carbon::createFromTimestamp($verified),
            'verified_through' => Carbon::createFromTimestamp($verified),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake(function ($request) {
            $start = intdiv((int) $request['start'], 1000);
            $end = intdiv((int) $request['end'], 1000);
            $step = $request['interval'] === '1' ? 60 : $end - $start + 1;
            $rows = [];
            for ($time = $start; $time <= $end; $time += $step) {
                $rows[] = [$time * 1000, '100', '105', '99', '104'];
            }

            return Http::response(['retCode' => 0, 'result' => ['list' => $rows]]);
        });

        $this->artisan('prices:save')->assertExitCode(0);
        $state = DB::table('candle_sync_states')->where('market', 'BTCUSDT')->first();
        $this->assertSame($lastClosed, Carbon::parse($state->verified_through, 'UTC')->getTimestamp());
        $this->assertSame(42, Price::where('market', 'BTCUSDT')->where('timeframe', '1m')
            ->where('timestamp', '<=', Carbon::createFromTimestamp($lastClosed))->count());
        $live = Price::where('market', 'BTCUSDT')->where('timeframe', '5m')
            ->where('timestamp', Carbon::createFromTimestamp($liveBucket))->firstOrFail();
        $this->assertSame(106.0, (float) $live->price);
        $this->assertSame(108.0, (float) $live->high);
        $requests = Http::recorded()->count();
        $missing = Carbon::createFromTimestampUTC($verified + 10 * 60);
        $incorrect = Carbon::createFromTimestampUTC($verified + 11 * 60);
        Price::where('timeframe', '1m')->where('timestamp', $missing)->delete();
        Price::where('timeframe', '1m')->where('timestamp', $incorrect)->update(['price' => 101]);
        $this->artisan('prices:save')->assertExitCode(0);
        $this->assertGreaterThan($requests, Http::recorded()->count());
        $this->assertSame(104.0, (float) Price::where('timeframe', '1m')->where('timestamp', $missing)->firstOrFail()->price);
        $this->assertSame(104.0, (float) Price::where('timeframe', '1m')->where('timestamp', $incorrect)->firstOrFail()->price);
    }

    public function test_disabled_exchange_is_hidden_from_account_queries_and_new_requests(): void
    {
        Schema::connection('candle_test')->create('user_exchanges', function (Blueprint $table): void {
            $table->id();
            $table->string('exchange_name');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });
        DB::table('user_exchanges')->insert([
            ['exchange_name' => 'bybit', 'is_active' => true],
            ['exchange_name' => 'binance', 'is_active' => true],
        ]);
        DB::table('disabled_exchanges')->insert(['name' => 'bybit']);

        $this->assertSame(['binance'], UserExchange::pluck('exchange_name')->all());
        $this->assertArrayNotHasKey('bybit', UserExchange::getAvailableExchanges());

        Http::fake();
        $this->artisan('prices:save')->assertExitCode(0);
        Http::assertNothingSent();
    }
}
