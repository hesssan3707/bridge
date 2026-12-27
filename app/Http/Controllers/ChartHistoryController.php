<?php

namespace App\Http\Controllers;

use App\Models\ManagedMarket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ChartHistoryController extends Controller
{
    private function authorizeChart(Request $request): void
    {
        abort_unless(strtolower((string) $request->user()->email) === 'hesssan3506@gmail.com', 403);
    }

    public function index(Request $request)
    {
        $this->authorizeChart($request);
        return view('strategies.three-trend-lines', ['markets' => ManagedMarket::activeSymbols(), 'historyMode' => true]);
    }

    public function sessions(Request $request)
    {
        $this->authorizeChart($request);
        return response()->json(DB::table('chart_history_sessions')->where('user_id', $request->user()->id)
            ->orderByDesc('updated_at')->get(['id', 'name', 'symbol', 'exchange', 'timeframe', 'updated_at']));
    }

    private function snapshot(Request $request, array $input): array
    {
        $chart = app(FuturesController::class);
        $candles = [];
        $before = null;
        $exchange = null;
        do {
            $params = ['symbol' => $input['symbol'], 'timeframe' => $input['timeframe']];
            if ($before !== null) $params['before'] = $before;
            $page = Request::create('/', 'GET', $params);
            $page->setUserResolver(fn () => $request->user());
            if ($exchange !== null) $page->attributes->set('chart_monitor_exchange', $exchange);
            $data = $chart->marketChartData($page)->getData(true)['data'];
            if ($before === null && empty($data['candles'])) return ['candles' => [], 'news' => [], 'exchange' => $data['exchange'] ?? '', 'timeframe' => $data['timeframe'] ?? null, 'timeframes' => $data['timeframes'] ?? []];
            if ($before === null && !empty($data['timeframe'])) $input['timeframe'] = $data['timeframe'];
            $exchange = $data['exchange'];
            $batch = $data['candles'];
            if (!$batch) break;
            $nextBefore = (int) $batch[0]['time'];
            if ($before !== null && $nextBefore >= $before) break;
            $candles = array_merge($batch, $candles);
            $before = $nextBefore;
        } while (!empty($data['has_more']));
        if ($candles && \Illuminate\Support\Facades\Schema::hasTable('archived_prices')) {
            $timezone = in_array($exchange, ['bybit', 'weex', 'lighter', 'aster'], true) ? 'UTC' : config('app.timezone');
            $archive = DB::table('archived_prices')->where('exchange', $exchange)->where('market', $input['symbol'])
                ->where('timeframe', $input['timeframe'])
                ->whereNotNull('open')->whereNotNull('high')->whereNotNull('low')
                ->where('open', '>', 0)->where('low', '>', 0)->where('price', '>', 0)
                ->whereColumn('high', '>=', 'open')->whereColumn('high', '>=', 'low')->whereColumn('high', '>=', 'price')
                ->whereColumn('low', '<=', 'open')->whereColumn('low', '<=', 'price');
            $ids = (clone $archive)->selectRaw('MAX(id) AS id')->groupBy('timestamp');
            $older = DB::table('archived_prices')->whereIn('id', $ids)->orderBy('timestamp')->get();
            $older = $older->map(static fn ($candle) => [
                'time' => \Carbon\Carbon::parse($candle->timestamp, $timezone)->timestamp,
                'open' => (float) $candle->open, 'high' => (float) $candle->high,
                'low' => (float) $candle->low, 'close' => (float) $candle->price,
            ])->all();
            $byTime = [];
            foreach (array_merge($older, $candles) as $candle) $byTime[$candle['time']] = $candle;
            ksort($byTime, SORT_NUMERIC);
            $candles = array_values($byTime);
        }
        $news = DB::table('economic_news')->where('country', 'US')->whereIn('impact', ['Medium', 'High', 'medium', 'high'])
            ->whereBetween('event_at', [gmdate('Y-m-d H:i:s', $candles[0]['time']), gmdate('Y-m-d H:i:s', end($candles)['time'] + 604800)])
            ->orderBy('event_at')->get(['event', 'impact', 'estimate', 'previous', 'event_at']);
        return ['candles' => $candles, 'news' => $news, 'exchange' => $exchange, 'timeframe' => $input['timeframe'], 'timeframes' => $data['timeframes'] ?? [$input['timeframe']]];
    }

    public function data(Request $request)
    {
        $this->authorizeChart($request);
        $input = $request->validate(['symbol' => ['required', Rule::in(ManagedMarket::activeSymbols())], 'timeframe' => ['nullable', 'string', 'max:10', 'regex:/^\d+[mhdw]$/i']]);
        return response()->json($this->snapshot($request, $input + ['timeframe' => '5m']));
    }

    public function store(Request $request)
    {
        $this->authorizeChart($request);
        abort_if(DB::table('chart_history_sessions')->where('user_id', $request->user()->id)->count() >= 3, 422, 'حداکثر سه سشن مجاز است.');
        $input = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'symbol' => ['required', Rule::in(ManagedMarket::activeSymbols())],
            'timeframe' => ['required', 'string', 'max:10', 'regex:/^\d+[mhdw]$/i'],
            'snapshot' => ['sometimes', 'array'],
            'snapshot.exchange' => ['required_with:snapshot', 'string', 'max:40'],
            'snapshot.candles' => ['required_with:snapshot', 'array', 'min:1'],
            'snapshot.news' => ['present_with:snapshot', 'array'],
        ]);
        $snapshot = isset($input['snapshot'])
            ? $input['snapshot'] + ['timeframe' => $input['timeframe']]
            : $this->snapshot($request, $input);
        $candles = $snapshot['candles']; $exchange = $snapshot['exchange']; $news = $snapshot['news'];
        abort_if(!$candles || $snapshot['timeframe'] !== $input['timeframe'], 422, 'کندلی برای این بازار و تایم‌فریم وجود ندارد.');
        $lastTime = 0;
        foreach ($candles as $candle) {
            abort_unless(is_array($candle) && isset($candle['time'], $candle['open'], $candle['high'], $candle['low'], $candle['close'])
                && is_numeric($candle['time']) && (int) $candle['time'] > $lastTime
                && is_numeric($candle['open']) && is_numeric($candle['high']) && is_numeric($candle['low']) && is_numeric($candle['close']), 422, 'داده کندل نامعتبر است.');
            $lastTime = (int) $candle['time'];
        }
        $id = DB::transaction(function () use ($request, $input, $exchange, $candles, $news) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            abort_if(DB::table('chart_history_sessions')->where('user_id', $request->user()->id)->count() >= 3, 422, 'حداکثر سه سشن مجاز است.');
            return DB::table('chart_history_sessions')->insertGetId([
                'user_id' => $request->user()->id, 'name' => $input['name'], 'symbol' => $input['symbol'],
                'exchange' => $exchange, 'timeframe' => $input['timeframe'], 'candles' => json_encode($candles),
                'news' => json_encode($news), 'state' => json_encode(['position' => count($candles) - 1, 'speed' => 1, 'shapes' => []]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        return response()->json(['id' => $id], 201);
    }

    private function session(Request $request, int $session)
    {
        $this->authorizeChart($request);
        return DB::table('chart_history_sessions')->where('user_id', $request->user()->id)->where('id', $session)->first() ?? abort(404);
    }

    public function show(Request $request, int $session)
    {
        $record = $this->session($request, $session);
        foreach (['candles', 'news', 'state'] as $field) $record->$field = json_decode($record->$field, true);
        return response()->json($record);
    }

    public function update(Request $request, int $session)
    {
        $record = $this->session($request, $session);
        $input = $request->validate([
            'state' => ['required', 'array'], 'state.position' => ['required', 'integer', 'min:0'],
            'state.speed' => ['required', 'integer', 'between:1,4'], 'state.shapes' => ['required', 'array', 'max:1000'],
            'state.shapes.*.type' => ['required', Rule::in(['trendline', 'dashed_line', 'trade_zone'])],
            'state.shapes.*.start.time' => ['required', 'numeric'], 'state.shapes.*.start.price' => ['required', 'numeric'],
            'state.shapes.*.end.time' => ['required', 'numeric'], 'state.shapes.*.end.price' => ['required', 'numeric'],
            'state.range' => ['nullable', 'array'], 'state.range.from' => ['required_with:state.range', 'numeric'],
            'state.range.to' => ['required_with:state.range', 'numeric'],
        ]);
        abort_if($input['state']['position'] >= count(json_decode($record->candles, true)), 422);
        DB::table('chart_history_sessions')->where('id', $session)->where('user_id', $request->user()->id)
            ->update(['state' => json_encode($input['state']), 'updated_at' => now()]);
        return response()->json(['success' => true]);
    }

    public function destroy(Request $request, int $session)
    {
        $this->session($request, $session);
        DB::table('chart_history_sessions')->where('user_id', $request->user()->id)->where('id', $session)->delete();
        return response()->json(['success' => true]);
    }
}
