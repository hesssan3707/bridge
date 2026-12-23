<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ThreeTrendLineController extends Controller
{
    public function simulatedOrders(Request $request): JsonResponse
    {
        $this->assertAllowedUser();
        return response()->json(app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->snapshot($request->user()->id) + ['orders_enabled' => app(\App\Services\ThreeTrendLines\ChartTradingSessions::class)->enabled($request->user()->id)]);
    }

    public function synchronizeSimulatedOrders(Request $request): JsonResponse
    {
        $this->assertAllowedUser();
        $analysisService = app(\App\Services\ThreeTrendLines\ChartAnalysis::class);
        $validated = $request->validate([
            'symbol' => ['required', \Illuminate\Validation\Rule::in(\App\Models\ManagedMarket::activeSymbols())],
            'timeframe' => ['required', 'string', 'max:10'],
            'strategy' => ['required', 'integer', \Illuminate\Validation\Rule::in($analysisService->available())],
        ]);
        $activeExchange = $request->user()->getCurrentExchange();
        $connected = $activeExchange && \App\Models\UserAccountSetting::getUserSetting($request->user()->id, 'chart_exchange_connected_'.$activeExchange->id, false, (bool) $activeExchange->is_demo_active);
        if ($connected) {
            return response()->json(app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->snapshot($request->user()->id) + ['warnings' => ['Exchange order execution is not available.']]);
        }
        $warnings = app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($request->user());
        if (!$warnings && app(\App\Services\ThreeTrendLines\ChartTradingSessions::class)->enabled($request->user()->id) && $analysisService->options((int) $validated['strategy'])['golden_zones']) {
            $analysisRequest = Request::create('/', 'GET', $validated);
            $analysisRequest->setUserResolver(fn () => $request->user());
            $result = $this->analysis($analysisRequest, $analysisService)->getData(true)['data'];
            $chartRequest = Request::create('/', 'GET', ['symbol' => $validated['symbol'], 'timeframe' => $validated['timeframe']]);
            $chartRequest->setUserResolver(fn () => $request->user());
            $chart = app(FuturesController::class)->marketChartData($chartRequest)->getData(true)['data'];
            $candles = $chart['candles'] ?? [];
            $latest = $candles ? end($candles) : null;
            $exchange = $request->user()->getCurrentExchange();
            $defaultRisk = \App\Models\UserAccountSetting::getDefaultRisk($request->user()->id, (bool) ($exchange->is_demo_active ?? false));
            if ($latest && ($chart['timeframe'] ?? null) === $validated['timeframe']) {
                foreach ($result['strategies'][0]['zones'] ?? [] as $zone) {
                    $direction = $zone['direction'] ?? $zone['preview_direction'] ?? null;
                    $risk = $zone['risk_percent'] ?? $defaultRisk;
                    $score = (float) ($zone['order_preview_score'] ?? $zone['score'] ?? 0);
                    $existing = DB::table('chart_simulated_orders')->where('trend_line_id', $zone['id'])->first();
                    if ($existing) {
                        if ($existing->status === 'open') {
                            $state = json_decode($existing->state, true, 512, JSON_THROW_ON_ERROR);
                            $baseRisk = $risk ?? $state['base_risk_percent'] ?? $existing->risk_percent;
                            try { app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->applyScore($request->user()->id, (int) $zone['id'], (float) $baseRisk, $zone['expired'] ? 0 : $score); }
                            catch (\InvalidArgumentException $exception) { $warnings[] = "Zone {$zone['id']}: " . $exception->getMessage(); }
                        }
                        continue;
                    }
                    if (!$direction || !$risk || $zone['expired'] || $score <= 0 || empty($zone['levels_ready']) || empty($zone['entries'])) continue;
                    $entries = array_map(static fn ($entry) => ['price' => $entry['price'], 'volume' => (float) $entry['volume'] * 25], $zone['entries']);
                    try {
                        app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->create(
                            $request->user()->id, (int) $zone['id'], $validated['symbol'], $direction, (float) $risk,
                            $defaultRisk === null ? null : (float) $defaultRisk, (float) $latest['close'], (float) $zone['stop_loss'],
                            (float) $zone['take_profit'], $entries, $validated['timeframe'], $chart['exchange'], max((int) $latest['time'], (int) $zone['start_time'] - 1), (float) ($chart['fees']['maker'] ?? 0), (float) ($chart['fees']['taker'] ?? 0), $score
                        );
                    } catch (\InvalidArgumentException $exception) {
                        $warnings[] = "Zone {$zone['id']}: " . $exception->getMessage();
                    }
                }
            }
        }
        return response()->json(app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->snapshot($request->user()->id) + ['warnings' => $warnings]);
    }

    public function setOrdersEnabled(Request $request): JsonResponse
    {
        $this->assertAllowedUser();
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);
        app(\App\Services\ThreeTrendLines\ChartTradingSessions::class)->setEnabled($request->user()->id, $validated['enabled']);
        return response()->json(['enabled' => $validated['enabled']]);
    }

    public function startSession(Request $request): JsonResponse
    {
        $this->assertAllowedUser();
        $warnings = app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($request->user());
        abort_if($warnings, 409, 'Simulated order reconciliation is unavailable.');
        app(\App\Services\ThreeTrendLines\ChartTradingSessions::class)->start($request->user()->id);
        return response()->json(['success' => true]);
    }

    public function sessionHistory(Request $request): JsonResponse
    {
        $this->assertAllowedUser();
        return response()->json(['sessions' => app(\App\Services\ThreeTrendLines\ChartTradingSessions::class)->history($request->user()->id)]);
    }

    public function analysis(Request $request, \App\Services\ThreeTrendLines\ChartAnalysis $analysis): JsonResponse
    {
        $this->assertAllowedUser();
        $validated = $request->validate([
            'symbol' => ['required', \Illuminate\Validation\Rule::in(\App\Models\ManagedMarket::activeSymbols())],
            'timeframe' => ['required', 'string', 'max:10'],
            'strategy' => ['sometimes', 'integer', \Illuminate\Validation\Rule::in($analysis->available())],
            'revalidate_lines' => ['sometimes', 'boolean'],
            'simulation_price' => ['sometimes', 'numeric', 'gt:0'],
            'simulation_touched_zone_ids' => ['sometimes', 'array', 'max:200'],
            'simulation_touched_zone_ids.*' => ['integer', 'min:1'],
        ]);
        $selected = (int) ($validated['strategy'] ?? 1);
        $revalidateLines = !empty($validated['revalidate_lines']);

        $chartController = app(FuturesController::class);
        $chart = $chartController->marketChartData($request)->getData(true)['data'];
        $shapes = DB::table('strategy_trend_lines')
            ->where('user_id', $request->user()->id)
            ->where('symbol', $validated['symbol'])
            ->where('strategy_id', $selected)
            ->where('shape_type', '!=', 'dashed_line')
            ->orderBy('id')
            ->get(['id', 'shape_type', 'start_time', 'start_price', 'end_time', 'end_price', 'auto_extend', 'stop_loss_price', 'take_profit_price', 'manual_entry_one', 'manual_entry_two'])
            ->map(static fn ($shape) => (array) $shape)->all();

        if ($analysis->options($selected)['golden_zones']) {
            $settings = DB::table('chart_zone_settings')->where('user_id', $request->user()->id)
                ->whereIn('trend_line_id', array_column($shapes, 'id'))->get()->keyBy('trend_line_id');
            foreach ($shapes as &$shape) {
                if (isset($settings[$shape['id']])) {
                    $shape['configured_entries'] = json_decode($settings[$shape['id']]->entries, true, 512, JSON_THROW_ON_ERROR);
                    $shape['risk_percent'] = (float) $settings[$shape['id']]->risk_percent;
                }
            }
            unset($shape);
        }

        $zoneStarts = array_map(static fn ($shape) => min($shape['start_time'], $shape['end_time']), $shapes);
        $historyStarts = array_map(static function ($shape) {
            $start = min($shape['start_time'], $shape['end_time']);
            return $shape['shape_type'] === 'trendline' ? max(1, (int) floor($start - 0.1 * abs($shape['end_time'] - $shape['start_time']))) : $start;
        }, $shapes);
        $candles = $chart['candles'];
        while ($zoneStarts && !empty($chart['has_more']) && $candles && ((int) $candles[0]['time'] > min($historyStarts) || count(array_filter($candles, static fn ($candle) => $candle['time'] < min($zoneStarts))) < 10)) {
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
        $currentLineValidations = $selected === 1 ? $this->lineValidations($shapes, $candles, $chart['exchange'], $chart['timeframe'], $revalidateLines) : [];

        $expirations = DB::table('chart_zone_expirations')->where('exchange', $chart['exchange'])
            ->whereIn('trend_line_id', array_column($shapes, 'id'))->get()->keyBy('trend_line_id')->toArray();
        $analysisContext = [
                'symbol' => $validated['symbol'],
                'exchange' => $chart['exchange'],
                'timeframe' => $chart['timeframe'],
                'candles' => $candles,
                'shapes' => $shapes,
                'expirations' => $expirations,
                'line_validations' => $currentLineValidations,
                'orders_enabled' => app(\App\Services\ThreeTrendLines\ChartTradingSessions::class)->enabled($request->user()->id),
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

    private function lineValidations(array $shapes, array $candles, string $exchange, string $timeframe, bool $revalidate = false): array
    {
        if (!$candles || !preg_match('/^(\d+)([mhdw])$/i', $timeframe, $matches)) return [];
        $duration = (int) $matches[1] * ['m' => 60, 'h' => 3600, 'd' => 86400, 'w' => 604800][strtolower($matches[2])];
        return app(\App\Services\ThreeTrendLines\TrendLineSnapshots::class)->get($shapes, $candles, $exchange, $timeframe, $duration, $revalidate);
    }

    public function toggleContact(Request $request, int $trendLine): JsonResponse
    {
        $this->assertAllowedUser();
        $selected = $this->selectedStrategy($request);
        $validated = $request->validate(['timeframe' => ['required', 'string', 'max:10'], 'time' => ['required', 'integer', 'min:1']]);
        $line = DB::table('strategy_trend_lines')->where('id', $trendLine)->where('user_id', auth()->id())->where('strategy_id', $selected)->where('shape_type', 'trendline')->first();
        abort_unless($line, 404);
        $exchange = $request->user()?->getCurrentExchange();
        $exchangeName = $exchange && $exchange->is_active ? strtolower($exchange->exchange_name) : 'bybit';
        $quality = app(\App\Services\ThreeTrendLines\TrendLineSnapshots::class)->toggle($trendLine, $exchangeName, $validated['timeframe'], (int) $validated['time']);
        return response()->json(['success' => true, 'quality' => $quality]);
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

    private function reconcileZoneBeforeChange(Request $request, object $line): void
    {
        if ($line->shape_type !== 'trade_zone' || !\Illuminate\Support\Facades\Schema::hasTable('chart_simulated_orders')
            || !DB::table('chart_simulated_orders')->where('trend_line_id', $line->id)->where('status', 'open')->exists()) return;
        $warnings = app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($request->user());
        abort_if($warnings, 409, 'Simulated order reconciliation is unavailable.');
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

        $validated = $request->validate(['symbol' => ['required', \Illuminate\Validation\Rule::in(\App\Models\ManagedMarket::activeSymbols())], 'timeframe' => ['sometimes', 'string', 'max:10']]);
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
                'initial_zone_start_time' => $line->initial_zone_start_time === null ? null : (int) $line->initial_zone_start_time,
                'start_price' => (float) $line->start_price,
                'end_time' => (int) $line->end_time,
                'end_price' => (float) $line->end_price,
                'stop_loss_price' => $line->stop_loss_price === null ? null : (float) $line->stop_loss_price,
                'take_profit_price' => $line->take_profit_price === null ? null : (float) $line->take_profit_price,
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
            'timeframe' => ['required_if:shape_type,trade_zone', 'string', 'max:10'],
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

        if ($validated['shape_type'] === 'trade_zone') {
            $chartRequest = Request::create('/', 'GET', ['symbol' => $validated['symbol'], 'timeframe' => $validated['timeframe']]);
            $chartRequest->setUserResolver(fn () => $request->user());
            $chart = app(FuturesController::class)->marketChartData($chartRequest)->getData(true)['data'];
            $candles = $chart['candles'] ?? [];
            $latest = $candles ? end($candles) : null;
            abort_unless(isset($latest['time']), 409, 'Current chart candle is unavailable.');
            abort_if($endTime <= (int) $latest['time'], 422, 'A trade zone must extend beyond the latest candle.');
            $startTime = max($startTime, (int) $latest['time']);
            $validated['start_time'] = $startTime;
            $validated['end_time'] = $endTime;
            $validated['start_price'] = $startPrice;
            $validated['end_price'] = $endPrice;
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
            'initial_zone_start_time' => $validated['shape_type'] === 'trade_zone' ? $startTime : null,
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
        $this->reconcileZoneBeforeChange($request, $line);
        if ($line->shape_type === 'trade_zone' && $validated['shape_type'] === 'trade_zone'
            && (min((int) $validated['start_time'], (int) $validated['end_time']) !== min((int) $line->start_time, (int) $line->end_time)
                || max((int) $validated['start_time'], (int) $validated['end_time']) !== max((int) $line->start_time, (int) $line->end_time))) {
            $frame = $request->validate(['timeframe' => ['required', 'string', 'max:10']])['timeframe'];
            $chartRequest = Request::create('/', 'GET', ['symbol' => $line->symbol, 'timeframe' => $frame]);
            $chartRequest->setUserResolver(fn () => $request->user());
            $candles = app(FuturesController::class)->marketChartData($chartRequest)->getData(true)['data']['candles'] ?? [];
            $latest = $candles ? end($candles) : null;
            abort_unless(isset($latest['time']), 409, 'Current chart candle is unavailable.');
            $earliest = min((int) ($line->initial_zone_start_time ?? min($line->start_time, $line->end_time)), (int) $latest['time']);
            abort_if(min((int) $validated['start_time'], (int) $validated['end_time']) < $earliest, 422, 'Trade zones cannot be moved further into the past.');
        }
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
        $updatedSettings = DB::transaction(function () use ($line, $trendLine, $validated, $startTime, $endTime, $startPrice, $endPrice, $zoneChanged, $zone) {
            if (\Illuminate\Support\Facades\Schema::hasTable('users')) DB::table('users')->where('id', auth()->id())->lockForUpdate()->first();
            $lockedLine = DB::table('strategy_trend_lines')->where('id', $trendLine)->where('user_id', auth()->id())->lockForUpdate()->first();
            abort_unless($lockedLine, 404);
            abort_if((float) $lockedLine->start_price !== (float) $line->start_price || (float) $lockedLine->end_price !== (float) $line->end_price || (int) $lockedLine->start_time !== (int) $line->start_time || (int) $lockedLine->end_time !== (int) $line->end_time, 409, 'Zone geometry changed concurrently.');
            $filled = $line->shape_type === 'trade_zone' && \Illuminate\Support\Facades\Schema::hasTable('chart_simulated_orders') && app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->hasFilledZone($trendLine);
            if ($filled) {
                abort_unless(app(\App\Services\ThreeTrendLines\ChartTradingSessions::class)->enabled(auth()->id()), 409, 'Enable orders before changing an active stop loss.');
                $sameTarget = !array_key_exists('take_profit_price', $validated) || (($validated['take_profit_price'] === null) === ($lockedLine->take_profit_price === null) && ($validated['take_profit_price'] === null || (float) $validated['take_profit_price'] === (float) $lockedLine->take_profit_price));
                abort_if($zoneChanged || !$sameTarget || (bool) ($validated['auto_extend'] ?? $lockedLine->auto_extend) !== (bool) $lockedLine->auto_extend || !isset($validated['stop_loss_price']), 409, 'Only stop loss can be changed for an active simulated order.');
                try {
                    app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->updateStopLoss($trendLine, (float) $validated['stop_loss_price']);
                } catch (\InvalidArgumentException $exception) {
                    abort(422, $exception->getMessage());
                }
            }
            $updatedSettings = null;
            if ($zoneChanged && \Illuminate\Support\Facades\Schema::hasTable('chart_zone_settings')) {
                $settings = DB::table('chart_zone_settings')->where('trend_line_id', $trendLine)->where('user_id', auth()->id())->lockForUpdate()->first();
                if ($settings) {
                    abort_if($validated['shape_type'] !== 'trade_zone', 422, 'Remove zone settings before changing the shape type.');
                    $entries = json_decode($settings->entries, true, 512, JSON_THROW_ON_ERROR);
                    $oldLower = min((float) $lockedLine->start_price, (float) $lockedLine->end_price);
                    $oldUpper = max((float) $lockedLine->start_price, (float) $lockedLine->end_price);
                    $lower = min($startPrice, $endPrice);
                    $upper = max($startPrice, $endPrice);
                    if ($zone !== null) {
                        $limits = new \App\Services\ThreeTrendLines\ZoneEntryLimits();
                        $mode = $limits->mode($lower, $upper, $zone['average_candle_height'] ?? null);
                        $maximum = $limits->maximum($mode);
                        abort_if($maximum === null, 422, 'The new zone height does not permit this number of entries.');
                        if (count($entries) > $maximum) {
                            $entries = $limits->defaults($lower, $upper, $mode, $settings->direction);
                            $oldLower = $lower;
                            $oldUpper = $upper;
                        }
                    }
                    abort_if($oldUpper <= $oldLower, 422, 'Invalid original zone height.');
                    foreach ($entries as &$entry) {
                        abort_if($entry['price'] < $oldLower - 0.00000001 || $entry['price'] > $oldUpper + 0.00000001, 422, 'An entry lies outside the original zone.');
                        $ratio = max(0, min(1, ((float) $entry['price'] - $oldLower) / ($oldUpper - $oldLower)));
                        $entry['price'] = $lower + $ratio * ($upper - $lower);
                    }
                    unset($entry);
                    DB::table('chart_zone_settings')->where('id', $settings->id)->update(['entries' => json_encode($entries, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
                    $updatedSettings = ['risk' => (float) $settings->risk_percent, 'entries' => $entries];
                }
            }
            if (!$filled && $line->shape_type === 'trade_zone' && \Illuminate\Support\Facades\Schema::hasTable('chart_simulated_orders')) {
                $store = app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class);
                $sameTarget = !array_key_exists('take_profit_price', $validated) || (($validated['take_profit_price'] === null) === ($lockedLine->take_profit_price === null) && ($validated['take_profit_price'] === null || (float) $validated['take_profit_price'] === (float) $lockedLine->take_profit_price));
                $stopChanged = isset($validated['stop_loss_price']) && ($lockedLine->stop_loss_price === null || (float) $validated['stop_loss_price'] !== (float) $lockedLine->stop_loss_price);
                $orderExists = DB::table('chart_simulated_orders')->where('trend_line_id', $trendLine)->where('status', 'open')->exists();
                if (!$zoneChanged && $sameTarget && (bool) ($validated['auto_extend'] ?? $lockedLine->auto_extend) === (bool) $lockedLine->auto_extend && $stopChanged && $orderExists) {
                    try {
                        $store->updateStopLoss($trendLine, (float) $validated['stop_loss_price']);
                    } catch (\InvalidArgumentException $exception) {
                        abort(422, $exception->getMessage());
                    }
                } else {
                    $store->discardPendingZone($trendLine);
                }
            }
            DB::table('strategy_trend_lines')->where('id', $trendLine)->update([
            'shape_type' => $validated['shape_type'],
            'auto_extend' => $validated['auto_extend'] ?? (bool) $line->auto_extend,
            'stop_loss_price' => array_key_exists('stop_loss_price', $validated) ? $validated['stop_loss_price'] : $line->stop_loss_price,
            'take_profit_price' => array_key_exists('take_profit_price', $validated) ? $validated['take_profit_price'] : $line->take_profit_price,
            'start_time' => $startTime,
            'initial_zone_start_time' => $line->shape_type !== 'trade_zone' && $validated['shape_type'] === 'trade_zone' ? $startTime : $lockedLine->initial_zone_start_time,
            'start_price' => $startPrice,
            'end_time' => $endTime,
            'end_price' => $endPrice,
            'manual_entry_one' => $zoneChanged ? null : $line->manual_entry_one,
            'manual_entry_two' => $zoneChanged ? null : $line->manual_entry_two,
            'updated_at' => now(),
            ]);
            return $updatedSettings;
        });

        if ($line->shape_type === 'trendline' && ($startTime !== (int) $line->start_time || $endTime !== (int) $line->end_time || $startPrice !== (float) $line->start_price || $endPrice !== (float) $line->end_price || $validated['shape_type'] !== 'trendline')) {
            DB::table('chart_trend_line_validations')->where('trend_line_id', $trendLine)->delete();
        }

        return response()->json(['success' => true, 'zone_settings' => $updatedSettings]);
    }

    public function zoneSettings(Request $request): JsonResponse
    {
        $this->assertAllowedUser();
        $selected = $this->selectedStrategy($request);
        $validated = $request->validate(['symbol' => ['required', 'string', 'max:40']]);
        $rows = DB::table('chart_zone_settings as settings')
            ->join('strategy_trend_lines as lines', 'lines.id', '=', 'settings.trend_line_id')
            ->where('settings.user_id', auth()->id())->where('lines.user_id', auth()->id())
            ->where('lines.strategy_id', $selected)->where('lines.symbol', $validated['symbol'])
            ->get(['settings.trend_line_id', 'settings.risk_percent', 'settings.entries']);
        return response()->json(['settings' => $rows->map(static fn ($row) => [
            'id' => (int) $row->trend_line_id, 'risk' => (float) $row->risk_percent,
            'entries' => json_decode($row->entries, true, 512, JSON_THROW_ON_ERROR),
        ])->values()]);
    }

    public function saveZoneSettings(Request $request, int $trendLine): JsonResponse
    {
        $this->assertAllowedUser();
        $selected = $this->selectedStrategy($request);
        $validated = $request->validate([
            'timeframe' => ['required', 'string', 'max:10'],
            'risk' => ['required', 'numeric', 'min:0.1', 'max:30'],
            'entries' => ['required', 'array', 'min:1', 'max:100'],
            'entries.*.price' => ['required', 'numeric', 'gt:0'],
            'entries.*.volume' => ['required', 'numeric', 'gt:0', 'max:100'],
        ]);
        $line = DB::table('strategy_trend_lines')->where('id', $trendLine)->where('user_id', auth()->id())->where('strategy_id', $selected)->where('shape_type', 'trade_zone')->first();
        abort_unless($line, 404);
        $this->reconcileZoneBeforeChange($request, $line);
        $zone = $this->assertZoneChangeAllowed($request, $line, false);
        abort_if(($zone['max_entries'] ?? null) === null || count($validated['entries']) > $zone['max_entries'], 422, 'Too many entries for this zone height.');
        $direction = $zone['direction'] ?? $zone['preview_direction'] ?? null;
        $exchange = $request->user()->getCurrentExchange();
        $name = $exchange && $exchange->is_active ? strtolower($exchange->exchange_name) : 'bybit';
        $defaultRisk = \App\Models\UserAccountSetting::getDefaultRisk($request->user()->id, (bool) ($exchange->is_demo_active ?? false));
        try {
            $settings = app(\App\Services\ThreeTrendLines\ZoneSettingsStore::class)->save(
                $request->user()->id, $trendLine, $selected, (string) $direction, $name,
                $defaultRisk === null ? null : (float) $defaultRisk, (float) $validated['risk'], $validated['entries'],
                $zone['average_candle_height'] ?? null, true
            );
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        return response()->json(['success' => true, 'settings' => $settings]);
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
        $marketPrice = null;
        if ($line->shape_type === 'trade_zone' && \Illuminate\Support\Facades\Schema::hasTable('chart_simulated_orders')
            && DB::table('chart_simulated_orders')->where('trend_line_id', $trendLine)->where('status', 'open')->exists()) {
            $warnings = app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($request->user());
            abort_if($warnings, 409, 'Simulated order reconciliation is unavailable.');
            $order = DB::table('chart_simulated_orders')->where('trend_line_id', $trendLine)->where('status', 'open')->first();
            if ($order && app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->hasFilledZone($trendLine)) {
                if (!$request->boolean('close_position')) return response()->json(['confirmation_required' => true, 'message' => 'The active position will be closed at market price.'], 409);
                $state = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
                $chartRequest = Request::create('/', 'GET', ['symbol' => $line->symbol, 'timeframe' => $state['timeframe']]);
                $chartRequest->setUserResolver(fn () => $request->user());
                $chart = app(FuturesController::class)->marketChartData($chartRequest)->getData(true)['data'];
                $candles = $chart['candles'] ?? [];
                $latest = $candles ? end($candles) : null;
                abort_unless($latest && ($chart['exchange'] ?? null) === ($state['exchange'] ?? null) && ($chart['timeframe'] ?? null) === $state['timeframe'], 409, 'Current market price is unavailable.');
                $marketPrice = (float) $latest['close'];
            }
        }
        DB::transaction(function () use ($trendLine, $selected, $marketPrice, $request) {
            if (\Illuminate\Support\Facades\Schema::hasTable('users')) DB::table('users')->where('id', auth()->id())->lockForUpdate()->first();
            $lockedLine = DB::table('strategy_trend_lines')->where('id', $trendLine)->where('user_id', auth()->id())->where('strategy_id', $selected)->lockForUpdate()->first();
            abort_unless($lockedLine, 404);
            if ($lockedLine->shape_type === 'trade_zone' && \Illuminate\Support\Facades\Schema::hasTable('chart_simulated_orders')) {
                $order = DB::table('chart_simulated_orders')->where('trend_line_id', $trendLine)->where('status', 'open')->first();
                if ($order) {
                    $store = app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class);
                    if ($store->hasFilledZone($trendLine)) {
                        abort_unless($request->boolean('close_position') && $marketPrice !== null, 409, 'Active position requires confirmation.');
                        $store->close(auth()->id(), $order->id, $marketPrice);
                    } else {
                        $store->discardPendingZone($trendLine);
                    }
                }
            }
            DB::table('chart_zone_settings')->where('trend_line_id', $trendLine)->where('user_id', auth()->id())->delete();
            DB::table('strategy_trend_lines')->where('id', $trendLine)->delete();
            DB::table('chart_trend_line_validations')->where('trend_line_id', $trendLine)->delete();
        });

        return response()->json(['success' => true]);
    }
}
