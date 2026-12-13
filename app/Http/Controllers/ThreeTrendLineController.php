<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ThreeTrendLineController extends Controller
{
    private function assertAllowedUser(): void
    {
        abort_unless(
            strtolower((string) auth()->user()?->email) === 'hesssan3506@gmail.com',
            403
        );
    }

    public function index(Request $request): JsonResponse
    {
        $this->assertAllowedUser();

        $validated = $request->validate(['symbol' => ['required', \Illuminate\Validation\Rule::in(\App\Models\ManagedMarket::activeSymbols())]]);
        $lines = DB::table('strategy_trend_lines')
            ->where('user_id', auth()->id())
            ->where('symbol', $validated['symbol'])
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'lines' => $lines->map(static fn ($line) => [
                'id' => (int) $line->id,
                'shape_type' => $line->shape_type ?? 'trendline',
                'start_time' => (int) $line->start_time,
                'start_price' => (float) $line->start_price,
                'end_time' => (int) $line->end_time,
                'end_price' => (float) $line->end_price,
            ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->assertAllowedUser();
        $validated = $request->validate([
            'symbol' => ['required', \Illuminate\Validation\Rule::in(\App\Models\ManagedMarket::activeSymbols())],
            'shape_type' => ['required', 'in:trendline,trade_zone'],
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

        $id = DB::table('strategy_trend_lines')->insertGetId([
            'user_id' => auth()->id(),
            'symbol' => $validated['symbol'],
            'timeframe' => 'all',
            'shape_type' => $validated['shape_type'],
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
        $validated = $request->validate([
            'shape_type' => ['required', 'in:trendline,trade_zone'],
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
            ->first();
        abort_unless($line, 404);
        $startTime = (int) $validated['start_time'];
        $endTime = (int) $validated['end_time'];
        $startPrice = (float) $validated['start_price'];
        $endPrice = (float) $validated['end_price'];
        if ($startTime > $endTime) {
            [$startTime, $endTime] = [$endTime, $startTime];
            [$startPrice, $endPrice] = [$endPrice, $startPrice];
        }

        DB::table('strategy_trend_lines')->where('id', $trendLine)->update([
            'shape_type' => $validated['shape_type'],
            'start_time' => $startTime,
            'start_price' => $startPrice,
            'end_time' => $endTime,
            'end_price' => $endPrice,
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true]);
    }

    public function destroy(int $trendLine): JsonResponse
    {
        $this->assertAllowedUser();
        $deleted = DB::table('strategy_trend_lines')
            ->where('id', $trendLine)
            ->where('user_id', auth()->id())
            ->delete();

        abort_unless($deleted > 0, 404);

        return response()->json(['success' => true]);
    }
}
