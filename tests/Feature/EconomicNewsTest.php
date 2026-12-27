<?php

namespace Tests\Feature;

use App\Http\Controllers\EconomicNewsController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EconomicNewsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('economic_news', function (Blueprint $table) {
            $table->id();
            $table->string('event_key')->unique();
            $table->string('country');
            $table->string('event');
            $table->string('impact')->nullable();
            $table->string('unit')->nullable();
            $table->string('estimate')->nullable();
            $table->string('previous')->nullable();
            $table->string('actual')->nullable();
            $table->timestamp('event_at');
            $table->timestamps();
        });
        Schema::create('economic_news_syncs', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->unique();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('next_fetch_at')->nullable();
            $table->boolean('has_events')->default(false);
            $table->timestamps();
        });
    }

    public function test_forex_factory_events_are_converted_to_tehran_time_and_cached(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-15 12:00:00', 'UTC'));
        Http::fake(['nfs.faireconomy.media/*' => Http::response([
            ['country' => 'USD', 'title' => 'Retail Sales', 'date' => '2026-12-15T08:30:00-05:00', 'impact' => 'High', 'forecast' => '0.2%', 'previous' => '0.1%'],
            ['country' => 'USD', 'title' => 'Low impact', 'date' => '2026-12-15T08:30:00-05:00', 'impact' => 'Low'],
            ['country' => 'EUR', 'title' => 'Other', 'date' => '2026-12-15T08:30:00-05:00', 'impact' => 'High'],
        ])]);

        $controller = new EconomicNewsController();
        $result = $controller->upcomingUsd()->getData(true);
        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['events']);
        $this->assertSame('2026-12-15 17:00', $result['events'][0]['time']);
        $this->assertSame('Retail Sales', $result['events'][0]['event']);
        $this->assertTrue($controller->upcomingUsd()->getData(true)['cached']);
        Http::assertSentCount(1);
    }

    public function test_provider_error_is_not_cached_as_an_empty_success(): void
    {
        Http::fake(['nfs.faireconomy.media/*' => Http::response([], 403)]);
        $controller = new EconomicNewsController();
        $this->assertSame(502, $controller->upcomingUsd()->status());
        $this->assertSame(502, $controller->upcomingUsd()->status());
        Http::assertSentCount(1);
        $this->travel(10)->minutes();
        $this->assertSame(502, $controller->upcomingUsd()->status());
        Http::assertSentCount(2);
    }

    public function test_news_older_than_a_month_is_preserved(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-15 12:00:00', 'UTC'));
        \Illuminate\Support\Facades\DB::table('economic_news')->insert([
            'event_key' => 'old', 'country' => 'US', 'event' => 'Old event', 'impact' => 'High',
            'event_at' => '2026-01-01 12:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake(['nfs.faireconomy.media/*' => Http::response([])]);
        (new EconomicNewsController())->upcomingUsd();
        $this->assertDatabaseHas('economic_news', ['event_key' => 'old']);
    }

    public function test_cached_events_remain_available_when_provider_fails(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-15 12:00:00', 'UTC'));
        Http::fakeSequence()->push([
            ['country' => 'USD', 'title' => 'PPI', 'date' => '2026-12-15T08:30:00-05:00', 'impact' => 'High'],
        ])->push([], 503);
        $controller = new EconomicNewsController();
        $this->assertFalse($controller->upcomingUsd()->getData(true)['stale']);
        $this->travel(61)->minutes();
        $result = $controller->upcomingUsd()->getData(true);
        $this->assertTrue($result['stale']);
        $this->assertSame('PPI', $result['events'][0]['event']);
        $this->assertTrue($controller->upcomingUsd()->getData(true)['stale']);
    }

    public function test_events_include_recent_news_but_not_tomorrow_in_tehran(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-15 20:20:00', 'UTC'));
        Http::fake(['nfs.faireconomy.media/*' => Http::response([
            ['country' => 'USD', 'title' => 'Recent', 'date' => '2026-12-15T15:10:00-05:00', 'impact' => 'High'],
            ['country' => 'USD', 'title' => 'Old', 'date' => '2026-12-15T15:04:00-05:00', 'impact' => 'High'],
            ['country' => 'USD', 'title' => 'Today', 'date' => '2026-12-15T15:25:00-05:00', 'impact' => 'Medium'],
            ['country' => 'USD', 'title' => 'Tomorrow', 'date' => '2026-12-15T15:35:00-05:00', 'impact' => 'High'],
        ])]);
        $events = (new EconomicNewsController())->upcomingUsd()->getData(true)['events'];
        $this->assertSame(['Old', 'Recent', 'Today'], array_column($events, 'event'));
    }

    public function test_successful_feed_is_refreshed_without_deleting_previous_events(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-15 12:00:00', 'UTC'));
        Http::fakeSequence()->push([
            ['country' => 'USD', 'title' => 'Removed event', 'date' => '2026-12-15T08:30:00-05:00', 'impact' => 'High'],
        ])->push([
            ['country' => 'USD', 'title' => 'Updated event', 'date' => '2026-12-15T08:30:00-05:00', 'impact' => 'High'],
        ]);
        $controller = new EconomicNewsController();
        $this->assertSame('Removed event', $controller->upcomingUsd()->getData(true)['events'][0]['event']);
        $this->travel(59)->minutes();
        $this->assertTrue($controller->upcomingUsd()->getData(true)['cached']);
        Http::assertSentCount(1);
        $this->travel(1)->minute();
        $this->assertEqualsCanonicalizing(['Removed event', 'Updated event'], array_column($controller->upcomingUsd()->getData(true)['events'], 'event'));
        Http::assertSentCount(2);
    }
}
