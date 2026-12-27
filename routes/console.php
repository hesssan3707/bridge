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

Artisan::command('chart:migrate-legacy-orders {--apply}', function () {
    $count = DB::table('chart_simulated_orders')->whereNotNull('trend_line_id')->where('status', 'open')->count();
    $this->info("Open legacy orders: {$count}");
    if (!$this->option('apply')) return;
    $result = app(\App\Services\ThreeTrendLines\LegacyOrderMigration::class)->run();
    $this->info("Independent orders produced: {$result['migrated']}");
    foreach ($result['skipped'] as $id => $reason) $this->warn("Order {$id}: {$reason}");
})->purpose('Migrate reconstructable simulated zone orders into independent orders');

Artisan::command('chart:reconcile-simulated-orders', function () {
    $users = \App\Models\User::query()->whereIn('id', DB::table('chart_simulated_accounts')->select('user_id'))->get();
    foreach ($users as $user) {
        auth()->onceUsingId($user->id);
        try {
            foreach (app(\App\Services\ThreeTrendLines\SimulatedCandleReconciliation::class)->run($user) as $warning) $this->warn($warning);
        } finally {
            auth()->forgetUser();
        }
    }
})->purpose('Reconcile simulated chart orders using closed candles');

Schedule::command('chart:reconcile-simulated-orders')->everyMinute()->withoutOverlapping();

Artisan::command('chart:monitor-shapes', function () {
    $users = \App\Models\User::query()->whereIn('id', DB::table('chart_shape_monitoring_contexts')->select('user_id'))->get();
    foreach ($users as $user) {
        auth()->onceUsingId($user->id);
        try {
            foreach (app(\App\Services\ThreeTrendLines\ChartShapeMonitoring::class)->run($user) as $warning) $this->warn($warning);
        } finally {
            auth()->forgetUser();
        }
    }
})->purpose('Monitor chart shapes using their recorded market contexts');

Schedule::command('chart:monitor-shapes')->everyMinute()->withoutOverlapping();

Schedule::command('prices:save')
    ->everyMinute()
    ->appendOutputTo(storage_path('logs/prices-scheduler-' . now()->format('Y-m-d') . '.log'))
    ->runInBackground();

Artisan::command('prices:archive-candles', function () {
    $count = 0;
    $groups = DB::table('prices')->whereNotNull('open')->whereNotNull('high')->whereNotNull('low')
        ->select('exchange', 'market', 'timeframe')->distinct()->get();
    foreach ($groups as $group) {
        $candles = DB::table('prices')->where('exchange', $group->exchange)->where('market', $group->market)
            ->where('timeframe', $group->timeframe)->whereNotNull('open')->whereNotNull('high')->whereNotNull('low');
        $cutoff = (clone $candles)->select('timestamp')->distinct()->orderByDesc('timestamp')->offset(4999)->limit(1)->value('timestamp');
        if ($cutoff === null) continue;
        do {
            $moved = DB::transaction(function () use ($candles, $cutoff) {
                $ids = (clone $candles)->where('timestamp', '<', $cutoff)->orderBy('id')->limit(500)->lockForUpdate()->pluck('id');
                if ($ids->isEmpty()) return 0;
                $columns = ['id', 'market', 'exchange', 'timeframe', 'source', 'price', 'open', 'high', 'low', 'timestamp', 'is_confirmed', 'created_at', 'updated_at'];
                DB::table('archived_prices')->insertUsing($columns, DB::table('prices')->whereIn('id', $ids)->select($columns));
                return DB::table('prices')->whereIn('id', $ids)->delete();
            }, 5);
            $count += $moved;
        } while ($moved > 0);
    }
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
