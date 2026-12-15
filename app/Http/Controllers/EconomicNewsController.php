<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class EconomicNewsController extends Controller
{
    public function upcomingUsd(): JsonResponse
    {
        $now = now()->utc();
        $cutoff = $now->copy()->subMonth();

        try {
            $result = DB::transaction(function () use ($now, $cutoff) {
                DB::table('economic_news')->where('event_at', '<', $cutoff)->delete();
                DB::table('economic_news_syncs')->insertOrIgnore([
                    'provider' => 'forexfactory',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $sync = DB::table('economic_news_syncs')
                    ->where('provider', 'forexfactory')
                    ->lockForUpdate()
                    ->first();

                if ($sync->next_fetch_at && Carbon::parse($sync->next_fetch_at, 'UTC')->gt($now)) {
                    $stale = !$sync->checked_at || Carbon::parse($sync->next_fetch_at, 'UTC')->gt(Carbon::parse($sync->checked_at, 'UTC')->addHour());

                    return ['cached' => true, 'stale' => $stale, 'error' => !$sync->checked_at ? 'Economic news provider is unavailable.' : null];
                }

                $until = $now->copy()->addDay();
                $from = $now->copy()->timezone('Asia/Tehran')->startOfDay()->utc()->subMinutes(15);
                try {
                    $response = Http::timeout(20)->get('https://nfs.faireconomy.media/ff_calendar_thisweek.json');
                } catch (\Illuminate\Http\Client\ConnectionException) {
                    DB::table('economic_news_syncs')->where('id', $sync->id)->update(['next_fetch_at' => $now->copy()->addMinutes(10), 'updated_at' => $now]);
                    return ['cached' => true, 'stale' => true, 'error' => $sync->checked_at ? null : 'Economic news provider is unavailable.'];
                }

                if (!$response->successful() || !is_array($response->json()) || !array_is_list($response->json())) {
                    DB::table('economic_news_syncs')->where('id', $sync->id)->update(['next_fetch_at' => $now->copy()->addMinutes(10), 'updated_at' => $now]);
                    return ['cached' => true, 'stale' => true, 'error' => $sync->checked_at ? null : 'Economic news provider returned an error.'];
                }

                $calendar = $response->json();
                $events = [];
                foreach (is_array($calendar) ? $calendar : [] as $item) {
                    if (strtoupper((string) ($item['country'] ?? '')) !== 'USD') {
                        continue;
                    }

                    if (!in_array(strtolower(trim((string) ($item['impact'] ?? ''))), ['medium', 'high'], true)) {
                        continue;
                    }

                    $rawTime = $item['date'] ?? null;
                    if (!is_string($rawTime) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/', $rawTime)) {
                        continue;
                    }

                    try {
                        $eventAt = Carbon::parse($rawTime, 'UTC')->utc();
                    } catch (\Throwable) {
                        continue;
                    }

                    if ($eventAt->lt($from) || $eventAt->gt($until)) {
                        continue;
                    }

                    $eventName = trim((string) ($item['title'] ?? ''));
                    if ($eventName === '') {
                        continue;
                    }

                    $key = hash('sha256', implode('|', ['US', $eventName, $eventAt->toIso8601String()]));
                    $events[] = [
                        'event_key' => $key,
                        'country' => 'US',
                        'event' => $eventName,
                        'impact' => isset($item['impact']) ? (string) $item['impact'] : null,
                        'unit' => null,
                        'estimate' => isset($item['forecast']) ? (string) $item['forecast'] : null,
                        'previous' => isset($item['previous']) ? (string) $item['previous'] : null,
                        'actual' => null,
                        'event_at' => $eventAt,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($events !== []) {
                    DB::table('economic_news')->upsert(
                        $events,
                        ['event_key'],
                        ['impact', 'unit', 'estimate', 'previous', 'actual', 'updated_at']
                    );
                }

                DB::table('economic_news')->where('country', 'US')->whereBetween('event_at', [$from, $until])
                    ->whereNotIn('event_key', array_column($events, 'event_key'))->delete();

                DB::table('economic_news_syncs')->where('id', $sync->id)->update([
                    'checked_at' => $now,
                    'next_fetch_at' => $now->copy()->addHour(),
                    'has_events' => $events !== [],
                    'updated_at' => $now,
                ]);

                return ['cached' => false, 'stale' => false, 'error' => null];
            });
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Economic news could not be loaded.',
            ], 502);
        }

        if ($result['error']) {
            return response()->json(['success' => false, 'message' => $result['error']], 502);
        }

        $startOfToday = $now->copy()->timezone('Asia/Tehran')->startOfDay()->utc();
        $endOfToday = $now->copy()->timezone('Asia/Tehran')->endOfDay()->utc();
        $events = DB::table('economic_news')
            ->where('country', 'US')
            ->whereIn('impact', ['Medium', 'High', 'medium', 'high'])
            ->whereBetween('event_at', [$startOfToday->copy()->subMinutes(15), $endOfToday])
            ->orderBy('event_at')
            ->get();

        return response()->json([
            'success' => true,
            'cached' => $result['cached'],
            'stale' => $result['stale'],
            'events' => $events->map(static fn ($event) => [
                'time' => Carbon::parse($event->event_at, 'UTC')->timezone('Asia/Tehran')->format('Y-m-d H:i'),
                'timestamp' => Carbon::parse($event->event_at, 'UTC')->timestamp,
                'event' => $event->event,
                'impact' => $event->impact,
                'estimate' => $event->estimate,
                'previous' => $event->previous,
            ])->values(),
        ]);
    }
}
