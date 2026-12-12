<?php

namespace App\Providers;

use App\Models\Trade;
use App\Observers\TradeObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);
        // Use our unified, simple pagination view globally
        Paginator::defaultView('pagination::default');
        Paginator::defaultSimpleView('pagination::default');

        // Register observers
        Trade::observe(TradeObserver::class);

        // Optionally override session lifetime (including remember-me) via env
        $rememberLifetime = env('REMEMBER_ME_LIFETIME_MINUTES');
        if (is_numeric($rememberLifetime) && (int)$rememberLifetime > 0) {
            config(['session.lifetime' => (int)$rememberLifetime]);
        }

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}
