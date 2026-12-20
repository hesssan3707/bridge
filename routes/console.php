<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('prices:save')
    ->everyMinute()
    ->appendOutputTo(storage_path('logs/prices-scheduler-' . now()->format('Y-m-d') . '.log'))
    ->runInBackground();

Artisan::command('prices:archive-candles', function () {
    $referenceTime = now('UTC');
    $retentionDays = ['1m' => 7, '5m' => 15, '15m' => 30, '1h' => 60, '4h' => 120, '1d' => 360];
    $cutoffs = [];
    foreach ($retentionDays as $timeframe => $days) {
        $cutoffs[$timeframe] = $referenceTime->copy()->subDays($days)->format('Y-m-d H:i:s');
    }
    $count = 0;
    do {
        $moved = DB::transaction(function () use ($cutoffs) {
            $ids = DB::table('prices')->where(function ($query) use ($cutoffs) {
                foreach ($cutoffs as $timeframe => $cutoff) {
                    $query->orWhere(function ($period) use ($timeframe, $cutoff) {
                        $period->where('timeframe', $timeframe)->where('timestamp', '<', $cutoff);
                    });
                }
            })
                ->whereNotNull('open')->whereNotNull('high')->whereNotNull('low')
                ->orderBy('id')->limit(500)->lockForUpdate()->pluck('id');
            if ($ids->isEmpty()) return 0;
            $columns = ['id', 'market', 'exchange', 'timeframe', 'source', 'price', 'open', 'high', 'low', 'timestamp', 'is_confirmed', 'created_at', 'updated_at'];
            DB::table('archived_prices')->insertUsing($columns, DB::table('prices')->whereIn('id', $ids)->select($columns));
            return DB::table('prices')->whereIn('id', $ids)->delete();
        }, 5);
        $count += $moved;
    } while ($moved > 0);
    $this->info(now()->format('Y-m-d H:i:s') . " [ARCHIVE] Archived {$count} candle records.");
})->purpose('Archive candle records according to their timeframe retention period');

Schedule::command('prices:archive-candles')->everyFourHours()->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/prices-scheduler-' . now()->format('Y-m-d') . '.log'));

Artisan::command('prices:prune-logs', function () {
    $cutoff = now()->subDays(7)->startOfDay();
    foreach (File::glob(storage_path('logs/prices-scheduler-????-??-??.log')) as $path) {
        if (preg_match('/^prices-scheduler-(\d{4}-\d{2}-\d{2})\.log$/', basename($path), $matches)
            && $matches[1] < $cutoff->format('Y-m-d')) {
            File::delete($path);
        }
    }
    $legacy = storage_path('logs/prices-scheduler.log');
    if (File::isFile($legacy) && File::lastModified($legacy) < $cutoff->getTimestamp()) {
        File::delete($legacy);
    }
})->purpose('Remove old candle scheduler logs');

Schedule::command('prices:prune-logs')->dailyAt('00:10')->withoutOverlapping();

Schedule::command('spot:lifecycle')->everyMinute()->withoutOverlapping();
Schedule::command('demo:spot:lifecycle')->everyMinute()->withoutOverlapping();

Artisan::command('economic-news:prune', function () {
    $deleted = DB::table('economic_news')->where('event_at', '<', now()->utc()->subMonth())->delete();
    $this->info("Deleted {$deleted} expired economic news events.");
})->purpose('Remove economic news events older than one month');

Schedule::command('economic-news:prune')->daily()->withoutOverlapping();
