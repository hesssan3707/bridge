<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserExchange;
use App\Services\Exchanges\ExchangeFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ExchangeController extends Controller
{
    public function index()
    {
        $exchanges = UserExchange::forUser(auth()->id())->get();
        
        // Hide sensitive fields for investors
        if (auth()->user()->isInvestor()) {
            $exchanges->each(function($exchange) {
                $exchange->makeHidden(['api_key', 'api_secret', 'demo_api_key', 'demo_api_secret', 'password']);
            });
        }
        
        return response()->json(['success' => true, 'data' => $exchanges]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'exchange_name' => ['required', 'string', \Illuminate\Validation\Rule::in(ExchangeFactory::getSupportedExchanges())],
            'api_key' => 'required|string',
            'api_secret' => 'required|string',
            'api_passphrase' => 'required_if:exchange_name,weex|nullable|string|max:255',
            'password' => 'nullable|string',
        ]);

        $exchange = UserExchange::create([
            'user_id' => auth()->id(),
            'exchange_name' => $validated['exchange_name'],
            'api_key' => $validated['api_key'],
            'api_secret' => $validated['api_secret'],
            'api_passphrase' => $validated['api_passphrase'] ?? null,
            'password' => $validated['password'] ?? null,
            'is_active' => false,
        ]);

        return response()->json(['success' => true, 'message' => 'Exchange created successfully.', 'data' => $exchange]);
    }

    public function update(Request $request, UserExchange $exchange)
    {
        if ($exchange->user_id !== auth()->user()->getAccountOwner()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'api_key' => 'nullable|string|min:8',
            'api_secret' => 'nullable|string|min:8',
            'api_passphrase' => 'nullable|string|max:255',
            'demo_api_key' => 'nullable|string|min:8',
            'demo_api_secret' => 'nullable|string|min:8',
            'demo_api_passphrase' => 'nullable|string|max:255',
            'password' => 'nullable|string',
        ]);

        // Custom validation: ensure complete credential pairs and at least one set exists
        $hasRealCredentials = !empty($validated['api_key']) && !empty($validated['api_secret']);
        $hasDemoCredentials = !empty($validated['demo_api_key']) && !empty($validated['demo_api_secret']);
        if ($exchange->exchange_name === 'weex' && (($hasRealCredentials && empty($validated['api_passphrase'])) || ($hasDemoCredentials && empty($validated['demo_api_passphrase'])))) {
            return response()->json(['success' => false, 'message' => 'A passphrase is required for WEEX credentials.'], 422);
        }
        $hasExistingRealCredentials = $exchange->hasRealCredentials();
        $hasExistingDemoCredentials = $exchange->hasDemoCredentials();

        // Check if user will have at least one set of credentials after update
        $willHaveRealCredentials = $hasRealCredentials || ($hasExistingRealCredentials && !$hasRealCredentials);
        $willHaveDemoCredentials = $hasDemoCredentials || ($hasExistingDemoCredentials && !$hasDemoCredentials);

        if (!$willHaveRealCredentials && !$willHaveDemoCredentials && !$hasRealCredentials && !$hasDemoCredentials) {
            return response()->json([
                'success' => false,
                'message' => 'At least one set of credentials (real or demo) must be provided.',
                'errors' => ['credentials' => ['At least one set of credentials (real or demo) must be provided.']]
            ], 422);
        }

        // Validate credential pairs
        if ((!empty($validated['api_key']) && empty($validated['api_secret'])) || 
            (empty($validated['api_key']) && !empty($validated['api_secret']))) {
            return response()->json([
                'success' => false,
                'message' => 'Both API key and secret are required for real account credentials.',
                'errors' => ['api_credentials' => ['Both API key and secret are required for real account credentials.']]
            ], 422);
        }

        if ((!empty($validated['demo_api_key']) && empty($validated['demo_api_secret'])) || 
            (empty($validated['demo_api_key']) && !empty($validated['demo_api_secret']))) {
            return response()->json([
                'success' => false,
                'message' => 'Both API key and secret are required for demo account credentials.',
                'errors' => ['demo_credentials' => ['Both API key and secret are required for demo account credentials.']]
            ], 422);
        }

        try {
            // Prepare update data - only include fields that user provided
            $updateData = [];

            // Only update real credentials if provided
            if ($hasRealCredentials) {
                $updateData['api_key'] = $validated['api_key'];
                $updateData['api_secret'] = $validated['api_secret'];
                $updateData['api_passphrase'] = $validated['api_passphrase'] ?? null;
            }

            // Only update demo credentials if provided
            if ($hasDemoCredentials) {
                $updateData['demo_api_key'] = $validated['demo_api_key'];
                $updateData['demo_api_secret'] = $validated['demo_api_secret'];
                $updateData['demo_api_passphrase'] = $validated['demo_api_passphrase'] ?? null;
            }

            // Always update password if provided
            if (isset($validated['password'])) {
                $updateData['password'] = $validated['password'];
            }

            $exchange->update($updateData);

            return response()->json(['success' => true, 'message' => 'Exchange updated successfully.', 'data' => $exchange]);

        } catch (\Exception $e) {
            Log::error('API Exchange update failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update exchange credentials.'
            ], 500);
        }
    }

    public function destroy(UserExchange $exchange)
    {
        if ($exchange->user_id !== auth()->user()->getAccountOwner()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $exchange->delete();

        return response()->json(['success' => true, 'message' => 'Exchange deleted successfully.']);
    }

    public function switchTo(UserExchange $exchange)
    {
        if ($exchange->user_id !== auth()->user()->getAccountOwner()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            if (in_array($exchange->exchange_name, ['lighter', 'aster'], true)) {
                if (! $exchange->is_active) {
                    return response()->json(['success' => false, 'message' => 'Exchange account is not active.'], 422);
                }
                if (auth()->user()->isInvestor()) {
                    auth()->user()->update(['current_exchange_id' => $exchange->id]);
                } else {
                    \Illuminate\Support\Facades\DB::transaction(fn () => $exchange->makeDefault());
                }
                return response()->json(['success' => true, 'message' => "Switched to {$exchange->exchange_name} successfully."]);
            }
            $exchange->update(['is_active' => true]);
            if (auth()->user()->isInvestor()) {
                auth()->user()->update(['current_exchange_id' => $exchange->id]);
            } else {
                \Illuminate\Support\Facades\DB::transaction(fn () => $exchange->makeDefault());
            }
            
            // Switch to hedge mode after making exchange default
            try {
                $exchangeService = \App\Services\Exchanges\ExchangeFactory::createForUserExchange($exchange);
                $selectedMarket = auth()->user()->getAccountOwner()->selected_market ?? null;
                $exchangeService->switchPositionMode(true, $selectedMarket);
                \Illuminate\Support\Facades\Log::info('Hedge mode activated during API exchange switch', [
                    'user_id' => auth()->id(),
                    'exchange_id' => $exchange->id,
                    'exchange_name' => $exchange->exchange_name
                ]);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::warning('Failed to activate hedge mode during API exchange switch', [
                    'user_id' => auth()->id(),
                    'exchange_id' => $exchange->id,
                    'exchange_name' => $exchange->exchange_name,
                    'error' => $e->getMessage()
                ]);
                // Continue with exchange switch even if hedge mode fails
            }
            
            $message = "Switched to {$exchange->exchange_name} successfully.";
            
            return response()->json(['success' => true, 'message' => $message]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Exchange switch failed in API', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Failed to switch exchange or set hedge mode.'], 500);
        }
    }

    public function testConnection(Request $request, UserExchange $exchange)
    {
        if ($exchange->user_id !== auth()->user()->getAccountOwner()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $testType = $request->input('test_type', 'real');
        if (in_array($exchange->exchange_name, ['lighter', 'aster'], true)) {
            $valid = $testType !== 'demo' && app(\App\Services\DecentralizedExchanges\ConnectionValidator::class)->validate($exchange);
            return response()->json(['success' => $valid, 'message' => $valid ? 'Connection successful.' : 'Connection failed.']);
        }
        
        // Determine which credentials to use
        if ($testType === 'demo') {
            if (!$exchange->hasDemoCredentials()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Demo credentials are not configured for this exchange.'
                ], 400);
            }
            $apiKey = $exchange->demo_api_key;
            $apiSecret = $exchange->demo_api_secret;
            $apiPassphrase = $exchange->demo_api_passphrase;
            $credentialType = 'demo';
        } else {
            if (!$exchange->hasRealCredentials()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Real credentials are not configured for this exchange.'
                ], 400);
            }
            $apiKey = $exchange->api_key;
            $apiSecret = $exchange->api_secret;
            $apiPassphrase = $exchange->api_passphrase;
            $credentialType = 'real';
        }

        try {
            $isDemo = ($testType === 'demo');
            $connected = app(\App\Services\Exchanges\ExchangeConnectionTester::class)->test($exchange->exchange_name, $apiKey, $apiSecret, $isDemo, $apiPassphrase);
            if ($connected) {
                return response()->json([
                    'success' => true, 
                    'message' => "Connection successful using {$credentialType} credentials."
                ]);
            } else {
                return response()->json([
                    'success' => false, 
                    'message' => "Connection failed: Could not retrieve balance using {$credentialType} credentials."
                ]);
            }
        } catch (\Exception $e) {
            Log::error("Exchange {$credentialType} connection test failed: " . $e->getMessage());
            return response()->json([
                'success' => false, 
                'message' => "Connection failed using {$credentialType} credentials: " . $e->getMessage()
            ], 500);
        }
    }
}
