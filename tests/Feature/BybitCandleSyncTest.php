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
    public function test_chart_uses_default_dex_candles_and_utc_history(): void
    {
        config(['app.timezone' => 'Asia/Tehran']);
        foreach (['aster', 'lighter'] as $provider) {
            DB::table('disabled_exchanges')->where('name', 'dex:'.$provider)->delete();
            foreach ([1700000000, 1700000300] as $timestamp) {
                Price::create(['exchange' => $provider, 'market' => 'BTCUSDT', 'timeframe' => '5m', 'source' => 'test',
                    'open' => 10, 'high' => 12, 'low' => 9, 'price' => 11, 'timestamp' => gmdate('Y-m-d H:i:s', $timestamp)]);
            }
            $user = new \App\Models\User(['role' => 'user']);
            $user->setRelation('defaultExchange', new UserExchange(['exchange_name' => $provider, 'is_active' => true]));
            $request = \Illuminate\Http\Request::create('/', 'GET', ['symbol' => 'BTCUSDT', 'timeframe' => '5m', 'before' => 1700000300]);
            $request->setUserResolver(fn () => $user);
            $data = app(\App\Http\Controllers\FuturesController::class)->marketChartData($request)->getData(true)['data'];
            $this->assertSame($provider, $data['exchange']);
            $this->assertSame([1700000000], array_column($data['candles'], 'time'));
        }
    }

    public function test_scheduled_command_reconciles_lighter_into_shared_prices(): void
    {
        DB::table('disabled_exchanges')->insert(['name' => 'bybit']);
        DB::table('disabled_exchanges')->where('name', 'dex:lighter')->delete();
        ManagedMarket::create(['symbol' => 'BTCUSDT', 'is_active' => true]);
        $closed = (intdiv(time(), 60) - 1) * 60000;
        Http::fake(function ($request) use ($closed) {
            if (str_contains($request->url(), '/orderBooks')) {
                return Http::response(['code' => 200, 'order_books' => [['symbol' => 'BTC', 'market_id' => 7, 'market_type' => 'perp', 'status' => 'active']]]);
            }
            if (str_contains($request->url(), '/candles')) {
                return Http::response(['code' => 200, 'c' => $request['resolution'] === '1m'
                    ? [['t' => $closed, 'o' => 10, 'h' => 12, 'l' => 9, 'c' => 11]] : []]);
            }
            return Http::response([], 404);
        });

        $this->artisan('prices:save')->assertExitCode(0);
        $this->assertDatabaseHas('prices', ['exchange' => 'lighter', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'price' => 11]);
    }

    public function test_scheduled_command_reconciles_aster_into_shared_prices(): void
    {
        DB::table('disabled_exchanges')->insert(['name' => 'bybit']);
        DB::table('disabled_exchanges')->where('name', 'dex:aster')->delete();
        ManagedMarket::create(['symbol' => 'BTCUSDT', 'is_active' => true]);
        $closed = (intdiv(time(), 60) - 1) * 60000;
        Http::fake(function ($request) use ($closed) {
            if (str_contains($request->url(), '/exchangeInfo')) {
                return Http::response(['symbols' => [['symbol' => 'BTCUSDT', 'status' => 'TRADING', 'contractType' => 'PERPETUAL']]]);
            }
            if (str_contains($request->url(), '/klines')) {
                return Http::response($request['interval'] === '1m' ? [[$closed, '10', '12', '9', '11']] : []);
            }
            return Http::response([], 404);
        });

        $this->artisan('prices:save')->assertExitCode(0);
        $this->assertDatabaseHas('prices', ['exchange' => 'aster', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'price' => 11]);
    }

    public function test_aster_stream_respects_its_own_availability_setting(): void
    {
        ManagedMarket::create(['symbol' => 'BTCUSDT', 'is_active' => true]);
        DB::table('disabled_exchanges')->where('name', 'dex:aster')->delete();
        $minute = intdiv(time(), 60) * 60;
        $event = ['exchange' => 'aster', 'symbol' => 'BTCUSDT', 'ts' => time() * 1000, 'bar' => [
            'start' => $minute * 1000, 'open' => '100', 'high' => '105', 'low' => '99', 'close' => '104',
        ]];
        (new BybitCandles)->record($event);
        $this->assertDatabaseHas('prices', ['exchange' => 'aster', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'price' => 104]);

        DB::table('disabled_exchanges')->insert(['name' => 'dex:aster']);
        $event['bar']['close'] = '103';
        $event['ts']++;
        (new BybitCandles)->record($event);
        $this->assertDatabaseHas('prices', ['exchange' => 'aster', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'price' => 104]);
    }

    public function test_lighter_stream_stores_candles_and_respects_availability(): void
    {
        ManagedMarket::create(['symbol' => 'BTCUSDT', 'is_active' => true]);
        DB::table('disabled_exchanges')->where('name', 'dex:lighter')->delete();
        $minute = intdiv(time(), 60) * 60;
        $event = ['exchange' => 'lighter', 'symbol' => 'BTCUSDT', 'ts' => time() * 1000, 'bar' => [
            'start' => $minute * 1000, 'open' => '100', 'high' => '105', 'low' => '99', 'close' => '104',
        ]];
        (new BybitCandles)->record($event);
        $this->assertDatabaseHas('prices', ['exchange' => 'lighter', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'price' => 104]);

        DB::table('disabled_exchanges')->insert(['name' => 'dex:lighter']);
        $event['bar']['close'] = '103';
        $event['ts']++;
        (new BybitCandles)->record($event);
        $this->assertDatabaseHas('prices', ['exchange' => 'lighter', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'price' => 104]);
    }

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
        DB::table('disabled_exchanges')->insert([['name' => 'dex:lighter'], ['name' => 'dex:aster']]);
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
            $table->boolean('is_confirmed')->default(false);
            $table->timestamps();
        });
        $schema->create('archived_prices', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('exchange');
            $table->string('market');
            $table->string('timeframe');
            $table->string('source');
            $table->decimal('open', 18, 8)->nullable();
            $table->decimal('high', 18, 8)->nullable();
            $table->decimal('low', 18, 8)->nullable();
            $table->decimal('price', 18, 8);
            $table->timestamp('timestamp');
            $table->boolean('is_confirmed')->default(false);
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
        $schema->create('candle_reconciliation_progress', function (Blueprint $table): void {
            $table->id();
            $table->string('exchange');
            $table->string('market');
            $table->string('timeframe');
            $table->bigInteger('target');
            $table->bigInteger('next_end');
            $table->unique(['exchange', 'market', 'timeframe']);
        });
        $schema->create('candle_reconciliation_checks', function (Blueprint $table): void {
            $table->id();
            $table->string('exchange');
            $table->string('market');
            $table->string('timeframe');
            $table->bigInteger('last_success');
            $table->unique(['exchange', 'market', 'timeframe']);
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

    public function test_sync_resumes_and_repairs_verified_history_legacy(): void
    {
        $this->markTestSkipped('Replaced by independent timeframe reconciliation tests.');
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

    public function test_reconciliation_confirms_and_corrects_closed_candles(): void
    {
        ManagedMarket::query()->update(['is_active' => false]);
        ManagedMarket::firstOrCreate(['symbol' => 'BTCUSDT'], ['is_active' => true])->update(['is_active' => true]);
        $last = intdiv(time(), 60) * 60 - 60;
        Price::create(['exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'source' => 'bybit-linear', 'is_confirmed' => true, 'timestamp' => Carbon::createFromTimestampUTC($last - 51 * 60), 'open' => 100, 'high' => 105, 'low' => 99, 'price' => 104]);
        Price::create(['exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'source' => 'bybit-ws', 'timestamp' => Carbon::createFromTimestampUTC($last), 'open' => 100, 'high' => 105, 'low' => 99, 'price' => 101]);
        Http::fake(function ($request) {
            $start = intdiv((int) $request['start'], 1000);
            $end = intdiv((int) $request['end'], 1000);
            $durations = ['1' => 60, '5' => 300, '15' => 900, '60' => 3600, '240' => 14400, 'D' => 86400];
            $step = $durations[$request['interval']];
            $rows = [];
            for ($timestamp = $start; $timestamp <= $end; $timestamp += $step) $rows[] = [$timestamp * 1000, '100', '105', '99', '104'];
            return Http::response(['retCode' => 0, 'result' => ['list' => $rows]]);
        });
        $this->artisan('prices:save')->assertExitCode(0);
        $candle = Price::where('timeframe', '1m')->where('timestamp', Carbon::createFromTimestampUTC($last))->firstOrFail();
        $this->assertTrue($candle->is_confirmed);
        $this->assertSame(104.0, (float) $candle->price);
        $requests = Http::recorded()->count();
        $this->artisan('prices:save')->assertExitCode(0);
        $this->assertSame($requests, Http::recorded()->count());
    }

    public function test_internal_gap_is_repaired_without_waiting_for_periodic_check(): void
    {
        ManagedMarket::firstOrCreate(['symbol' => 'BTCUSDT'], ['is_active' => true])->update(['is_active' => true]);
        $last = intdiv(time(), 60) * 60 - 60;
        foreach ([-2, 0] as $offset) {
            Price::create(['exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'source' => 'bybit-linear', 'is_confirmed' => true, 'timestamp' => Carbon::createFromTimestampUTC($last + $offset * 60), 'open' => 100, 'high' => 105, 'low' => 99, 'price' => 104]);
        }
        foreach (BybitCandles::DURATIONS as $frame => $duration) {
            DB::table('candle_reconciliation_checks')->insert(['exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => $frame, 'last_success' => time()]);
        }
        Http::fake(function ($request) {
            $start = intdiv((int) $request['start'], 1000);
            $end = intdiv((int) $request['end'], 1000);
            $rows = [];
            for ($timestamp = $start; $timestamp <= $end; $timestamp += 60) $rows[] = [$timestamp * 1000, '100', '105', '99', '104'];
            return Http::response(['retCode' => 0, 'result' => ['list' => $rows]]);
        });

        $this->artisan('prices:save')->assertExitCode(0);
        $this->assertTrue(Price::where('timeframe', '1m')->where('timestamp', Carbon::createFromTimestampUTC($last - 60))->exists());
        $this->assertCount(1, Http::recorded());
        $this->artisan('prices:save')->assertExitCode(0);
        $this->assertCount(1, Http::recorded());

        DB::table('candle_reconciliation_checks')->where('timeframe', '1m')->update(['last_success' => time() - 901]);
        $this->artisan('prices:save')->assertExitCode(0);
        $this->assertCount(2, Http::recorded());
    }

    public function test_old_candles_are_archived(): void
    {
        Price::create(['exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'source' => 'bybit-ws', 'timestamp' => now()->subMonths(2), 'open' => 100, 'high' => 105, 'low' => 99, 'price' => 104]);
        $this->artisan('prices:archive-candles')->assertExitCode(0);
        $this->assertSame(0, DB::table('prices')->count());
        $this->assertSame(1, DB::table('archived_prices')->count());
    }

    public function test_archived_gaps_and_stale_archived_progress_are_ignored(): void
    {
        ManagedMarket::firstOrCreate(['symbol' => 'BTCUSDT'], ['is_active' => true])->update(['is_active' => true]);
        $last = intdiv(time(), 60) * 60 - 60;
        Price::create(['exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'source' => 'bybit-linear', 'is_confirmed' => true, 'timestamp' => Carbon::createFromTimestampUTC($last), 'open' => 100, 'high' => 105, 'low' => 99, 'price' => 104]);
        DB::table('archived_prices')->insert(['id' => 999, 'exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'source' => 'bybit-linear', 'is_confirmed' => true, 'timestamp' => gmdate('Y-m-d H:i:s', $last - 3600), 'open' => 100, 'high' => 105, 'low' => 99, 'price' => 104]);
        foreach (BybitCandles::DURATIONS as $frame => $duration) {
            DB::table('candle_reconciliation_checks')->insert(['exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => $frame, 'last_success' => time()]);
        }
        DB::table('candle_reconciliation_progress')->insert(['exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => '1m', 'target' => $last - 3600, 'next_end' => $last - 60]);
        Http::fake();

        $this->artisan('prices:save')->assertExitCode(0);
        Http::assertNothingSent();
        $this->assertSame(1, DB::table('archived_prices')->count());
        $this->assertSame(0, DB::table('candle_reconciliation_progress')->count());
    }

    public function test_candles_are_archived_at_their_timeframe_retention_boundaries(): void
    {
        $now = Carbon::parse('2026-12-15 12:00:00', 'UTC');
        $this->travelTo($now);
        $retentionDays = ['1m' => 7, '5m' => 15, '15m' => 30, '1h' => 60, '4h' => 120, '1d' => 360];
        $oldIds = [];
        $retainedIds = [];
        foreach ($retentionDays as $timeframe => $days) {
            $boundary = $now->copy()->subDays($days);
            foreach ([-1, 0, 1] as $offset) {
                $id = DB::table('prices')->insertGetId([
                    'exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => $timeframe,
                    'source' => 'bybit-ws', 'timestamp' => $boundary->copy()->addSeconds($offset)->format('Y-m-d H:i:s'),
                    'open' => 100, 'high' => 105, 'low' => 99, 'price' => 104,
                ]);
                if ($offset < 0) $oldIds[] = $id; else $retainedIds[] = $id;
            }
        }
        $unsupportedId = DB::table('prices')->insertGetId([
            'exchange' => 'bybit', 'market' => 'BTCUSDT', 'timeframe' => '30m',
            'source' => 'bybit-ws', 'timestamp' => '2020-01-01 00:00:00',
            'open' => 100, 'high' => 105, 'low' => 99, 'price' => 104,
        ]);

        $this->artisan('prices:archive-candles')->assertExitCode(0);
        $this->assertEqualsCanonicalizing($oldIds, DB::table('archived_prices')->pluck('id')->all());
        $this->assertEqualsCanonicalizing([...$retainedIds, $unsupportedId], DB::table('prices')->pluck('id')->all());
        $this->artisan('prices:archive-candles')->assertExitCode(0);
        $this->assertSame(6, DB::table('archived_prices')->count());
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
