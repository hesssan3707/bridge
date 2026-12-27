<?php

use App\Http\Controllers\FuturesController;
use App\Http\Controllers\EconomicNewsController;
use App\Http\Controllers\ThreeTrendLineController;
use App\Http\Controllers\PeriodController;
use App\Http\Controllers\MACDStrategyController;
use App\Http\Controllers\StrategiesFundingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\SpotTradingController;
use App\Http\Controllers\ApiDocumentationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admin\MarketManagementController;
use App\Http\Controllers\ExchangeController;
use App\Http\Controllers\WalletBalanceController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\Admin\TicketController as AdminTicketController;
use App\Http\Controllers\CompanyExchangeRequestController;
use App\Http\Controllers\InvestorDashboardController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Auth Routes
Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('login', [LoginController::class, 'login']);
Route::post('logout', [LoginController::class, 'logout'])->name('logout');

// Registration Routes
Route::get('register', [RegisterController::class, 'showRegistrationForm'])->name('register');
Route::post('register', [RegisterController::class, 'register']);
Route::get('register/confirmation', [RegisterController::class, 'showConfirmationForm'])->name('register.confirmation');
Route::post('register/confirmation', [RegisterController::class, 'verifyConfirmation'])->name('register.confirmation.verify');

// Password Reset Routes
Route::get('password/forgot', [PasswordController::class, 'showForgotForm'])->name('password.forgot');
Route::post('password/forgot', [PasswordController::class, 'forgotPassword']);
Route::get('password/reset/{token}', [PasswordController::class, 'showResetForm'])->name('password.reset.form');
Route::post('password/reset', [PasswordController::class, 'resetPassword'])->name('password.reset');

// Public API Documentation Route
Route::get('api-documentation', [ApiDocumentationController::class, 'index'])->name('api.documentation');

