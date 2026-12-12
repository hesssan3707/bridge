<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\DB;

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
    ->withoutOverlapping(2)
    ->runInBackground();

Schedule::command('prices:live')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->runInBackground();

Artisan::command('economic-news:prune', function () {
    $deleted = DB::table('economic_news')->where('event_at', '<', now()->utc()->subMonth())->delete();
    $this->info("Deleted {$deleted} expired economic news events.");
})->purpose('Remove economic news events older than one month');

Schedule::command('economic-news:prune')->daily()->withoutOverlapping();
