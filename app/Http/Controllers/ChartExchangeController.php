<?php

namespace App\Http\Controllers;

use App\Models\UserAccountSetting;
use App\Services\Exchanges\ExchangeFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChartExchangeController extends Controller
{
    protected function exchange(Request $request)
    {
        abort_unless(strtolower((string) $request->user()->email) === 'hesssan3506@gmail.com', 403);
        $exchange = $request->user()->getCurrentExchange();
        return $exchange && $exchange->is_active && $exchange->futures_access ? $exchange : null;
    }

    private function key($exchange): string
    {
        return 'chart_exchange_connected_'.$exchange->id;
    }

    private function rows(array $response): array
    {
        if (!isset($response['list']) || !is_array($response['list'])) {
            throw new \RuntimeException('Invalid exchange response');
        }
        return $response['list'];
    }

    protected function activity($exchange): array
    {
        $service = ExchangeFactory::createForUserExchange($exchange);
        $positions = $this->rows($service->getPositions());
        $orders = $this->rows($service->getOpenOrders());
        $positions = array_values(array_filter($positions, static fn ($position) => abs((float) ($position['size'] ?? $position['positionAmt'] ?? $position['positionSize'] ?? $position['availableAmt'] ?? 0)) > 0));
        return ['orders' => $orders, 'positions' => $positions];
    }

    private function snapshot($exchange): array
    {
        $activity = $this->activity($exchange);
        $service = ExchangeFactory::createForUserExchange($exchange);
        $wallet = $this->rows($service->getWalletBalance('UNIFIED', 'USDT'));
        $account = $wallet[0] ?? [];
        $coin = collect($account['coin'] ?? [])->first(fn ($item) => strtoupper((string) ($item['coin'] ?? $item['asset'] ?? '')) === 'USDT') ?? [];
        $balance = $account['availableBalance'] ?? $account['totalAvailableBalance'] ?? $coin['availableToWithdraw'] ?? $account['availableMargin'] ?? $account['available'] ?? null;
        if ($balance === null || !is_numeric($balance)) {
            throw new \RuntimeException('Available balance unavailable');
        }
        return ['balance' => max(0, (float) $balance)] + $activity;
    }

    public function show(Request $request)
    {
        $exchange = $this->exchange($request);
        $connected = $exchange && UserAccountSetting::getUserSetting($request->user()->id, $this->key($exchange), false, (bool) $exchange->is_demo_active);
        if (!$connected) {
            return response()->json(['available' => (bool) $exchange, 'connected' => false, 'balance' => 1000, 'orders' => [], 'positions' => []]);
        }
        try {
            return response()->json(['available' => true, 'connected' => true, 'exchange' => $exchange->exchange_name] + $this->snapshot($exchange));
        } catch (\Throwable $exception) {
            Log::warning('Chart exchange snapshot failed', ['exception' => $exception->getMessage()]);
            return response()->json(['available' => true, 'connected' => true, 'error' => 'دریافت اطلاعات صرافی ناموفق بود.'], 503);
        }
    }

    public function update(Request $request)
    {
        $exchange = $this->exchange($request);
        $data = $request->validate(['connected' => ['required', 'boolean']]);
        if (!$exchange) {
            return response()->json(['message' => 'ابتدا صرافی فعال ثبت کنید.'], 422);
        }
        $currentlyConnected = (bool) UserAccountSetting::getUserSetting($request->user()->id, $this->key($exchange), false, (bool) $exchange->is_demo_active);
        if ((bool) $data['connected'] !== $currentlyConnected) {
            $hasInternalOrders = \Illuminate\Support\Facades\DB::table('chart_simulated_orders as orders')
                ->join('chart_simulated_accounts as accounts', 'accounts.id', '=', 'orders.account_id')
                ->where('accounts.user_id', $request->user()->id)->where('orders.status', 'open')->exists();
            if ($hasInternalOrders) {
                return response()->json(['message' => 'ابتدا سفارش‌های در انتظار و معاملات باز حساب داخلی را تعیین تکلیف کنید.'], 409);
            }
            try {
                $activity = $data['connected'] ? $this->snapshot($exchange) : $this->activity($exchange);
                if ($activity['orders'] || $activity['positions']) {
                    return response()->json(['message' => 'ابتدا وضعیت سفارش‌های در انتظار و معاملات باز حساب را مشخص کنید.'], 422);
                }
            } catch (\Throwable $exception) {
                Log::warning('Chart exchange connection failed', ['exception' => $exception->getMessage()]);
                return response()->json(['message' => 'بررسی حساب صرافی ناموفق بود.'], 503);
            }
        }
        UserAccountSetting::setUserSetting($request->user()->id, $this->key($exchange), (bool) $data['connected'], 'boolean', (bool) $exchange->is_demo_active);
        return $this->show($request);
    }
}