// Root route - handles both authenticated and unauthenticated users
Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('futures.orders');
    }
    return redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'restrict.investor'])->group(function () {

    Route::get('/decentralized-exchanges', [\App\Http\Controllers\DecentralizedExchangeController::class, 'index'])->name('decentralized-exchanges.index');
    Route::post('/decentralized-exchanges/accounts', [\App\Http\Controllers\DecentralizedAccountController::class, 'store'])->name('decentralized-accounts.store');
    Route::get('/decentralized-exchanges/accounts/{account}', [\App\Http\Controllers\DecentralizedAccountController::class, 'show'])->name('decentralized-accounts.show');
    Route::get('/decentralized-exchanges/accounts/{account}/edit', [\App\Http\Controllers\DecentralizedAccountController::class, 'edit'])->name('decentralized-accounts.edit');
    Route::put('/decentralized-exchanges/accounts/{account}', [\App\Http\Controllers\DecentralizedAccountController::class, 'update'])->name('decentralized-accounts.update');
    Route::delete('/decentralized-exchanges/accounts/{account}', [\App\Http\Controllers\DecentralizedAccountController::class, 'destroy'])->name('decentralized-accounts.destroy');

    Route::prefix('futures')->name('futures.')->middleware('exchange.access:futures')->group(function () {
        Route::get('/orders', [FuturesController::class, 'index'])->name('orders');
        Route::post('/orders/{order}/strategy-feedback', [FuturesController::class, 'storeStrategyFeedback'])->name('orders.strategy_feedback');
        Route::get('/orders/{order}/edit', [FuturesController::class, 'edit'])->name('order.edit');
        Route::get('/set-order', [FuturesController::class, 'create'])->name('order.create');
        Route::post('/set-order', [FuturesController::class, 'store'])->name('order.store');
        Route::get('/market-chart-data', [FuturesController::class, 'marketChartData'])->name('market-chart-data');
        Route::put('/orders/{order}', [FuturesController::class, 'update'])->name('order.update');
        // Resend expired order within allowed window
        Route::post('/orders/{order}/resend', [FuturesController::class, 'resend'])->name('orders.resend');
        Route::post('/orders/{order}/close', [FuturesController::class, 'close'])->name('orders.close');
        Route::post('/orders/close-all', [FuturesController::class, 'closeAll'])->name('orders.close_all');
        Route::delete('/orders/{order}', [FuturesController::class, 'destroy'])->name('orders.destroy');
        // Static chart snapshot data for filled orders
        Route::get('/orders/{order}/chart-data', [FuturesController::class, 'chartData'])->name('orders.chart_data');
        Route::get('/pnl-history', [FuturesController::class, 'pnlHistory'])->name('pnl_history');
        Route::get('/journal', [FuturesController::class, 'journal'])->name('journal');
        // Period management (moved to dedicated controller)
        Route::post('/periods/start', [PeriodController::class, 'start'])->name('periods.start');
        Route::post('/periods/{period}/end', [PeriodController::class, 'end'])->name('periods.end');
        // Recompute all periods metrics for current account type (backfill)
        Route::post('/periods/recompute-all', [PeriodController::class, 'recomputeAll'])->name('periods.recompute_all');
    });

    Route::get('/api/market-price/{symbol}', [FuturesController::class, 'getMarketPrice'])
        ->name('futures.market-price');

    // User Tickets
    Route::post('/tickets/report-journal', [TicketController::class, 'reportJournalIssue'])->name('tickets.report_journal');
    Route::post('/tickets/store', [TicketController::class, 'store'])->name('tickets.store');
    
    Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
    Route::get('/profile/show', [ProfileController::class, 'index'])->name('profile.show');
    Route::post('/profile/investors', [ProfileController::class, 'storeInvestor'])->name('profile.investors.store');
    Route::post('/profile/investors/{id}', [ProfileController::class, 'updateInvestor'])->name('profile.investors.update');
    Route::delete('/profile/investors/{id}', [ProfileController::class, 'deleteInvestor'])->name('profile.investors.destroy');
    Route::post('/profile/watchers', [ProfileController::class, 'storeWatcher'])->name('profile.watchers.store');
    Route::post('/profile/watchers/{id}', [ProfileController::class, 'updateWatcher'])->name('profile.watchers.update');
    Route::delete('/profile/watchers/{id}', [ProfileController::class, 'deleteWatcher'])->name('profile.watchers.destroy');
    Route::post('/profile/name', [ProfileController::class, 'updateName'])->name('profile.name.update');

    // Investor Dashboard Routes
    Route::prefix('investor')->name('investor.')->group(function () {
        Route::get('/dashboard', [InvestorDashboardController::class, 'index'])->name('dashboard');
        Route::post('/settings', [InvestorDashboardController::class, 'updateSettings'])->name('settings.update');
        Route::post('/deposit', [InvestorDashboardController::class, 'deposit'])->name('deposit');
        Route::post('/withdraw', [InvestorDashboardController::class, 'withdraw'])->name('withdraw');
    });

    Route::prefix('strategies')->name('strategies.')->group(function () {
        Route::get('/macd', [MACDStrategyController::class, 'index'])->name('macd');
        Route::get('/funding', [StrategiesFundingController::class, 'index'])->name('funding');
        Route::get('/three-trend-lines', fn () => redirect()->route('chart.index'));
    });

    Route::prefix('chart')->name('chart.')->group(function () {
        Route::prefix('history')->name('history.')->controller(\App\Http\Controllers\ChartHistoryController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
            Route::get('/sessions', 'sessions')->name('sessions');
            Route::post('/sessions', 'store')->name('store');
            Route::get('/sessions/{session}', 'show')->name('show');
            Route::put('/sessions/{session}', 'update')->name('update');
            Route::delete('/sessions/{session}', 'destroy')->name('destroy');
        });
        Route::get('/', function () {
            abort_unless(strtolower((string) auth()->user()->email) === 'hesssan3506@gmail.com', 403);

            return view('strategies.three-trend-lines', [
                'markets' => \App\Models\ManagedMarket::activeSymbols(),
                'chartStrategies' => app(\App\Services\ThreeTrendLines\ChartAnalysis::class)->available(),
                'chartStrategyOptions' => collect(app(\App\Services\ThreeTrendLines\ChartAnalysis::class)->available())->mapWithKeys(fn ($number) => [$number => app(\App\Services\ThreeTrendLines\ChartAnalysis::class)->options($number)])->all(),
            ]);
        })->name('index');
        Route::get('/data', function (\Illuminate\Http\Request $request) {
            abort_unless(strtolower((string) auth()->user()->email) === 'hesssan3506@gmail.com', 403);
            $request->validate(['symbol' => ['required', \Illuminate\Validation\Rule::in(\App\Models\ManagedMarket::activeSymbols())]]);

            return app(FuturesController::class)->marketChartData($request);
        })->name('data');
        Route::get('/news', [EconomicNewsController::class, 'upcomingUsd'])->name('news');
        Route::get('/analysis', [ThreeTrendLineController::class, 'analysis'])->name('analysis');
        Route::get('/exchange', [\App\Http\Controllers\ChartExchangeController::class, 'show'])->name('exchange.show');
        Route::get('/simulated-orders', [ThreeTrendLineController::class, 'simulatedOrders'])->name('simulated-orders');
        Route::post('/order-score', [ThreeTrendLineController::class, 'orderScore'])->name('order-score');
        Route::post('/independent-orders', [ThreeTrendLineController::class, 'createIndependentOrder'])->name('independent-orders.store');
        Route::put('/independent-orders/{order}', [ThreeTrendLineController::class, 'updateIndependentOrder'])->name('independent-orders.update');
        Route::delete('/independent-orders/{order}', [ThreeTrendLineController::class, 'deleteIndependentOrder'])->name('independent-orders.destroy');
        Route::post('/simulated-orders/synchronize', [ThreeTrendLineController::class, 'synchronizeSimulatedOrders'])->name('simulated-orders.synchronize');
        Route::post('/simulated-orders/{order}/ignore-candle-gap', [ThreeTrendLineController::class, 'ignoreSimulatedOrderGap'])->name('simulated-orders.ignore-candle-gap');
        Route::post('/simulated-orders/{order}/resume-wrong-side', [ThreeTrendLineController::class, 'resumeWrongSideOrder'])->name('simulated-orders.resume-wrong-side');
        Route::post('/exchange', [\App\Http\Controllers\ChartExchangeController::class, 'update'])->name('exchange.update');
        Route::get('/lines', [ThreeTrendLineController::class, 'index'])->name('lines.index');
        Route::post('/lines', [ThreeTrendLineController::class, 'store'])->name('lines.store');
        Route::put('/lines/{trendLine}', [ThreeTrendLineController::class, 'update'])->name('lines.update');
        Route::post('/lines/{trendLine}/contact', [ThreeTrendLineController::class, 'toggleContact'])->name('lines.contact');
        Route::delete('/lines/{trendLine}', [ThreeTrendLineController::class, 'destroy'])->name('lines.destroy');
    });

    // Password Change Routes (requires authentication)
    Route::get('/password/change', [PasswordController::class, 'showChangePasswordForm'])->name('password.change.form');
    Route::post('/password/change', [PasswordController::class, 'changePassword'])->name('password.change');

    // Settings Routes (requires authentication)
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings/activate-future-strict-mode', [SettingsController::class, 'activateFutureStrictMode'])->name('settings.activate-future-strict-mode');

    // Account Settings Routes (requires authentication)
    Route::prefix('account-settings')->name('account-settings.')->group(function () {
        Route::get('/', [AccountSettingsController::class, 'index'])->name('index');
        Route::post('/update', [AccountSettingsController::class, 'update'])->name('update');
        Route::get('/settings', [AccountSettingsController::class, 'getSettings'])->name('settings');
        Route::post('/update-strict-limits', [AccountSettingsController::class, 'updateStrictLimits'])->name('update-strict-limits');
        Route::post('/strict-goals/{period}/delete', [AccountSettingsController::class, 'deleteStrictGoals'])->name('strict-goals.delete');
        Route::post('/strict-goals/{period}/renew', [AccountSettingsController::class, 'renewStrictGoals'])->name('strict-goals.renew');
        Route::post('/self-ban', [AccountSettingsController::class, 'updateSelfBan'])->name('self-ban');
    });

    // Exchange Management Routes (requires authentication)
    Route::prefix('exchanges')->group(function () {
        Route::get('/', [ExchangeController::class, 'index'])->name('exchanges.index');
        Route::get('/create', [ExchangeController::class, 'create'])->name('exchanges.create');
        Route::post('/', [ExchangeController::class, 'store'])->name('exchanges.store');
        // Company-provided exchange request (no user API keys)
        Route::post('/company-request', [CompanyExchangeRequestController::class, 'store'])
            ->name('exchanges.company-request.store');
        // Withdraw company-provided exchange request (user-initiated)
        Route::post('/company-request/{requestItem}/withdraw', [CompanyExchangeRequestController::class, 'withdraw'])
            ->name('exchanges.company-request.withdraw');
        // Delete a rejected company-provided exchange request (user-initiated, soft delete)
        Route::delete('/company-request/{requestItem}', [CompanyExchangeRequestController::class, 'destroy'])
            ->name('exchanges.company-request.destroy');
        Route::get('/{exchange}/edit', [ExchangeController::class, 'edit'])->name('exchanges.edit');
        Route::put('/{exchange}', [ExchangeController::class, 'update'])->name('exchanges.update');
        Route::put('/{exchange}/fees', [ExchangeController::class, 'updateFees'])->name('exchanges.fees');
        Route::post('/{exchange}/switch', [ExchangeController::class, 'switchTo'])->name('exchanges.switch');
        Route::post('/{exchange}/switch-mode', [ExchangeController::class, 'switchMode'])->name('exchanges.switch-mode');
        Route::post('/{exchange}/enable-hedge', [ExchangeController::class, 'enableHedgeMode'])->name('exchanges.enable-hedge');
        // Cancel a pending activation/update request (user-initiated)
        Route::post('/{exchange}/cancel-request', [ExchangeController::class, 'cancelRequest'])->name('exchanges.cancel-request');
        Route::post('/{exchange}/test-connection', [ExchangeController::class, 'testConnection'])->name('exchanges.test');
        Route::post('/{exchange}/test-real-connection', [ExchangeController::class, 'testRealConnection'])->name('exchanges.test-real-connection');
        Route::post('/{exchange}/test-demo-connection', [ExchangeController::class, 'testDemoConnection'])->name('exchanges.test-demo-connection');

        // Routes for testing connections during creation (without existing exchange)
        Route::post('/test-real-connection', [ExchangeController::class, 'testConnectionApi'])->name('exchanges.test-real-connection-create');
        Route::post('/test-demo-connection', [ExchangeController::class, 'testConnectionApi'])->name('exchanges.test-demo-connection-create');
    });

    // Admin Routes (requires authentication and admin privileges)
    Route::prefix('admin')->middleware('admin')->group(function () {
        Route::get('/decentralized-accounts', function () {
            $accounts = \App\Models\DecentralizedAccount::with('user')->latest()->paginate(20);
            return view('admin.decentralized-accounts', compact('accounts'));
        })->name('admin.decentralized-accounts');
        Route::get('/providers', function () {
            return view('admin.providers', [
                'providers' => \App\Models\UserExchange::$exchanges,
                'enabled' => \App\Models\UserExchange::getAvailableExchanges(),
                'dexProviders' => \App\Services\DecentralizedExchanges\Providers::NAMES,
                'dexEnabled' => array_filter(array_keys(\App\Services\DecentralizedExchanges\Providers::NAMES), fn ($name) => \App\Services\DecentralizedExchanges\Providers::enabled($name)),
            ]);
        })->name('admin.providers');
        Route::patch('/providers/{provider}', function (string $provider, \Illuminate\Http\Request $request) {
            abort_unless(isset(\App\Models\UserExchange::$exchanges[$provider]), 404);
            $request->validate(['enabled' => 'required|boolean']);
            $table = \Illuminate\Support\Facades\DB::table('disabled_exchanges');
            $disabledName = in_array($provider, ['lighter', 'aster'], true) ? 'dex:'.$provider : $provider;
            if ($request->boolean('enabled')) {
                $table->where('name', $disabledName)->delete();
            } else {
                if (\App\Models\UserExchange::withoutGlobalScope('available')->where('exchange_name', $provider)->exists()) {
                    return back()->with('error', 'این صرافی توسط کاربران استفاده می‌شود و قابل غیرفعال‌سازی نیست.');
                }
                $table->insertOrIgnore(['name' => $disabledName]);
            }
            return back()->with('success', 'وضعیت صرافی تغییر کرد.');
        })->name('admin.providers.update');
        Route::patch('/decentralized-providers/{provider}', function (string $provider, \Illuminate\Http\Request $request) {
            abort_unless(isset(\App\Services\DecentralizedExchanges\Providers::NAMES[$provider]), 404);
            $request->validate(['enabled' => 'required|boolean']);
            $table = \Illuminate\Support\Facades\DB::table('disabled_exchanges');
            if ($request->boolean('enabled')) $table->where('name', 'dex:'.$provider)->delete();
            else $table->insertOrIgnore(['name' => 'dex:'.$provider]);
            return back()->with('success', 'وضعیت صرافی غیرمتمرکز تغییر کرد.');
        })->name('admin.decentralized-providers.update');
        Route::get('/markets', [MarketManagementController::class, 'index'])->name('admin.markets');
        Route::post('/markets', [MarketManagementController::class, 'store'])->name('admin.markets.store');
        Route::patch('/markets/{market}/toggle', [MarketManagementController::class, 'toggle'])->name('admin.markets.toggle');
        Route::delete('/markets/{market}', [MarketManagementController::class, 'destroy'])->name('admin.markets.destroy');

        // Tickets Management
        Route::get('/tickets', [AdminTicketController::class, 'index'])->name('admin.tickets');
        Route::post('/tickets/{ticket}/reply', [AdminTicketController::class, 'reply'])->name('admin.tickets.reply');
        Route::post('/tickets/{ticket}/close', [AdminTicketController::class, 'close'])->name('admin.tickets.close');
        // User Management
        Route::get('/pending-users', [UserManagementController::class, 'pendingUsers'])->name('admin.pending-users');
        Route::get('/all-users', [UserManagementController::class, 'allUsers'])->name('admin.all-users');
        Route::post('/users/{user}/activate', [UserManagementController::class, 'activateUser'])->name('admin.activate-user');
        Route::post('/users/{user}/deactivate', [UserManagementController::class, 'deactivateUser'])->name('admin.deactivate-user');
        Route::delete('/users/{user}', [UserManagementController::class, 'deleteUser'])->name('admin.delete-user');

        // Exchange Management
        Route::get('/pending-exchanges', [UserManagementController::class, 'pendingExchanges'])->name('admin.pending-exchanges');
        Route::get('/all-exchanges', [UserManagementController::class, 'allExchanges'])->name('admin.all-exchanges');
        Route::post('/exchanges/{exchange}/approve', [UserManagementController::class, 'approveExchange'])->name('admin.approve-exchange');
        Route::post('/exchanges/{exchange}/reject', [UserManagementController::class, 'rejectExchange'])->name('admin.reject-exchange');
        Route::post('/exchanges/{exchange}/deactivate', [UserManagementController::class, 'deactivateExchange'])->name('admin.deactivate-exchange');
        Route::post('/exchanges/{exchange}/test', [UserManagementController::class, 'testExchangeConnection'])->name('admin.test-exchange');

        // Company-provided Exchange Requests Management
        Route::get('/company-exchange-requests/pending', [\App\Http\Controllers\Admin\CompanyExchangeAdminController::class, 'pending'])
            ->name('admin.company-requests.pending');
        Route::get('/company-exchange-requests', [\App\Http\Controllers\Admin\CompanyExchangeAdminController::class, 'all'])
            ->name('admin.company-requests.all');
        Route::post('/company-exchange-requests/{requestItem}/approve', [\App\Http\Controllers\Admin\CompanyExchangeAdminController::class, 'approve'])
            ->name('admin.company-requests.approve');
        Route::post('/company-exchange-requests/{requestItem}/reject', [\App\Http\Controllers\Admin\CompanyExchangeAdminController::class, 'reject'])
            ->name('admin.company-requests.reject');
    });

    // Spot Trading Routes - All require authentication
    Route::prefix('spot')->group(function () {
        Route::get('/orders', [SpotTradingController::class, 'spotOrdersView'])->name('spot.orders.view')->middleware('exchange.access:spot');
        Route::get('/create-order', [SpotTradingController::class, 'createSpotOrderView'])->name('spot.order.create.view')->middleware('exchange.access:spot');
        Route::post('/create-order', [SpotTradingController::class, 'storeSpotOrderFromWeb'])->name('spot.order.store.web')->middleware('exchange.access:spot');
        Route::post('/cancel-order', [SpotTradingController::class, 'cancelSpotOrderFromWeb'])->name('spot.order.cancel.web')->middleware('exchange.access:spot');
    });

    // Universal Balance Route (works for both web and mobile)
    Route::get('/balance', [WalletBalanceController::class, 'balance'])->name('balance');
});

// Non-protected utility routes if needed, but it's better to protect them.
// For simplicity, we can leave these out for now or protect them as well.
// Route::get('/re-cache', function() {
//     Artisan::call('config:clear');
//     Artisan::call('cache:clear');
//     // Artisan::call('route:clear');
//     // Artisan::call('view:clear');

//     Artisan::call('config:cache');
//     // Artisan::call('route:cache');
//     // Artisan::call('view:cache');
//     // Artisan::call('event:cache');

//     // Optional: dump output for debugging
//     echo Artisan::output();
// 	return 'DONE';
// });
// Route::get('/migrate', function() {
//     Artisan::call('migrate');
//     return 'Migration done!';
// });
