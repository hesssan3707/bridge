<?php

namespace App\Services\ThreeTrendLines;

use App\Http\Controllers\ThreeTrendLineController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class ChartShapeMonitoring
{
    public function run($user): array
    {
        $warnings = [];
        $contexts = DB::table('chart_shape_monitoring_contexts')->where('user_id', $user->id)->get();
        foreach ($contexts as $context) {
            if (!empty($context->updated_at) && \Carbon\Carbon::parse($context->updated_at)->greaterThan(now()->subSeconds(20))) continue;
            $exists = DB::table('strategy_trend_lines')->where('user_id', $user->id)->where('symbol', $context->symbol)
                ->where('strategy_id', $context->strategy)->where('shape_type', '!=', 'dashed_line')->exists();
            if (!$exists) continue;
            try {
                $request = Request::create('/', 'GET', ['symbol' => $context->symbol, 'timeframe' => $context->timeframe, 'strategy' => $context->strategy]);
                $request->setUserResolver(fn () => $user);
                $request->attributes->set('chart_monitor_exchange', $context->exchange);
                $response = app(ThreeTrendLineController::class)->analysis($request, app(ChartAnalysis::class));
                if (!$response->isSuccessful()) throw new \RuntimeException('Shape analysis failed.');
            } catch (Throwable $exception) {
                report($exception);
                $warnings[] = "{$context->symbol} {$context->exchange} {$context->timeframe}: shape monitoring failed.";
            }
        }
        return $warnings;
    }
}
