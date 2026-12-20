<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserExchange;
use App\Services\Exchanges\ExchangeFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class UserManagementController extends Controller
{
    /**
     * Display list of pending users awaiting activation
     */
    public function pendingUsers()
    {
        $pendingUsers = User::inactive()
            ->latest('created_at')
            ->paginate(20);

        return view('admin.pending-users', compact('pendingUsers'));
    }

    /**
     * Display list of all users
     */
    public function allUsers()
    {
        $users = User::latest('created_at')
            ->paginate(20);

        return view('admin.all-users', compact('users'));
    }

    /**
     * Activate a user account
     */
    public function activateUser(Request $request, User $user)
    {
        try {
            if ($user->is_active) {
                return back()->withErrors(['msg' => 'این کاربر قبلاً فعال شده است.']);
            }

            $user->activate(auth()->id());

            return back()->with('success', "حساب کاربری {$user->email} با موفقیت فعال شد.");

        } catch (\Exception $e) {
            Log::error('User activation failed: ' . $e->getMessage());
            return back()->withErrors(['msg' => 'خطا در فعال‌سازی حساب کاربری.']);
        }
    }

    /**
     * Deactivate a user account
     */
    public function deactivateUser(Request $request, User $user)
    {
        try {
            if (!$user->is_active) {
                return back()->withErrors(['msg' => 'این کاربر قبلاً غیرفعال شده است.']);
            }

            // Don't allow deactivating yourself
            if ($user->id === auth()->id()) {
                return back()->withErrors(['msg' => 'شما نمی‌توانید حساب خود را غیرفعال کنید.']);
            }

            $user->update([
                'is_active' => false,
                'activated_at' => null,
                'activated_by' => null,
            ]);

            return back()->with('success', "حساب کاربری {$user->email} غیرفعال شد.");

        } catch (\Exception $e) {
            Log::error('User deactivation failed: ' . $e->getMessage());
            return back()->withErrors(['msg' => 'خطا در غیرفعال‌سازی حساب کاربری.']);
        }
    }

    /**
     * Delete a user account
     */
    public function deleteUser(Request $request, User $user)
    {
        try {
            // Don't allow deleting yourself
            if ($user->id === auth()->id()) {
                return back()->withErrors(['msg' => 'شما نمی‌توانید حساب خود را حذف کنید.']);
            }

            // Check if user has orders or trades
            $hasData = $user->orders()->exists() || 
                      $user->spotOrders()->exists() || 
                      $user->trades()->exists();

            if ($hasData) {
                return back()->withErrors(['msg' => 'این کاربر دارای سفارش یا معامله است و قابل حذف نیست.']);
            }

            $email = $user->email;
            $user->delete();

            return back()->with('success', "حساب کاربری {$email} حذف شد.");

        } catch (\Exception $e) {
            Log::error('User deletion failed: ' . $e->getMessage());
            return back()->withErrors(['msg' => 'خطا در حذف حساب کاربری.']);
        }
    }

    /**
     * API: Get pending users
     */
    public function apiPendingUsers(Request $request)
    {
        try {
            $limit = $request->input('limit', 20);
            
            $pendingUsers = User::inactive()
                ->select(['id', 'username', 'email', 'created_at'])
                ->latest('created_at')
                ->limit($limit)
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Pending users retrieved successfully',
                'data' => $pendingUsers
            ]);

        } catch (\Exception $e) {
            Log::error('API Get pending users failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to get pending users'
            ], 500);
        }
    }

    /**
     * API: Activate user
     */
    public function apiActivateUser(Request $request, User $user)
    {
        try {
            if ($user->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'User is already active'
                ], 400);
            }

            $user->activate($request->user()->id);

            return response()->json([
                'success' => true,
                'message' => 'User activated successfully',
                'data' => [
                    'id' => $user->id,
                    'email' => $user->email,
                    'is_active' => $user->is_active,
                    'activated_at' => $user->activated_at,
                    'activated_by' => $user->activated_by
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('API User activation failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to activate user'
            ], 500);
        }
    }

    /**
     * API: Deactivate user
     */
    public function apiDeactivateUser(Request $request, User $user)
    {
        try {
            if (!$user->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'User is already inactive'
                ], 400);
            }

            // Don't allow deactivating yourself
            if ($user->id === $request->user()->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot deactivate your own account'
                ], 400);
            }

            $user->update([
                'is_active' => false,
                'activated_at' => null,
                'activated_by' => null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'User deactivated successfully',
                'data' => [
                    'id' => $user->id,
                    'email' => $user->email,
                    'is_active' => $user->is_active
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('API User deactivation failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to deactivate user'
            ], 500);
        }
    }

    /**
     * Exchange Management Methods
     */
    
    /**
     * Display list of pending exchange activation requests
     */
    public function pendingExchanges()
    {
        $pendingExchanges = UserExchange::with(['user', 'activatedBy'])
            ->pending()
            ->latest('activation_requested_at')
            ->paginate(20);

        return view('admin.pending-exchanges', compact('pendingExchanges'));
    }

    /**
     * Display list of all user exchanges
     */
    public function allExchanges()
    {
        $exchanges = UserExchange::with(['user', 'activatedBy', 'deactivatedBy'])
            ->latest('created_at')
            ->paginate(20);

        return view('admin.all-exchanges', compact('exchanges'));
    }

    /**
     * Approve exchange activation request
     */
    public function approveExchange(Request $request, UserExchange $exchange)
    {
        try {
            if ($exchange->status !== 'pending') {
                return back()->withErrors(['msg' => 'این درخواست قبلاً بررسی شده است.']);
            }

            $validator = Validator::make($request->all(), [
                'admin_notes' => 'nullable|string|max:1000',
            ]);

            if ($validator->fails()) {
                return back()->withErrors($validator);
            }

            if (in_array($exchange->exchange_name, ['lighter', 'aster'], true)) {
                $valid = app(\App\Services\DecentralizedExchanges\ConnectionValidator::class)->validate($exchange);
                $exchange->update(['validation_results' => ['connection' => $valid], 'last_validation_at' => now()]);
                $exchange->activate(auth()->id(), $request->admin_notes, false);
                return back()->with('success', 'اتصال تأیید و حساب صرافی فعال شد.');
            }

            // Run validation and save results before activation
            try {
                $exchangeService = ExchangeFactory::create(
                    $exchange->exchange_name,
                    $exchange->api_key,
                    $exchange->api_secret,
                    false,
                    $exchange->api_passphrase
                );
                
                $validation = $exchangeService->validateAPIAccess();
                $exchange->updateValidationResults($validation);
                
                Log::info('Exchange validation completed during approval', [
                    'exchange_id' => $exchange->id,
                    'exchange_name' => $exchange->exchange_name,
                    'user_id' => $exchange->user_id,
                    'spot_access' => $validation['spot']['success'] ?? false,
                    'futures_access' => $validation['futures']['success'] ?? false,
                    'ip_access' => $validation['ip']['success'] ?? false
                ]);
            } catch (\Exception $validationError) {
                Log::warning('Validation failed during exchange approval, proceeding anyway', [
                    'exchange_id' => $exchange->id,
                    'error' => $validationError->getMessage()
                ]);
                // Continue with activation even if validation fails
                // Admin has already tested the connection manually
            }

            $exchange->activate(auth()->id(), $request->admin_notes);

            // Switch exchange to hedge mode after activation
            $hedgeModeWarning = '';
            try {
                $exchangeService = ExchangeFactory::createForUserExchange($exchange);
                $exchangeService->switchPositionMode(true, $exchange->user?->selected_market ?? null); // true for hedge mode
                
                Log::info('Successfully switched exchange to hedge mode during approval', [
                    'exchange_id' => $exchange->id,
                    'exchange_name' => $exchange->exchange_name,
                    'user_id' => $exchange->user_id
                ]);
            } catch (\Exception $e) {
                Log::warning('Failed to switch exchange to hedge mode during approval', [
                    'exchange_id' => $exchange->id,
                    'exchange_name' => $exchange->exchange_name,
                    'user_id' => $exchange->user_id,
                    'error' => $e->getMessage()
                ]);
                $hedgeModeWarning = ' (توجه: تنظیم Hedge Mode با مشکل مواجه شد)';
            }

            $userEmail = $exchange->user ? $exchange->user->email : 'کاربر حذف شده';
            return back()->with('success', "درخواست فعال‌سازی صرافی {$exchange->exchange_display_name} برای کاربر {$userEmail} تأیید شد{$hedgeModeWarning}.");

        } catch (\Exception $e) {
            Log::error('Exchange approval failed: ' . $e->getMessage());
            return back()->withErrors(['msg' => 'خطا در تأیید درخواست.']);
        }
    }

    /**
     * Reject exchange activation request
     */
    public function rejectExchange(Request $request, UserExchange $exchange)
    {
        try {
            if ($exchange->status !== 'pending') {
                return back()->withErrors(['msg' => 'این درخواست قبلاً بررسی شده است.']);
            }

            $validator = Validator::make($request->all(), [
                'admin_notes' => 'required|string|max:1000',
            ]);

            if ($validator->fails()) {
                return back()->withErrors($validator);
            }

            $exchange->reject(auth()->id(), $request->admin_notes);

            $userEmail = $exchange->user ? $exchange->user->email : 'کاربر حذف شده';
            return back()->with('success', "درخواست فعال‌سازی صرافی {$exchange->exchange_display_name} برای کاربر {$userEmail} رد شد.");

        } catch (\Exception $e) {
            Log::error('Exchange rejection failed: ' . $e->getMessage());
            return back()->withErrors(['msg' => 'خطا در رد درخواست.']);
        }
    }

    /**
     * Deactivate an active exchange
     */
    public function deactivateExchange(Request $request, UserExchange $exchange)
    {
        try {
            if (!$exchange->is_active) {
                return back()->withErrors(['msg' => 'این صرافی قبلاً غیرفعال شده است.']);
            }

            $validator = Validator::make($request->all(), [
                'admin_notes' => 'required|string|max:1000',
            ]);

            if ($validator->fails()) {
                return back()->withErrors($validator);
            }

            $exchange->deactivate(auth()->id(), $request->admin_notes);

            $userEmail = $exchange->user ? $exchange->user->email : 'کاربر حذف شده';
            return back()->with('success', "صرافی {$exchange->exchange_display_name} برای کاربر {$userEmail} غیرفعال شد.");

        } catch (\Exception $e) {
            Log::error('Exchange deactivation failed: ' . $e->getMessage());
            return back()->withErrors(['msg' => 'خطا در غیرفعال‌سازی صرافی.']);
        }
    }

    /**
     * Test exchange connection and validate API access
     */
    public function testExchangeConnection(Request $request, UserExchange $exchange)
    {
        $demo = $request->input('test_type', 'real') === 'demo';
        if (in_array($exchange->exchange_name, ['lighter', 'aster'], true)) {
            $valid = !$demo && app(\App\Services\DecentralizedExchanges\ConnectionValidator::class)->validate($exchange);
        } else {
            $key = $demo ? $exchange->demo_api_key : $exchange->api_key;
            $secret = $demo ? $exchange->demo_api_secret : $exchange->api_secret;
            $passphrase = $demo ? $exchange->demo_api_passphrase : $exchange->api_passphrase;
            try {
                $valid = !empty($key) && !empty($secret) && (!$demo || $exchange->supportsDemo())
                    && app(\App\Services\Exchanges\ExchangeConnectionTester::class)->test($exchange->exchange_name, $key, $secret, $demo, $passphrase);
            } catch (\Throwable $exception) {
                $valid = false;
            }
        }

        return response()->json([
            'success' => $valid,
            'overall_success' => $valid,
            'message' => $valid ? 'اتصال موفق بود.' : 'تست اتصال ناموفق بود.',
        ]);
    }
}
