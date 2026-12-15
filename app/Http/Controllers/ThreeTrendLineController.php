<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ThreeTrendLineController extends Controller
{
    public function analysis(Request $request, \App\Services\ThreeTrendLines\ChartAnalysis $analysis): JsonResponse
    {
        $this->assertAllowedUser();
        $validated = $request->validate([
            'symbol' => ['required', \Illuminate\Validation\Rule::in(\App\Models\ManagedMarket::activeSymbols())],
            'timeframe' => ['required', 'string', 'max:10'],
            'strategy' => ['sometimes', 'integer', \Illuminate\Validation\Rule::in($analysis->available())],
            'simulation_price' => ['sometimes', 'numeric', 'gt:0'],
            'simulation_touched_zone_ids' => ['sometimes', 'array', 'max:200'],
            'simulation_touched_zone_ids.*' => ['integer', 'min:1'],
        ]);
        $selected = (int) ($validated['strategy'] ?? 1);

        $chartController = app(FuturesController::class);
        $chart = $chartController->marketChartData($request)->getData(true)['data'];
        $shapes = DB::table('strategy_trend_lines')
            ->where('user_id', $request->user()->id)
            ->where('symbol', $validated['symbol'])
            ->where('strategy_id', $selected)
            ->where('shape_type', '!=', 'dashed_line')
            ->orderBy('id')
            ->get(['id', 'shape_type', 'start_time', 'start_price', 'end_time', 'end_price', 'auto_extend', 'stop_loss_price', 'take_profit_price', 'third_break_confirmed', 'third_break_confirmed_at', 'third_break_timeframe', 'manual_entry_one', 'manual_entry_two'])
            ->map(static fn ($shape) => (array) $shape)->all();

        $zoneStarts = array_map(static fn ($shape) => min($shape['start_time'], $shape['end_time']), $shapes);
        $candles = $chart['candles'];
        while ($zoneStarts && !empty($chart['has_more']) && $candles && count(array_filter($candles, static fn ($candle) => $candle['time'] < min($zoneStarts))) < 10) {
            $historyRequest = Request::create('/', 'GET', ['symbol' => $validated['symbol'], 'timeframe' => $chart['timeframe'], 'before' => $candles[0]['time']]);
            $historyRequest->setUserResolver(fn () => $request->user());
            $history = $chartController->marketChartData($historyRequest)->getData(true)['data'];
            if (empty($history['candles'])) {
                break;
            }
            $candles = array_merge($history['candles'], $candles);
            $chart['has_more'] = $history['has_more'] ?? false;
        }

        $deletedIds = [];
        if ($selected === 1 && count($shapes) >= 3) {
            foreach ($chart['timeframes'] ?? [] as $frame) {
                if ($frame === $chart['timeframe']) {
                    $frameCandles = $candles;
                } else {
                    $frameRequest = Request::create('/', 'GET', ['symbol' => $validated['symbol'], 'timeframe' => $frame]);
                    $frameRequest->setUserResolver(fn () => $request->user());
                    $frameChart = $chartController->marketChartData($frameRequest)->getData(true)['data'];
                    $frameCandles = $frameChart['candles'];
                    while ($zoneStarts && !empty($frameChart['has_more']) && $frameCandles && $frameCandles[0]['time'] >= min($zoneStarts)) {
                        $historyRequest = Request::create('/', 'GET', ['symbol' => $validated['symbol'], 'timeframe' => $frame, 'before' => $frameCandles[0]['time']]);
                        $historyRequest->setUserResolver(fn () => $request->user());
                        $history = $chartController->marketChartData($historyRequest)->getData(true)['data'];
                        if (empty($history['candles'])) {
                            break;
                        }
                        $frameCandles = array_merge($history['candles'], $frameCandles);
                        $frameChart['has_more'] = $history['has_more'] ?? false;
                    }
                }
                $frameResult = (new \App\Services\ThreeTrendLines\ThreeTrendLineZone())->apply(['timeframe' => $frame, 'candles' => $frameCandles, 'shapes' => $shapes], []);
                $deletedIds = array_merge($deletedIds, $frameResult['deleted_trend_line_ids'] ?? []);
            }
            $deletedIds = array_values(array_unique($deletedIds));
            if ($deletedIds) {
                DB::table('strategy_trend_lines')->where('user_id', $request->user()->id)->where('symbol', $validated['symbol'])->where('strategy_id', $selected)->where('shape_type', 'trendline')->whereIn('id', $deletedIds)->delete();
                $shapes = array_values(array_filter($shapes, static fn ($shape) => !in_array($shape['id'], $deletedIds)));
            }
        }

        $expirations = DB::table('chart_zone_expirations')->where('exchange', $chart['exchange'])
            ->whereIn('trend_line_id', array_column($shapes, 'id'))->get()->keyBy('trend_line_id')->toArray();
        $analysisContext = [
                'symbol' => $validated['symbol'],
                'exchange' => $chart['exchange'],
                'timeframe' => $chart['timeframe'],
                'candles' => $candles,
                'shapes' => $shapes,
                'expirations' => $expirations,
            ];
        $result = $analysis->analyze($analysisContext, $selected);
        $result['deleted_trend_line_ids'] = $deletedIds;
        foreach ($analysis->options($selected)['golden_zones'] ? $result['strategies'] : [] as $strategy) {
            foreach ($strategy['zones'] ?? [] as $zone) {
                if ($zone['expired'] && !isset($expirations[$zone['id']])) {
                    DB::table('chart_zone_expirations')->insertOrIgnore([
                        'trend_line_id' => $zone['id'], 'exchange' => $chart['exchange'],
                        'direction' => $zone['direction'], 'stopped' => $zone['stopped'],
                        'expired_at' => $zone['expired_at'], 'deletable_at' => $zone['deletable_at'],
                    ]);
                }
                if ($zone['stopped'] && $zone['expired_at'] !== null) {
                    DB::table('chart_stop_loss_risks')->insertOrIgnore([
                        'trend_line_id' => $zone['id'], 'user_id' => $request->user()->id,
                        'symbol' => $validated['symbol'], 'exchange' => $chart['exchange'], 'strategy_id' => $selected,
                        'started_at' => $zone['expired_at'],
                        'ends_at' => $zone['expired_at'] + 2 * ($zone['deletable_at'] - $zone['expired_at']),
                    ]);
                }
            }
        }

        if (isset($validated['simulation_price'])) {
            $analysisContext['simulation_price'] = (float) $validated['simulation_price'];
            $analysisContext['simulation_touched_zone_ids'] = $validated['simulation_touched_zone_ids'] ?? [];
            $result = $analysis->analyze($analysisContext, $selected);
            $result['deleted_trend_line_ids'] = $deletedIds;
            $result['simulation_price'] = (float) $validated['simulation_price'];
        }

        if ($analysis->options($selected)['golden_zones']) {
            $now = now()->utc();
            $news = DB::table('economic_news')->whereBetween('event_at', [$now->copy()->subMinutes(30), $now->copy()->addMinutes(30)])
                ->get(['event', 'impact', 'event_at'])->map(static fn ($event) => (array) $event)->all();
            $latestTime = $result['strategies'][0]['latest_candle_time'] ?? $now->timestamp;
            $stopRisks = DB::table('chart_stop_loss_risks')->where('user_id', $request->user()->id)
                ->where('symbol', $validated['symbol'])->where('exchange', $chart['exchange'])->where('strategy_id', $selected)
                ->where('started_at', '<=', $latestTime)->where('ends_at', '>', $latestTime)
                ->get(['trend_line_id'])->map(static fn ($risk) => (array) $risk)->all();
            $latestCandle = $candles ? end($candles) : null;
            $riskPrice = isset($validated['simulation_price']) ? (float) $validated['simulation_price'] : ($latestCandle ? (float) $latestCandle['close'] : null);
            $risk = app(\App\Services\ThreeTrendLines\TradeRisk::class)->evaluate($result['strategies'][0]['zones'] ?? [], $news, $stopRisks, $riskPrice, $latestTime, $result['strategies'][0]['trend_line_zones'] ?? [], $chart['fees'] ?? ['maker' => 0.002, 'taker' => 0.006]);
            $result['strategies'][0]['risk'] = $risk;
            $gross = abs($result['overall']['scores']['buy'] - $result['overall']['scores']['sell']);
            $result['overall']['risk'] = $risk['total'];
            $result['overall']['strength'] = max(0, $gross + $risk['total']);
            if ($gross == 0 || $result['overall']['strength'] <= 0) {
                $result['overall']['signal'] = null;
                $result['overall']['strength'] = 0;
            }
        }

        return response()->json(['success' => true, 'data' => $result])->header('Cache-Control', 'no-store');
    }

    private function assertAllowedUser(): void
    {
        abort_unless(
            strtolower((string) auth()->user()?->email) === 'hesssan3506@gmail.com',
            403
        );
    }

    private function selectedStrategy(Request $request): int
    {
        $validated = $request->validate([
            'strategy' => ['sometimes', 'integer', \Illuminate\Validation\Rule::in(app(\App\Services\ThreeTrendLines\ChartAnalysis::class)->available())],
        ]);

        return (int) ($validated['strategy'] ?? 1);
    }

    private function assertZoneChangeAllowed(Request $request, object $line, bool $deleting): ?array
    {
        $selected = (int) $line->strategy_id;
        if ($line->shape_type !== 'trade_zone' || !app(\App\Services\ThreeTrendLines\ChartAnalysis::class)->options($selected)['golden_zones']) {
            return null;
        }
        $validated = $request->validate(['timeframe' => ['required', 'string', 'max:10']]);
        $analysisRequest = Request::create('/', 'GET', ['symbol' => $line->symbol, 'timeframe' => $validated['timeframe'], 'strategy' => $selected]);
        $analysisRequest->setUserResolver(fn () => $request->user());
        $data = $this->analysis($analysisRequest, app(\App\Services\ThreeTrendLines\ChartAnalysis::class))->getData(true)['data'];
        foreach ($data['strategies'] as $strategy) {
            foreach ($strategy['zones'] ?? [] as $zone) {
                if ((int) $zone['id'] !== (int) $line->id) {
                    continue;
                }
                if ($zone['expired']) {
                    abort_unless($deleting && ($strategy['latest_candle_time'] ?? 0) >= $zone['deletable_at'], 409, 'This expired zone is locked.');
                }
                return $zone;
            }
        }
        abort(409, 'Zone analysis is unavailable.');
    }

    private function assertOutsideLockedZones(Request $request, string $symbol, array $shape, ?int $excludeId = null): void
    {
        $selected = $this->selectedStrategy($request);
        if ($shape['shape_type'] !== 'trade_zone' || !app(\App\Services\ThreeTrendLines\ChartAnalysis::class)->options($selected)['golden_zones']) {
            return;
        }
        $validated = $request->validate(['timeframe' => ['required', 'string', 'max:10']]);
        $analysisRequest = Request::create('/', 'GET', ['symbol' => $symbol, 'timeframe' => $validated['timeframe'], 'strategy' => $selected]);
        $analysisRequest->setUserResolver(fn () => $request->user());
        $data = $this->analysis($analysisRequest, app(\App\Services\ThreeTrendLines\ChartAnalysis::class))->getData(true)['data'];
        $strategy = $data['strategies'][0];
        abort_if(app(\App\Services\ThreeTrendLines\LockedZoneGuard::class)->overlaps($shape, $strategy['zones'] ?? [], $strategy['latest_candle_time'] ?? null, $excludeId), 409, 'This area is protected by a locked zone.');
    }

    public function index(Request $request): JsonResponse
    {
        $this->assertAllowedUser();

        $validated = $request->validate(['symbol' => ['required', \Illuminate\Validation\Rule::in(\App\Models\ManagedMarket::activeSymbols())]]);
        $selected = $this->selectedStrategy($request);
        $lines = DB::table('strategy_trend_lines')
            ->where('user_id', auth()->id())
            ->where('symbol', $validated['symbol'])
            ->where('strategy_id', $selected)
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'lines' => $lines->map(static fn ($line) => [
                'id' => (int) $line->id,
                'shape_type' => $line->shape_type ?? 'trendline',
                'auto_extend' => (bool) $line->auto_extend,
                'start_time' => (int) $line->start_time,
                'start_price' => (float) $line->start_price,
                'end_time' => (int) $line->end_time,
                'end_price' => (float) $line->end_price,
                'stop_loss_price' => $line->stop_loss_price === null ? null : (float) $line->stop_loss_price,
                'take_profit_price' => $line->take_profit_price === null ? null : (float) $line->take_profit_price,
                'third_break_confirmed' => $line->third_break_confirmed === null ? null : (bool) $line->third_break_confirmed,
            ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->assertAllowedUser();
        $selected = $this->selectedStrategy($request);
        $validated = $request->validate([
            'symbol' => ['required', \Illuminate\Validation\Rule::in(\App\Models\ManagedMarket::activeSymbols())],
            'shape_type' => ['required', 'in:trendline,trade_zone,dashed_line'],
            'auto_extend' => ['sometimes', 'boolean'],
            'start_time' => ['required', 'integer', 'min:1'],
            'start_price' => ['required', 'numeric', 'gt:0'],
            'end_time' => ['required', 'integer', 'min:1', 'different:start_time'],
            'end_price' => ['required', 'numeric', 'gt:0'],
            'stop_loss_price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'take_profit_price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
        ]);
        abort_if(
            $validated['shape_type'] === 'trade_zone'
            && abs((float) $validated['start_price'] - (float) $validated['end_price']) < 0.00000001,
            422,
            'A trade zone must have a non-zero height.'
        );

        $startTime = (int) $validated['start_time'];
        $endTime = (int) $validated['end_time'];
        $startPrice = (float) $validated['start_price'];
        $endPrice = (float) $validated['end_price'];
        if ($startTime > $endTime) {
            [$startTime, $endTime] = [$endTime, $startTime];
            [$startPrice, $endPrice] = [$endPrice, $startPrice];
        }

        $this->assertOutsideLockedZones($request, $validated['symbol'], $validated + ['auto_extend' => true]);
        $id = DB::table('strategy_trend_lines')->insertGetId([
            'user_id' => auth()->id(),
            'strategy_id' => $selected,
            'symbol' => $validated['symbol'],
            'timeframe' => 'all',
            'shape_type' => $validated['shape_type'],
            'auto_extend' => $validated['auto_extend'] ?? true,
            'stop_loss_price' => $validated['stop_loss_price'] ?? null,
            'take_profit_price' => $validated['take_profit_price'] ?? null,
            'start_time' => $startTime,
            'start_price' => $startPrice,
            'end_time' => $endTime,
            'end_price' => $endPrice,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'id' => $id], 201);
    }

    public function update(Request $request, int $trendLine): JsonResponse
    {
        $this->assertAllowedUser();
        $selected = $this->selectedStrategy($request);
        $validated = $request->validate([
            'shape_type' => ['required', 'in:trendline,trade_zone,dashed_line'],
            'auto_extend' => ['sometimes', 'boolean'],
            'start_time' => ['required', 'integer', 'min:1'],
            'start_price' => ['required', 'numeric', 'gt:0'],
            'end_time' => ['required', 'integer', 'min:1', 'different:start_time'],
            'end_price' => ['required', 'numeric', 'gt:0'],
            'stop_loss_price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'take_profit_price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
        ]);
        abort_if(
            $validated['shape_type'] === 'trade_zone'
            && abs((float) $validated['start_price'] - (float) $validated['end_price']) < 0.00000001,
            422,
            'A trade zone must have a non-zero height.'
        );

        $line = DB::table('strategy_trend_lines')
            ->where('id', $trendLine)
            ->where('user_id', auth()->id())
            ->where('strategy_id', $selected)
            ->first();
        abort_unless($line, 404);
        $zone = $this->assertZoneChangeAllowed($request, $line, false);
        $direction = $zone['direction'] ?? $zone['preview_direction'] ?? null;
        if ($validated['shape_type'] === 'trade_zone' && $direction) {
            $lower = min((float) $validated['start_price'], (float) $validated['end_price']);
            $upper = max((float) $validated['start_price'], (float) $validated['end_price']);
            $stop = array_key_exists('stop_loss_price', $validated) ? $validated['stop_loss_price'] : $line->stop_loss_price;
            $target = array_key_exists('take_profit_price', $validated) ? $validated['take_profit_price'] : $line->take_profit_price;
            $geometryChanged = (float) $validated['start_price'] !== (float) $line->start_price || (float) $validated['end_price'] !== (float) $line->end_price;
            $stopChanged = ($stop === null) !== ($line->stop_loss_price === null) || ($stop !== null && (float) $stop !== (float) $line->stop_loss_price);
            $targetChanged = ($target === null) !== ($line->take_profit_price === null) || ($target !== null && (float) $target !== (float) $line->take_profit_price);
            abort_if(($geometryChanged || $stopChanged) && $stop !== null && ($direction === 'buy' ? $stop >= $lower : $stop <= $upper), 422, 'Stop loss must be outside the zone on the loss side.');
            abort_if(($geometryChanged || $targetChanged) && $target !== null && ($direction === 'buy' ? $target <= $upper : $target >= $lower), 422, 'Take profit must be outside the zone on the profit side.');
        }
        $this->assertOutsideLockedZones($request, $line->symbol, $validated + ['auto_extend' => (bool) $line->auto_extend], $trendLine);
        $startTime = (int) $validated['start_time'];
        $endTime = (int) $validated['end_time'];
        $startPrice = (float) $validated['start_price'];
        $endPrice = (float) $validated['end_price'];
        if ($startTime > $endTime) {
            [$startTime, $endTime] = [$endTime, $startTime];
            [$startPrice, $endPrice] = [$endPrice, $startPrice];
        }

        $zoneChanged = $line->shape_type === 'trade_zone' && ($startTime !== (int) $line->start_time || $endTime !== (int) $line->end_time || $startPrice !== (float) $line->start_price || $endPrice !== (float) $line->end_price || $validated['shape_type'] !== 'trade_zone');
        DB::table('strategy_trend_lines')->where('id', $trendLine)->update([
            'shape_type' => $validated['shape_type'],
            'auto_extend' => $validated['auto_extend'] ?? (bool) $line->auto_extend,
            'stop_loss_price' => array_key_exists('stop_loss_price', $validated) ? $validated['stop_loss_price'] : $line->stop_loss_price,
            'take_profit_price' => array_key_exists('take_profit_price', $validated) ? $validated['take_profit_price'] : $line->take_profit_price,
            'start_time' => $startTime,
            'start_price' => $startPrice,
            'end_time' => $endTime,
            'end_price' => $endPrice,
            'manual_entry_one' => $zoneChanged ? null : $line->manual_entry_one,
            'manual_entry_two' => $zoneChanged ? null : $line->manual_entry_two,
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true]);
    }

    public function confirmBreak(Request $request, int $trendLine): JsonResponse
    {
        $this->assertAllowedUser();
        $selected = $this->selectedStrategy($request);
        abort_unless($selected === 1, 422);
        $validated = $request->validate([
            'confirmed' => ['required', 'boolean'],
            'timeframe' => ['required', 'string', 'regex:/^\d+[mhdw]$/i', 'max:10'],
        ]);
        $line = DB::table('strategy_trend_lines')->where('id', $trendLine)->where('user_id', auth()->id())
            ->where('strategy_id', $selected)->where('shape_type', 'trendline')->first();
        abort_unless($line, 404);
        DB::table('strategy_trend_lines')->where('id', $trendLine)->update([
            'third_break_confirmed' => $validated['confirmed'],
            'third_break_confirmed_at' => $validated['confirmed'] ? now()->timestamp : null,
            'third_break_timeframe' => $validated['confirmed'] ? $validated['timeframe'] : null,
            'updated_at' => now(),
        ]);
        return response()->json(['success' => true]);
    }

    public function manualEntry(Request $request, int $trendLine): JsonResponse
    {
        $this->assertAllowedUser();
        $selected = $this->selectedStrategy($request);
        $validated = $request->validate(['price' => ['required', 'numeric', 'gt:0']]);
        $line = DB::table('strategy_trend_lines')->where('id', $trendLine)->where('user_id', auth()->id())->where('strategy_id', $selected)->where('shape_type', 'trade_zone')->first();
        abort_unless($line, 404);
        abort_unless($validated['price'] >= min($line->start_price, $line->end_price) && $validated['price'] <= max($line->start_price, $line->end_price), 422);
        $key = $line->manual_entry_one === null ? 'manual_entry_one' : 'manual_entry_two';
        abort_if($line->manual_entry_two !== null, 422);
        DB::table('strategy_trend_lines')->where('id', $trendLine)->update([$key => $validated['price'], 'updated_at' => now()]);
        return response()->json(['success' => true]);
    }

    public function destroy(Request $request, int $trendLine): JsonResponse
    {
        $this->assertAllowedUser();
        $selected = $this->selectedStrategy($request);
        $line = DB::table('strategy_trend_lines')->where('id', $trendLine)->where('user_id', auth()->id())->where('strategy_id', $selected)->first();
        abort_unless($line, 404);
        $this->assertZoneChangeAllowed($request, $line, true);
        $deleted = DB::table('strategy_trend_lines')
            ->where('id', $trendLine)
            ->where('user_id', auth()->id())
            ->where('strategy_id', $selected)
            ->delete();

        abort_unless($deleted > 0, 404);

        return response()->json(['success' => true]);
    }
}
