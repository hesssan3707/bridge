<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ThreeTrendLineController extends Controller
{
    public function orderScore(Request $request, \App\Services\ThreeTrendLines\ChartAnalysis $analysis): JsonResponse
    {
        $this->assertAllowedUser();
        $input = $request->validate([
            'symbol' => ['required', \Illuminate\Validation\Rule::in(\App\Models\ManagedMarket::activeSymbols())],
            'timeframe' => ['required', 'string', 'max:10'],
            'strategy' => ['required', 'integer', \Illuminate\Validation\Rule::in($analysis->available())],
            'side' => ['required', 'in:buy,sell'],
            'entry' => ['required', 'numeric', 'gt:0'],
            'stop_loss' => ['required', 'numeric', 'gt:0'],
            'take_profit' => ['required', 'numeric', 'gt:0'],
            'start_time' => ['sometimes', 'integer', 'min:1'],
            'order_id' => ['sometimes', 'integer', 'min:1'],
            'score_revision' => ['required_with:order_id', 'integer', 'min:0'],
        ]);
        $storedState = null;
        if (isset($input['order_id'])) {
            $order = DB::table('chart_simulated_orders as orders')->join('chart_simulated_accounts as accounts', 'accounts.id', '=', 'orders.account_id')
                ->where('orders.id', $input['order_id'])->where('accounts.user_id', $request->user()->id)->where('orders.status', 'open')->select('orders.*')->first();
            abort_unless($order, 404);
            $storedState = json_decode($order->state, true, 512, JSON_THROW_ON_ERROR);
            abort_unless(!empty($storedState['independent']), 404);
        }
        $chartRequest = Request::create('/', 'GET', ['symbol' => $input['symbol'], 'timeframe' => $input['timeframe']]);
        $chartRequest->setUserResolver(fn () => $request->user());
        $chart = app(FuturesController::class)->marketChartData($chartRequest)->getData(true)['data'];
        abort_unless(($chart['timeframe'] ?? null) === $input['timeframe'] && !empty($chart['candles']) && isset($chart['exchange'], $chart['fees']['maker'], $chart['fees']['taker']), 409, 'Current market data or fees are unavailable.');
        if ($storedState !== null) abort_unless($chart['exchange'] === $storedState['exchange'], 409, 'Original exchange is unavailable.');
        if ($storedState !== null) $input['start_time'] = (int) $storedState['start_time'];
        $analysisRequest = Request::create('/', 'GET', ['symbol' => $input['symbol'], 'timeframe' => $input['timeframe'], 'strategy' => $input['strategy']]);
        $analysisRequest->setUserResolver(fn () => $request->user());
        $result = $this->analysis($analysisRequest, $analysis)->getData(true)['data'];
        $now = now()->utc();
        $news = DB::table('economic_news')->whereBetween('event_at', [$now->copy()->subMinutes(30), $now->copy()->addMinutes(30)])
            ->get(['event', 'impact', 'event_at'])->map(static fn ($event) => (array) $event)->all();
        try {
            $details = app(\App\Services\ThreeTrendLines\OrderScore::class)->evaluate(
                $input, $result['strategies'][0]['order_trade_zones'] ?? [], $result['strategies'][0]['trend_line_zones'] ?? [],
                $news, $now->timestamp, $storedState === null || ($storedState['entries'][0]['status'] ?? null) === 'pending' ? $chart['fees'] : ['maker' => $storedState['maker_fee'], 'taker' => $storedState['taker_fee']]
            );
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        $updatedState = null;
        if ($storedState !== null) {
            try {
                $updatedState = app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->refreshIndependentScore(
                    $request->user()->id, (int) $input['order_id'], (int) $input['score_revision'], $input + ['exchange' => $chart['exchange'], 'fees' => $chart['fees']], $details
                );
            } catch (\InvalidArgumentException $exception) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }
        }
        $latestCandle = end($chart['candles']);
        return response()->json(['data' => $details, 'exchange' => $chart['exchange'], 'order_state' => $updatedState, 'candle_time' => (int) ($latestCandle['time'] ?? 0)])->header('Cache-Control', 'no-store');
    }

    public function createIndependentOrder(Request $request, \App\Services\ThreeTrendLines\ChartAnalysis $analysis): JsonResponse
    {
        $this->assertAllowedUser();
        $input = $request->validate([
            'start_time' => ['required', 'integer', 'min:1'], 'end_time' => ['required', 'integer', 'gt:start_time'],
            'risk' => ['required', 'numeric', 'min:0.1'],
        ]);
        $scoreResponse = $this->orderScore($request, $analysis);
        if ($scoreResponse->getStatusCode() !== 200) return $scoreResponse;
        $details = $scoreResponse->getData(true)['data'];
        $chartRequest = Request::create('/', 'GET', ['symbol' => $request->input('symbol'), 'timeframe' => $request->input('timeframe')]);
        $chartRequest->setUserResolver(fn () => $request->user());
        $chart = app(FuturesController::class)->marketChartData($chartRequest)->getData(true)['data'];
        $candles = $chart['candles'] ?? [];
        $latest = $candles ? end($candles) : null;
        abort_unless($latest && ($chart['timeframe'] ?? null) === $request->input('timeframe') && isset($chart['exchange'], $chart['fees']['maker'], $chart['fees']['taker'], $latest['close'], $latest['time']), 409, 'Current market data is unavailable.');
        abort_unless($chart['exchange'] === ($scoreResponse->getData(true)['exchange'] ?? null), 409, 'Exchange changed during order scoring.');
        abort_unless((int) ($scoreResponse->getData(true)['candle_time'] ?? 0) === (int) $latest['time'], 409, 'The current candle changed during order scoring. Please retry.');
        abort_if((int) $input['end_time'] <= (int) $latest['time'], 422, 'An order must extend beyond the latest candle.');
        abort_if((int) $input['start_time'] < (int) $latest['time'], 422, 'An order cannot be drawn in candle history.');
        $exchange = $request->user()->getCurrentExchange();
        $defaultRisk = \App\Models\UserAccountSetting::getDefaultRisk($request->user()->id, (bool) ($exchange->is_demo_active ?? false));
        try {
            $order = app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->createIndependent(
                $request->user()->id, $request->input('symbol'), $request->input('side'), (float) $input['risk'], $defaultRisk === null ? null : (float) $defaultRisk,
                (float) $latest['close'], (float) $request->input('entry'), (float) $request->input('stop_loss'), (float) $request->input('take_profit'),
                (int) $input['start_time'], (int) $input['end_time'], $request->input('timeframe'), $chart['exchange'], intdiv(now()->timestamp, 60) * 60,
                (float) $chart['fees']['maker'], (float) $chart['fees']['taker'], $details, (int) $request->input('strategy')
            );
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        return response()->json(['data' => $order], 201);
    }

    public function updateIndependentOrder(Request $request, int $order, \App\Services\ThreeTrendLines\ChartAnalysis $analysis): JsonResponse
    {
        $this->assertAllowedUser();
        $input = $request->validate(['start_time' => ['required', 'integer', 'min:1'], 'end_time' => ['required', 'integer', 'gt:start_time'], 'side' => ['required', 'in:buy,sell']]);
        $row = DB::table('chart_simulated_orders as orders')->join('chart_simulated_accounts as accounts', 'accounts.id', '=', 'orders.account_id')
            ->where('orders.id', $order)->where('accounts.user_id', $request->user()->id)->select('orders.*')->first();
        abort_unless($row, 404);
        $state = json_decode($row->state, true, 512, JSON_THROW_ON_ERROR);
        abort_unless(!empty($state['independent']) && $row->status === 'open', 404);
        $scoreRequest = Request::create('/', 'POST', [
            'symbol' => $row->symbol, 'timeframe' => $state['timeframe'], 'strategy' => $state['strategy'] ?? 1, 'side' => $input['side'],
            'entry' => $request->input('entry'), 'stop_loss' => $request->input('stop_loss'), 'take_profit' => $request->input('take_profit'), 'start_time' => $input['start_time'],
        ]);
        $scoreRequest->setUserResolver(fn () => $request->user());
        $scoreResponse = $this->orderScore($scoreRequest, $analysis);
        if ($scoreResponse->getStatusCode() !== 200) return $scoreResponse;
        abort_unless(($scoreResponse->getData(true)['exchange'] ?? null) === $state['exchange'], 409, 'Original exchange is unavailable.');
        try {
            $updated = app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->updateIndependent(
                $request->user()->id, $order, (float) $request->input('entry'), (float) $request->input('stop_loss'), (float) $request->input('take_profit'),
                (int) $input['start_time'], (int) $input['end_time'], $scoreResponse->getData(true)['data'], $input['side'],
                $scoreResponse->getData(true)['candle_time'] ?? null
            );
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        return response()->json(['data' => $updated]);
    }

    public function deleteIndependentOrder(Request $request, int $order): JsonResponse
    {
        $this->assertAllowedUser();
        $row = DB::table('chart_simulated_orders as orders')->join('chart_simulated_accounts as accounts', 'accounts.id', '=', 'orders.account_id')
            ->where('orders.id', $order)->where('accounts.user_id', $request->user()->id)->select('orders.*')->first();
        abort_unless($row, 404);
        $state = json_decode($row->state, true, 512, JSON_THROW_ON_ERROR);
        abort_unless(!empty($state['independent']) && $row->status === 'open', 404);
        $marketPrice = null;
        if (app(\App\Services\ThreeTrendLines\SimulatedZoneOrders::class)->openQuantity($state) > 0) {
            $chartRequest = Request::create('/', 'GET', ['symbol' => $row->symbol, 'timeframe' => $state['timeframe']]);
            $chartRequest->setUserResolver(fn () => $request->user());
            $chart = app(FuturesController::class)->marketChartData($chartRequest)->getData(true)['data'];
            $candles = $chart['candles'] ?? [];
            $latest = $candles ? end($candles) : null;
            abort_unless($latest && ($chart['exchange'] ?? null) === $state['exchange'] && ($chart['timeframe'] ?? null) === $state['timeframe'] && (float) ($latest['close'] ?? 0) > 0, 409, 'Current market price is unavailable.');
            $marketPrice = (float) $latest['close'];
        }
        DB::transaction(function () use ($order, $request, $marketPrice) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            $locked = DB::table('chart_simulated_orders as orders')->join('chart_simulated_accounts as accounts', 'accounts.id', '=', 'orders.account_id')
                ->where('orders.id', $order)->where('accounts.user_id', $request->user()->id)->select('orders.*')->lockForUpdate()->first();
            abort_unless($locked, 404);
            $current = json_decode($locked->state, true, 512, JSON_THROW_ON_ERROR);
            abort_unless(!empty($current['independent']) && $locked->status === 'open', 404);
            if ($locked->status === 'open' && app(\App\Services\ThreeTrendLines\SimulatedZoneOrders::class)->openQuantity($current) > 0) {
                abort_unless($marketPrice !== null, 409, 'Current market price is unavailable.');
                app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->close($request->user()->id, $order, $marketPrice);
            } else {
                $current['status'] = 'cancelled';
                foreach ($current['entries'] as &$entry) {
                    if (($entry['status'] ?? null) === 'pending') $entry['status'] = 'cancelled';
                }
                unset($entry);
                DB::table('chart_simulated_orders')->where('id', $order)->update(['status' => 'cancelled', 'state' => json_encode($current, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            }
        });
        return response()->json(['success' => true]);
    }

    public function simulatedOrders(Request $request): JsonResponse
    {
        $this->assertAllowedUser();
        return response()->json(app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->snapshot($request->user()->id));
    }

    public function ignoreSimulatedOrderGap(Request $request, int $order): JsonResponse
    {
        $this->assertAllowedUser();
        $validated = $request->validate(['time' => ['required', 'integer', 'min:1']]);
        app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->ignoreGap($request->user()->id, $order, $validated['time']);
        return response()->json(app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->snapshot($request->user()->id));
    }

    public function resumeWrongSideOrder(Request $request, int $order): JsonResponse
    {
        $this->assertAllowedUser();
        $validated = $request->validate(['time' => ['required', 'integer', 'min:1']]);
        app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->resumeWrongSide($request->user()->id, $order, $validated['time']);
        return response()->json(app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->snapshot($request->user()->id));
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
        $warnings = app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($request->user());
        return response()->json(app(\App\Services\ThreeTrendLines\SimulatedOrderStore::class)->snapshot($request->user()->id) + ['warnings' => $warnings]);
    }

    public function analysis(Request $request, \App\Services\ThreeTrendLines\ChartAnalysis $analysis): JsonResponse
    {
        $this->assertAllowedUser();
        $validated = $request->validate([
            'symbol' => ['required', \Illuminate\Validation\Rule::in(\App\Models\ManagedMarket::activeSymbols())],
            'timeframe' => ['required', 'string', 'max:10'],
            'strategy' => ['sometimes', 'integer', \Illuminate\Validation\Rule::in($analysis->available())],
            'revalidate_lines' => ['sometimes', 'boolean'],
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
            ->get(['id', 'shape_type', 'start_time', 'start_price', 'end_time', 'end_price', 'auto_extend'])
            ->map(static fn ($shape) => (array) $shape)->all();

        if (!$request->attributes->has('chart_monitor_exchange') && $shapes && !empty($chart['exchange']) && !empty($chart['timeframe']) && \Illuminate\Support\Facades\Schema::hasTable('chart_shape_monitoring_contexts')) {
            DB::table('chart_shape_monitoring_contexts')->updateOrInsert(
                ['user_id' => $request->user()->id, 'symbol' => $validated['symbol'], 'strategy' => $selected,
                    'exchange' => $chart['exchange'], 'timeframe' => $chart['timeframe']],
                ['updated_at' => now()]
            );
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
            if ($request->attributes->has('chart_monitor_exchange')) $historyRequest->attributes->set('chart_monitor_exchange', $request->attributes->get('chart_monitor_exchange'));
            $history = $chartController->marketChartData($historyRequest)->getData(true)['data'];
            if (empty($history['candles'])) {
                break;
            }
            $candles = array_merge($history['candles'], $candles);
            $chart['has_more'] = $history['has_more'] ?? false;
        }

        $deletedIds = [];
        $currentLineValidations = $selected === 1 ? $this->lineValidations($shapes, $candles, $chart['exchange'], $chart['timeframe'], $revalidateLines) : [];
        if ($selected === 1) {
            $deletedIds = app(\App\Services\ThreeTrendLines\TrendZoneBreakCleanup::class)->run(
                $request->user()->id, $validated['symbol'], $selected, $chart['exchange'], $chart['timeframe']
            );
            if ($deletedIds) {
                $shapes = array_values(array_filter($shapes, static fn ($shape) => !in_array($shape['id'], $deletedIds, true)));
                foreach ($deletedIds as $id) unset($currentLineValidations[$id]);
            }
        }

        $formations = [];
        if ($selected === 1) {
            $rows = DB::table('chart_trend_zone_formations')->whereIn('third_line_id', array_column($shapes, 'id'))
                ->where('exchange', $chart['exchange'])->where('timeframe', $chart['timeframe'])->where('active', true)->get();
            foreach ($rows as $row) {
                $key = $row->direction . ':' . $row->first_line_id . ':' . $row->second_line_id . ':' . $row->third_line_id;
                $formations[$key] = (int) $row->formed_at;
            }
        }

        $analysisContext = [
                'symbol' => $validated['symbol'],
                'exchange' => $chart['exchange'],
                'timeframe' => $chart['timeframe'],
                'candles' => $candles,
                'shapes' => $shapes,
                'line_validations' => $currentLineValidations,
                'trend_zone_formations' => $formations,
            ];
        $result = $analysis->analyze($analysisContext, $selected);
        $result['deleted_trend_line_ids'] = $deletedIds;
        if ($selected === 1) {
            foreach ($result['strategies'][0]['trend_line_zones'] ?? [] as $zone) {
                $identity = [
                    'first_line_id' => $zone['first_line_id'], 'second_line_id' => $zone['second_line_id'],
                    'third_line_id' => $zone['third_line_id'], 'exchange' => $chart['exchange'],
                    'timeframe' => $chart['timeframe'], 'direction' => $zone['direction'],
                ];
                if ($zone['expired']) DB::table('chart_trend_zone_formations')->where($identity)->update(['active' => false]);
                else DB::table('chart_trend_zone_formations')->insertOrIgnore($identity + ['formed_at' => now()->timestamp]);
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
                'drawing_updated_at' => $line->updated_at ? \Carbon\Carbon::parse($line->updated_at)->valueOf() : 0,
                'auto_extend' => (bool) $line->auto_extend,
                'start_time' => (int) $line->start_time,
                'initial_zone_start_time' => $line->initial_zone_start_time === null ? null : (int) $line->initial_zone_start_time,
                'start_price' => (float) $line->start_price,
                'end_time' => (int) $line->end_time,
                'end_price' => (float) $line->end_price,
            ])->values(),
        ]);
    }

    private function assertValidZoneNesting(array $shape, string $symbol, int $strategy, ?int $excludeId = null): void
    {
        if ($shape['shape_type'] !== 'trade_zone') return;
        $query = DB::table('strategy_trend_lines')->where('user_id', auth()->id())->where('symbol', $symbol)
            ->where('strategy_id', $strategy)->where('shape_type', 'trade_zone');
        if ($excludeId !== null) $query->where('id', '!=', $excludeId);
        $zones = $query->lockForUpdate()->get(['start_time', 'end_time', 'start_price', 'end_price', 'auto_extend'])->all();
        abort_unless(app(\App\Services\ThreeTrendLines\TradeZoneNesting::class)->valid($shape, $zones), 422,
            'Trade zones may be nested only one level and must not partially overlap.');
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

        $id = DB::transaction(function () use ($validated, $selected, $startTime, $endTime, $startPrice, $endPrice) {
            if (\Illuminate\Support\Facades\Schema::hasTable('users')) DB::table('users')->where('id', auth()->id())->lockForUpdate()->first();
            $this->assertValidZoneNesting($validated + ['auto_extend' => true], $validated['symbol'], $selected);
            return DB::table('strategy_trend_lines')->insertGetId([
            'user_id' => auth()->id(),
            'strategy_id' => $selected,
            'symbol' => $validated['symbol'],
            'timeframe' => 'all',
            'shape_type' => $validated['shape_type'],
            'auto_extend' => $validated['auto_extend'] ?? true,
            'start_time' => $startTime,
            'initial_zone_start_time' => $validated['shape_type'] === 'trade_zone' ? $startTime : null,
            'start_price' => $startPrice,
            'end_time' => $endTime,
            'end_price' => $endPrice,
            'created_at' => now(),
            'updated_at' => now(),
            ]);
        });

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
        $startTime = (int) $validated['start_time'];
        $endTime = (int) $validated['end_time'];
        $startPrice = (float) $validated['start_price'];
        $endPrice = (float) $validated['end_price'];
        if ($startTime > $endTime) {
            [$startTime, $endTime] = [$endTime, $startTime];
            [$startPrice, $endPrice] = [$endPrice, $startPrice];
        }

        DB::transaction(function () use ($line, $trendLine, $validated, $startTime, $endTime, $startPrice, $endPrice) {
            if (\Illuminate\Support\Facades\Schema::hasTable('users')) DB::table('users')->where('id', auth()->id())->lockForUpdate()->first();
            $lockedLine = DB::table('strategy_trend_lines')->where('id', $trendLine)->where('user_id', auth()->id())->lockForUpdate()->first();
            abort_unless($lockedLine, 404);
            $this->assertValidZoneNesting($validated + ['auto_extend' => (bool) $lockedLine->auto_extend], $line->symbol, (int) $line->strategy_id, $trendLine);
            abort_if((float) $lockedLine->start_price !== (float) $line->start_price || (float) $lockedLine->end_price !== (float) $line->end_price || (int) $lockedLine->start_time !== (int) $line->start_time || (int) $lockedLine->end_time !== (int) $line->end_time, 409, 'Zone geometry changed concurrently.');
            DB::table('strategy_trend_lines')->where('id', $trendLine)->update([
            'shape_type' => $validated['shape_type'],
            'auto_extend' => $validated['auto_extend'] ?? (bool) $line->auto_extend,
            'start_time' => $startTime,
            'initial_zone_start_time' => $line->shape_type !== 'trade_zone' && $validated['shape_type'] === 'trade_zone' ? $startTime : $lockedLine->initial_zone_start_time,
            'start_price' => $startPrice,
            'end_time' => $endTime,
            'end_price' => $endPrice,
            'updated_at' => now(),
            ]);
        });

        if ($line->shape_type === 'trendline' && ($startTime !== (int) $line->start_time || $endTime !== (int) $line->end_time || $startPrice !== (float) $line->start_price || $endPrice !== (float) $line->end_price || $validated['shape_type'] !== 'trendline')) {
            DB::table('chart_trend_line_validations')->where('trend_line_id', $trendLine)->delete();
        }

        return response()->json(['success' => true]);
    }

    public function destroy(Request $request, int $trendLine): JsonResponse
    {
        $this->assertAllowedUser();
        $selected = $this->selectedStrategy($request);
        $line = DB::table('strategy_trend_lines')->where('id', $trendLine)->where('user_id', auth()->id())->where('strategy_id', $selected)->first();
        abort_unless($line, 404);
        DB::transaction(function () use ($trendLine, $selected) {
            if (\Illuminate\Support\Facades\Schema::hasTable('users')) DB::table('users')->where('id', auth()->id())->lockForUpdate()->first();
            $lockedLine = DB::table('strategy_trend_lines')->where('id', $trendLine)->where('user_id', auth()->id())->where('strategy_id', $selected)->lockForUpdate()->first();
            abort_unless($lockedLine, 404);
            DB::table('strategy_trend_lines')->where('id', $trendLine)->delete();
            DB::table('chart_trend_line_validations')->where('trend_line_id', $trendLine)->delete();
        });

        return response()->json(['success' => true]);
    }
}
