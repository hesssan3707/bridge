<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\CompanyExchangeRequest;
use App\Models\UserExchange;
use App\Services\Exchanges\ExchangeFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Traits\ParsesExchangeErrors;

class ExchangeController extends Controller
{
    use ParsesExchangeErrors;
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show exchange management page in profile
     */
    public function index()
    {
        $user = auth()->user();
        $exchanges = $user->exchanges()->latest()->get();
        $availableExchanges = UserExchange::getAvailableExchanges();
        
        // Include company-provided exchange requests for display in index
        // Only show visible items: hide soft-deleted and rejected older than 7 days
        $companyRequests = CompanyExchangeRequest::forUser($user->id)
            ->visibleToUser()
            ->orderByDesc('requested_at')
            ->get();

        // Map of company-assigned user_exchange IDs for badge display
        $companyAssignedIds = $companyRequests->where('status', 'approved')
            ->pluck('assigned_user_exchange_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        return view('exchanges.index', compact('exchanges', 'availableExchanges', 'companyRequests', 'companyAssignedIds'));
    }

    /**
     * Show form to request new exchange activation
     */
    public function create()
    {
        $availableExchanges = UserExchange::getAvailableExchanges();
        $user = auth()->user();
        $userExchangeNames = $user->exchanges()->pluck('exchange_name')->toArray();
        
        // Filter out exchanges user already has
        $availableExchanges = array_diff_key($availableExchanges, array_flip($userExchangeNames));
        
        // Build pending company request map: exchange_name => [types]
        $pendingCompanyMap = CompanyExchangeRequest::forUser($user->id)
            ->pending()
            ->get()
            ->groupBy('exchange_name')
            ->map(function($items){
                return $items->pluck('account_type')->unique()->values()->all();
            })
            ->toArray();

        return view('exchanges.create', compact('availableExchanges', 'pendingCompanyMap'));
    }

    /**
     * Store exchange activation request
     */
    public function store(Request $request)
    {
        $user = auth()->user();
        if (in_array($request->input('exchange_name'), ['lighter', 'aster'], true)) {
            $provider = $request->input('exchange_name');
            abort_unless(\App\Models\ExchangeAvailability::enabled($provider), 404);
            $rules = $provider === 'lighter' ? [
                'account_index' => ['required', 'regex:/^(0|[1-9][0-9]{0,18})$/'],
                'key_index' => ['required', 'integer', 'between:0,254'],
                'private_key' => ['required', 'string', 'regex:/^(0x)?(?:[0-9a-fA-F]{64}|[0-9a-fA-F]{80})$/'],
            ] : [
                'wallet_address' => ['required', 'regex:/^0x[0-9a-fA-F]{40}$/'],
                'signer_address' => ['required', 'regex:/^0x[0-9a-fA-F]{40}$/'],
                'private_key' => ['required', 'regex:/^(0x)?[0-9a-fA-F]{64}$/'],
            ];
            $rules['reason'] = ['nullable', 'string', 'max:500'];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) return back()->withErrors($validator)->withInput($request->except(['private_key', 'api_secret', 'demo_api_secret']));
            $credentials = $validator->validated();
            unset($credentials['reason']);
            $existing = $user->exchanges()->where('exchange_name', $provider)->first();
            if ($existing && ($existing->is_active || $existing->status === 'pending')) {
                return back()->withErrors(['exchange_name' => 'این صرافی قبلاً ثبت شده یا درخواست آن در انتظار بررسی است.']);
            }
            $exchange = $existing ?? new UserExchange(['user_id' => $user->id, 'exchange_name' => $provider]);
            if (! $existing) {
                $exchange->api_key = '';
                $exchange->api_secret = '';
            }
            $exchange->dex_credentials = $credentials;
            $exchange->status = 'pending';
            $exchange->activation_requested_at = now();
            $exchange->user_reason = $request->input('reason');
            $exchange->save();
            return redirect()->route('exchanges.index')->with('success', 'درخواست ثبت شد و در انتظار بررسی است. اعتبارنامه هنوز تأیید نشده است.');
        }
        $validator = Validator::make($request->all(), [
            'exchange_name' => 'required|string|in:' . implode(',', ExchangeFactory::getSupportedExchanges()),
            'api_key' => 'nullable|string|min:8',
            'api_secret' => 'nullable|string|min:8',
            'api_passphrase' => 'nullable|string|max:255',
            'demo_api_key' => 'nullable|string|min:8',
            'demo_api_secret' => 'nullable|string|min:8',
            'demo_api_passphrase' => 'nullable|string|max:255',
            'reason' => 'nullable|string|max:500',
        ]);

        // Custom validation: user must provide either real or demo credentials (or both)
        $validator->after(function ($validator) use ($request) {
            $demoSupported = UserExchange::$exchanges[$request->exchange_name]['demo_supported'] ?? true;
            $hasRealCredentials = !empty($request->api_key) && !empty($request->api_secret);
            $hasDemoCredentials = !empty($request->demo_api_key) && !empty($request->demo_api_secret);

            if ($request->exchange_name === 'weex') {
                if ($hasRealCredentials && !$request->filled('api_passphrase')) $validator->errors()->add('api_passphrase', 'Passphrase حساب واقعی WEEX الزامی است.');
                if ($hasDemoCredentials && !$request->filled('demo_api_passphrase')) $validator->errors()->add('demo_api_passphrase', 'Passphrase حساب دمو WEEX الزامی است.');
            }

            if (!$demoSupported && (!empty($request->demo_api_key) || !empty($request->demo_api_secret))) {
                $validator->errors()->add('demo_credentials', 'Demo credentials are not supported for this exchange.');
            }
            
            if (!$hasRealCredentials && !($demoSupported && $hasDemoCredentials)) {
                $validator->errors()->add('credentials', 'حداقل یکی از اطلاعات حساب واقعی یا دمو باید وارد شود.');
            }
            
            // If real credentials are provided, both key and secret are required
            if ((!empty($request->api_key) && empty($request->api_secret)) || 
                (empty($request->api_key) && !empty($request->api_secret))) {
                $validator->errors()->add('api_credentials', 'در صورت وارد کردن اطلاعات حساب واقعی، هر دو فیلد کلید و رمز باید پر شوند.');
            }
            
            // If demo credentials are provided, both key and secret are required
            if ((!empty($request->demo_api_key) && empty($request->demo_api_secret)) || 
                (empty($request->demo_api_key) && !empty($request->demo_api_secret))) {
                $validator->errors()->add('demo_credentials', 'در صورت وارد کردن اطلاعات حساب دمو، هر دو فیلد کلید و رمز باید پر شوند.');
            }
        });

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        try {
            DB::transaction(function () use ($user, $request) {
                // Check if exchange already exists for user
                $existing = $user->exchanges()->where('exchange_name', $request->exchange_name)->first();
                
                if ($existing) {
                    if ($existing->is_active) {
                        throw new \Exception('این صرافی قبلاً فعال است.');
                    }
                    if ($existing->status === 'pending') {
                        throw new \Exception('درخواست فعال‌سازی این صرافی در انتظار بررسی است.');
                    }
                    
                    // Update existing rejected/suspended exchange
                    $existing->update([
                        'api_key' => $request->api_key,
                        'api_secret' => $request->api_secret,
                        'api_passphrase' => $request->api_passphrase,
                        'demo_api_key' => $request->demo_api_key,
                        'demo_api_secret' => $request->demo_api_secret,
                        'demo_api_passphrase' => $request->demo_api_passphrase,
                        'status' => 'pending',
                        'activation_requested_at' => now(),
                        'user_reason' => $request->reason,
                        'admin_notes' => null,
                    ]);
                } else {
                    // Create new exchange request
                    UserExchange::createExchangeRequest(
                        $user->id,
                        $request->exchange_name,
                        $request->api_key,
                        $request->api_secret,
                        $request->reason,
                        $request->demo_api_key,
                        $request->demo_api_secret,
                        $request->api_passphrase,
                        $request->demo_api_passphrase
                    );
                }
            });

            return redirect()->route('exchanges.index')
                ->with('success', 'درخواست فعال‌سازی صرافی ارسال شد و در انتظار تأیید مدیر است.');

        } catch (\Exception $e) {
            Log::error('Exchange activation request failed: ' . $e->getMessage());
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    /**
     * Switch to a different exchange (make it default)
     */
    public function switchTo(UserExchange $exchange)
    {
        try {
            $user = auth()->user();
            $owner = $user->getAccountOwner();

            if ($exchange->user_id !== $owner->id) {
                abort(403, 'دسترسی غیرمجاز');
            }

            if (!$exchange->is_active) {
                return back()->withErrors(['msg' => 'این صرافی فعال نیست.']);
            }

            if ($user->isInvestor()) {
                // For investors, only change their current view, don't affect parent's default
                $user->update(['current_exchange_id' => $exchange->id]);
                return redirect()->route('profile.index');
            }

            DB::transaction(function () use ($exchange) {
                $exchange->makeDefault();
            });

            // Switch to hedge mode after making exchange default
            try {
                if (in_array($exchange->exchange_name, ['lighter', 'aster'], true)) {
                    return redirect()->route('profile.index');
                }
                $exchangeService = ExchangeFactory::createForUserExchange($exchange);
                $exchangeService->switchPositionMode(true, $owner->selected_market ?? null);
                Log::info('Hedge mode activated during exchange switch', [
                    'user_id' => auth()->id(),
                    'exchange_id' => $exchange->id,
                    'exchange_name' => $exchange->exchange_name
                ]);
            } catch (\Exception $e) {
                Log::warning('Failed to activate hedge mode during exchange switch', [
                    'user_id' => auth()->id(),
                    'exchange_id' => $exchange->id,
                    'exchange_name' => $exchange->exchange_name,
                    'error' => $e->getMessage()
                ]);
                // Continue with exchange switch even if hedge mode fails
            }

            return redirect()->route('profile.index');

        } catch (\Exception $e) {
            Log::error('Exchange switch failed: ' . $e->getMessage());
            return back()->withErrors(['msg' => 'خطا در تغییر صرافی.']);
        }
    }

    /**
     * Test exchange connection
     */
    public function testConnection(UserExchange $exchange)
    {
        try {
            $user = auth()->user();
        $owner = $user->getAccountOwner();

        if ($exchange->user_id !== $owner->id) {
                abort(403, 'دسترسی غیرمجاز');
            }

            if (!$exchange->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'صرافی فعال نیست'
                ]);
            }



            $isConnected = in_array($exchange->exchange_name, ['lighter', 'aster'], true)
                ? app(\App\Services\DecentralizedExchanges\ConnectionValidator::class)->validate($exchange)
                : ExchangeFactory::testUserExchangeConnection($exchange);

            return response()->json([
                'success' => $isConnected,
                'message' => $isConnected ? 'اتصال موفق' : 'خطا در اتصال'
            ]);

        } catch (\Exception $e) {
            Log::error('Exchange connection test failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'خطا در تست اتصال'
            ]);
        }
    }

    /**
     * Test real account connection
     */
    public function testRealConnection(Request $request, UserExchange $exchange)
    {
        try {
            if ($exchange->user_id !== auth()->user()->getAccountOwner()->id) {
                abort(403, 'دسترسی غیرمجاز');
            }

            if (in_array($exchange->exchange_name, ['lighter', 'aster'], true)) {
                $credentials = $exchange->dex_credentials ?? [];
                foreach (['account_index', 'key_index', 'wallet_address', 'signer_address', 'private_key'] as $field) {
                    if ($request->filled($field)) $credentials[$field] = $request->input($field);
                }
                $candidate = clone $exchange;
                $candidate->dex_credentials = $credentials;
                $valid = app(\App\Services\DecentralizedExchanges\ConnectionValidator::class)->validate($candidate);
                return response()->json(['success' => $valid, 'message' => $valid ? 'اتصال امضاشده تأیید شد.' : 'اعتبارسنجی اتصال ناموفق بود.']);
            }

            // Get real credentials from request body (for testing new credentials) or from database (for saved credentials)
            $apiKey = $request->input('api_key') ?: $exchange->api_key;
            $apiSecret = $request->input('api_secret') ?: $exchange->api_secret;

            if (empty($apiKey) || empty($apiSecret)) {
                return response()->json([
                    'success' => false,
                    'message' => 'اطلاعات حساب واقعی وارد نشده است'
                ]);
            }



            // Test with real credentials using ExchangeFactory
            $connected = app(\App\Services\Exchanges\ExchangeConnectionTester::class)->test($exchange->exchange_name, $apiKey, $apiSecret, false, $request->input('api_passphrase') ?: $exchange->api_passphrase);
            
            if ($connected) {
                return response()->json([
                    'success' => true,
                    'message' => 'اتصال حساب واقعی موفق'
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'خطا در اتصال حساب واقعی - نتوانست موجودی را دریافت کند'
                ]);
            }

        } catch (\Exception $e) {
            Log::error('Real exchange connection test failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'خطا در تست اتصال حساب واقعی: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Test demo account connection
     */
    public function testDemoConnection(Request $request, UserExchange $exchange)
    {
        try {
            if ($exchange->user_id !== auth()->user()->getAccountOwner()->id) {
                abort(403, 'دسترسی غیرمجاز');
            }

            // Get demo credentials from request body (for testing new credentials) or from database (for saved credentials)
            $demoApiKey = $request->input('demo_api_key') ?: $exchange->demo_api_key;
            $demoApiSecret = $request->input('demo_api_secret') ?: $exchange->demo_api_secret;

            if (empty($demoApiKey) || empty($demoApiSecret)) {
                return response()->json([
                    'success' => false,
                    'message' => 'اطلاعات حساب دمو وارد نشده است'
                ]);
            }



            // Test with demo credentials using ExchangeFactory
            $connected = app(\App\Services\Exchanges\ExchangeConnectionTester::class)->test($exchange->exchange_name, $demoApiKey, $demoApiSecret, true, $request->input('demo_api_passphrase') ?: $exchange->demo_api_passphrase);
            
            if ($connected) {
                return response()->json([
                    'success' => true,
                    'message' => 'اتصال حساب دمو موفق'
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'خطا در اتصال حساب دمو - نتوانست موجودی را دریافت کند'
                ]);
            }

        } catch (\Exception $e) {
            Log::error('Demo exchange connection test failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'خطا در تست اتصال حساب دمو: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Test connection for API (used in create form)
     */
    public function testConnectionApi(Request $request)
    {
        try {
            if (in_array($request->input('exchange_name'), ['lighter', 'aster'], true)) {
                $provider = $request->input('exchange_name');
                $rules = $provider === 'lighter' ? [
                    'account_index' => ['required', 'regex:/^(0|[1-9][0-9]{0,18})$/'],
                    'key_index' => ['required', 'integer', 'between:0,254'],
                    'private_key' => ['required', 'regex:/^(0x)?(?:[0-9a-fA-F]{64}|[0-9a-fA-F]{80})$/'],
                ] : [
                    'wallet_address' => ['required', 'regex:/^0x[0-9a-fA-F]{40}$/'],
                    'signer_address' => ['required', 'regex:/^0x[0-9a-fA-F]{40}$/'],
                    'private_key' => ['required', 'regex:/^(0x)?[0-9a-fA-F]{64}$/'],
                ];
                $validator = Validator::make($request->all(), $rules);
                if ($validator->fails()) {
                    return response()->json(['success' => false, 'message' => 'اطلاعات وارد شده نامعتبر است.']);
                }
                $exchange = new UserExchange(['exchange_name' => $provider]);
                $exchange->dex_credentials = $validator->validated();
                $valid = app(\App\Services\DecentralizedExchanges\ConnectionValidator::class)->validate($exchange);
                return response()->json(['success' => $valid, 'message' => $valid ? 'اتصال موفق' : 'خطا در تست اتصال']);
            }
            $validator = Validator::make($request->all(), [
                'exchange_name' => 'required|string|in:' . implode(',', ExchangeFactory::getSupportedExchanges()),
                'api_key' => 'required|string|min:8',
                'api_secret' => 'required|string|min:8',
                'api_passphrase' => 'required_if:exchange_name,weex|nullable|string|max:255',
                'is_demo' => 'boolean'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'اطلاعات وارد شده نامعتبر است'
                ]);
            }

            $isDemo = $request->boolean('is_demo', false);
            $exchangeName = $request->exchange_name;
            $apiKey = $request->api_key;
            $apiSecret = $request->api_secret;



            // Use ExchangeFactory::create for proper connection testing
            $isValidBalance = app(\App\Services\Exchanges\ExchangeConnectionTester::class)->test($exchangeName, $apiKey, $apiSecret, $isDemo, $request->input('api_passphrase'));
            
            // Validate balance response based on exchange type
            
            if ($isValidBalance) {
                return response()->json([
                    'success' => true,
                    'message' => $isDemo ? 'اتصال حساب دمو موفق' : 'اتصال حساب واقعی موفق'
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => $isDemo ? 'خطا در اتصال حساب دمو - نتوانست موجودی را دریافت کند' : 'خطا در اتصال حساب واقعی - نتوانست موجودی را دریافت کند'
                ]);
            }

        } catch (\Exception $e) {
            Log::error('API connection test failed: ' . $e->getMessage());
            $raw = $e->getMessage();
            $shouldParse = str_contains($raw, 'API Error');
            $message = $shouldParse ? $this->parseExchangeError($raw) : $raw;
            return response()->json([
                'success' => false,
                'message' => $message
            ]);
        }
    }

    /**
     * Show edit form for exchange credentials
     */
    public function edit(UserExchange $exchange)
    {
        if ($exchange->user_id !== auth()->user()->getAccountOwner()->id) {
            abort(403, 'دسترسی غیرمجاز');
        }

        return view('exchanges.edit', compact('exchange'));
    }

    /**
     * Update exchange credentials
     */
    public function update(Request $request, UserExchange $exchange)
    {
        if ($exchange->user_id !== auth()->user()->getAccountOwner()->id) {
            abort(403, 'دسترسی غیرمجاز');
        }

        if (in_array($exchange->exchange_name, ['lighter', 'aster'], true)) {
            abort_unless(\App\Models\ExchangeAvailability::enabled($exchange->exchange_name), 404);
            $rules = $exchange->exchange_name === 'lighter' ? [
                'account_index' => ['required', 'regex:/^(0|[1-9][0-9]{0,18})$/'],
                'key_index' => ['required', 'integer', 'between:0,254'],
                'private_key' => ['nullable', 'regex:/^(0x)?(?:[0-9a-fA-F]{64}|[0-9a-fA-F]{80})$/'],
            ] : [
                'wallet_address' => ['required', 'regex:/^0x[0-9a-fA-F]{40}$/'],
                'signer_address' => ['required', 'regex:/^0x[0-9a-fA-F]{40}$/'],
                'private_key' => ['nullable', 'regex:/^(0x)?[0-9a-fA-F]{64}$/'],
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) return back()->withErrors($validator)->withInput($request->except(['private_key', 'api_secret', 'demo_api_secret']));
            $credentials = $validator->validated();
            if (empty($credentials['private_key'])) $credentials['private_key'] = $exchange->dex_credentials['private_key'] ?? null;
            if (! $credentials['private_key']) return back()->withErrors(['private_key' => 'کلید خصوصی API الزامی است.']);
            $exchange->update(['dex_credentials' => $credentials, 'is_active' => false, 'is_default' => false,
                'status' => 'pending', 'activation_requested_at' => now(), 'admin_notes' => null]);
            return redirect()->route('exchanges.index')->with('success', 'درخواست ویرایش ثبت شد و در انتظار بررسی است.');
        }

        $validator = Validator::make($request->all(), [
            'api_key' => 'nullable|string|min:8',
            'api_secret' => 'nullable|string|min:8',
            'api_passphrase' => 'nullable|string|max:255',
            'demo_api_key' => 'nullable|string|min:8',
            'demo_api_secret' => 'nullable|string|min:8',
            'demo_api_passphrase' => 'nullable|string|max:255',
            'reason' => 'nullable|string|max:500',
        ]);

        // Custom validation: user must provide either real or demo credentials (or both), or have existing credentials
        $validator->after(function ($validator) use ($request, $exchange) {
            $demoSupported = $exchange->supportsDemo();
            $hasRealCredentials = !empty($request->api_key) && !empty($request->api_secret);
            $hasDemoCredentials = $demoSupported && !empty($request->demo_api_key) && !empty($request->demo_api_secret);
            if ($exchange->exchange_name === 'weex') {
                if ($hasRealCredentials && !$request->filled('api_passphrase')) $validator->errors()->add('api_passphrase', 'Passphrase حساب واقعی WEEX الزامی است.');
                if ($hasDemoCredentials && !$request->filled('demo_api_passphrase')) $validator->errors()->add('demo_api_passphrase', 'Passphrase حساب دمو WEEX الزامی است.');
            }
            $hasExistingRealCredentials = $exchange->hasRealCredentials();
            $hasExistingDemoCredentials = $demoSupported && $exchange->hasDemoCredentials();

            if (!$demoSupported && (!empty($request->demo_api_key) || !empty($request->demo_api_secret))) {
                $validator->errors()->add('demo_credentials', 'Demo credentials are not supported for this exchange.');
            }
            
            // Check if user will have at least one set of credentials after update
            $willHaveRealCredentials = $hasRealCredentials || ($hasExistingRealCredentials && !$hasRealCredentials);
            $willHaveDemoCredentials = $hasDemoCredentials || ($hasExistingDemoCredentials && !$hasDemoCredentials);
            
            if (!$willHaveRealCredentials && !$willHaveDemoCredentials && !$hasRealCredentials && !$hasDemoCredentials) {
                $validator->errors()->add('credentials', 'حداقل یکی از اطلاعات حساب واقعی یا دمو باید وارد شود.');
            }
            
            // If real credentials are provided, both key and secret are required
            if ((!empty($request->api_key) && empty($request->api_secret)) || 
                (empty($request->api_key) && !empty($request->api_secret))) {
                $validator->errors()->add('api_credentials', 'در صورت وارد کردن اطلاعات حساب واقعی، هر دو فیلد کلید و رمز باید پر شوند.');
            }
            
            // If demo credentials are provided, both key and secret are required
            if ((!empty($request->demo_api_key) && empty($request->demo_api_secret)) || 
                (empty($request->demo_api_key) && !empty($request->demo_api_secret))) {
                $validator->errors()->add('demo_credentials', 'در صورت وارد کردن اطلاعات حساب دمو، هر دو فیلد کلید و رمز باید پر شوند.');
            }
        });

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        try {
            // Prepare update data - only include fields that user provided
            $updateData = [
                'is_active' => false,
                'is_default' => false,
                'status' => 'pending',
                'activation_requested_at' => now(),
                'user_reason' => $request->reason,
                'admin_notes' => null,
            ];

            // Only update real credentials if provided
            $hasRealCredentials = !empty($request->api_key) && !empty($request->api_secret);
            if ($hasRealCredentials) {
                $updateData['api_key'] = $request->api_key;
                $updateData['api_secret'] = $request->api_secret;
                $updateData['api_passphrase'] = $request->api_passphrase;
            }

            // Only update demo credentials if provided
            $hasDemoCredentials = !empty($request->demo_api_key) && !empty($request->demo_api_secret);
            if ($hasDemoCredentials) {
                $updateData['demo_api_key'] = $request->demo_api_key;
                $updateData['demo_api_secret'] = $request->demo_api_secret;
                $updateData['demo_api_passphrase'] = $request->demo_api_passphrase;
            }

            // Deactivate exchange and request new approval
            DB::transaction(function () use ($exchange, $updateData) {
                $exchange->update($updateData);
            });

            return redirect()->route('exchanges.index')
                ->with('success', 'درخواست به‌روزرسانی اطلاعات صرافی ارسال شد.');

        } catch (\Exception $e) {
            Log::error('Exchange update failed: ' . $e->getMessage());
            return back()->withErrors(['general' => 'خطا در به‌روزرسانی.'])->withInput();
        }
    }

    /**
     * Switch between demo and real mode
     */
    public function updateFees(Request $request, UserExchange $exchange)
    {
        $user = $request->user();
        abort_if($user->isInvestor() || $exchange->user_id !== $user->getAccountOwner()->id, 403);
        $fees = $request->validate([
            'maker_fee' => 'required|numeric|between:0,1|decimal:0,3',
            'taker_fee' => 'required|numeric|between:0,1|decimal:0,3',
        ]);
        $exchange->update($fees);
        \Illuminate\Support\Facades\Cache::forget('exchange-fees:' . $exchange->id);

        return back()->with('success', 'کارمزدهای صرافی ذخیره شد.');
    }

    public function switchMode(Request $request, UserExchange $exchange)
    {
        $user = auth()->user();
        if ($user->isInvestor()) {
            return response()->json([
                'success' => false,
                'message' => 'کاربر سرمایه‌گذار اجازه تغییر حالت دمو/واقعی را ندارد.',
                'is_demo_mode' => $exchange->is_demo_active
            ], 403);
        }

        $owner = $user->getAccountOwner();
        if ($exchange->user_id !== $owner->id) {
            return response()->json([
                'success' => false,
                'message' => 'دسترسی غیرمجاز',
                'is_demo_mode' => $exchange->is_demo_active
            ], 403);
        }

        if (!$exchange->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'صرافی فعال نیست',
                'is_demo_mode' => $exchange->is_demo_active
            ]);
        }

        $isDemoMode = $request->input('is_demo_mode');
        if ($isDemoMode && !$exchange->supportsDemo()) {
            return response()->json([
                'success' => false,
                'message' => 'Demo mode is not available for this exchange.',
                'is_demo_mode' => false,
            ], 422);
        }

        try {
            if ($isDemoMode) {
                $exchange->switchToDemo();
            } else {
                $exchange->switchToReal();
            }

            // Refresh the model to get the latest state from database
            $exchange->refresh();

            return response()->json([
                'success' => true,
                'is_demo_mode' => $exchange->is_demo_active
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'is_demo_mode' => $exchange->is_demo_active
            ]);
        }
    }

    /**
     * Enable hedge position mode for the given exchange
     */
    public function enableHedgeMode(UserExchange $exchange)
    {
        try {
            if ($exchange->user_id !== auth()->user()->getAccountOwner()->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'دسترسی غیرمجاز'
                ], 403);
            }

            if (!$exchange->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'صرافی فعال نیست'
                ]);
            }

            // Use proper factory that reads credentials and demo/real mode from the model
            $exchangeService = ExchangeFactory::createForUserExchange($exchange);
            $exchangeService->switchPositionMode(true, $exchange->user?->selected_market ?? auth()->user()->getAccountOwner()->selected_market ?? null);

            \Log::info('Hedge mode enabled on-demand', [
                'user_id' => auth()->id(),
                'exchange_id' => $exchange->id,
                'exchange_name' => $exchange->exchange_name
            ]);

            return response()->json([
                'success' => true,
                'message' => 'حالت معاملاتی به Hedge تغییر شد'
            ]);
        } catch (\Exception $e) {
            \Log::warning('Failed to enable hedge mode on-demand', [
                'user_id' => auth()->id(),
                'exchange_id' => $exchange->id ?? null,
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'خطا در تغییر حالت معاملاتی: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Cancel a pending activation/update request (user-initiated)
     */
    public function cancelRequest(UserExchange $exchange)
    {
        try {
            if ($exchange->user_id !== auth()->user()->getAccountOwner()->id) {
                abort(403, 'دسترسی غیرمجاز');
            }

            if ($exchange->status !== 'pending') {
                return back()->withErrors(['msg' => 'درخواستی برای لغو وجود ندارد یا قبلاً بررسی شده است.']);
            }

            DB::transaction(function () use ($exchange) {
                $exchange->update([
                    'status' => 'rejected',
                    'admin_notes' => 'لغو درخواست توسط کاربر',
                    'activation_requested_at' => null,
                    'is_active' => false,
                    'is_default' => false,
                ]);
            });

            return redirect()->route('exchanges.index')
                ->with('success', 'درخواست شما لغو شد.');

        } catch (\Exception $e) {
            Log::error('Exchange cancel request failed: ' . $e->getMessage());
            return back()->withErrors(['general' => 'خطا در لغو درخواست.']);
        }
    }
}
