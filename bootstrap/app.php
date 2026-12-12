<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApiTokenAuth;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\CheckExchangeAccess;
use App\Http\Middleware\EncryptCookies as AppEncryptCookies;
use App\Http\Middleware\PreventRequestsDuringMaintenance as AppPreventRequestsDuringMaintenance;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\RestrictWatcher;
use App\Http\Middleware\TrimStrings as AppTrimStrings;
use App\Http\Middleware\TrustProxies as AppTrustProxies;
use App\Http\Middleware\ValidateSignature;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Cookie\Middleware\EncryptCookies;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(TrustProxies::class, AppTrustProxies::class);
        $middleware->replace(PreventRequestsDuringMaintenance::class, AppPreventRequestsDuringMaintenance::class);
        $middleware->replace(TrimStrings::class, AppTrimStrings::class);

        $middleware->web(replace: [
            EncryptCookies::class => AppEncryptCookies::class,
            PreventRequestForgery::class => VerifyCsrfToken::class,
        ]);

        $middleware->api(prepend: ThrottleRequests::class.':api');

        $middleware->alias([
            'auth' => Authenticate::class,
            'guest' => RedirectIfAuthenticated::class,
            'signed' => ValidateSignature::class,
            'api.auth' => ApiTokenAuth::class,
            'exchange.access' => CheckExchangeAccess::class,
            'admin' => AdminMiddleware::class,
            'restrict.investor' => RestrictWatcher::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
