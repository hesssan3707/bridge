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
        $apiKey = (string) config('services.finnhub.key');
        if ($apiKey === '') {
            return response()->json([
                'success' => false,
                'message' => 'FINNHUB_API_KEY is not configured.',
            ], 503);
        }

        $now = now()->utc();
        $cutoff = $now->copy()->subMonth();

        try {
            $result = DB::transaction(function () use ($apiKey, $now, $cutoff) {
                DB::table('economic_news')->where('event_at', '<', $cutoff)->delete();
                DB::table('economic_news_syncs')->insertOrIgnore([
                    'provider' => 'finnhub',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $sync = DB::table('economic_news_syncs')
                    ->where('provider', 'finnhub')
                    ->lockForUpdate()
                    ->first();

                if ($sync->next_fetch_at && Carbon::parse($sync->next_fetch_at, 'UTC')->gt($now)) {
                    return ['cached' => true, 'error' => null];
                }

                $until = $now->copy()->addDay();
                $response = Http::timeout(10)->get('https://finnhub.io/api/v1/calendar/economic', [
                    'from' => $now->toDateString(),
                    'to' => $until->toDateString(),
                    'token' => $apiKey,
                ]);

                if (!$response->successful()) {
                    DB::table('economic_news_syncs')->where('id', $sync->id)->update([
                        'checked_at' => $now,
                        'next_fetch_at' => $now->copy()->addMinutes(10),
                        'updated_at' => $now,
                    ]);

                    return ['cached' => false, 'error' => 'Economic news provider returned an error.'];
                }

                $calendar = $response->json('economicCalendar', []);
                $events = [];
                foreach (is_array($calendar) ? $calendar : [] as $item) {
                    if (strtoupper((string) ($item['country'] ?? '')) !== 'US') {
                        continue;
                    }

                    $rawTime = $item['time'] ?? null;
                    if (!$rawTime) {
                        continue;
                    }

                    try {
                        $eventAt = Carbon::parse($rawTime, 'UTC')->utc();
                    } catch (\Throwable) {
                        continue;
                    }

                    if ($eventAt->lt($now) || $eventAt->gt($until)) {
                        continue;
                    }

                    $eventName = trim((string) ($item['event'] ?? ''));
                    if ($eventName === '') {
                        continue;
                    }

                    $key = hash('sha256', implode('|', ['US', $eventName, $eventAt->toIso8601String()]));
                    $events[] = [
                        'event_key' => $key,
                        'country' => 'US',
                        'event' => $eventName,
                        'impact' => isset($item['impact']) ? (string) $item['impact'] : null,
                        'unit' => isset($item['unit']) ? (string) $item['unit'] : null,
                        'estimate' => isset($item['estimate']) ? (string) $item['estimate'] : null,
                        'previous' => isset($item['prev']) ? (string) $item['prev'] : null,
                        'actual' => isset($item['actual']) ? (string) $item['actual'] : null,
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

                $lastUpcomingEvent = collect($events)
                ->map(fn (array $event) => Carbon::parse($event['event_at'], 'UTC'))
                    ->max();
                $nextFetchAt = $lastUpcomingEvent
                    ? $lastUpcomingEvent->copy()->addMinute()
                    : $now->copy()->addDay();

                DB::table('economic_news_syncs')->where('id', $sync->id)->update([
                    'checked_at' => $now,
                    'next_fetch_at' => $nextFetchAt,
                    'has_events' => $events !== [],
                    'updated_at' => $now,
                ]);

                return ['cached' => false, 'error' => null];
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

        $events = DB::table('economic_news')
            ->where('country', 'US')
            ->whereBetween('event_at', [$now, $now->copy()->addDay()])
            ->orderBy('event_at')
            ->get();

        return response()->json([
            'success' => true,
            'cached' => $result['cached'],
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
