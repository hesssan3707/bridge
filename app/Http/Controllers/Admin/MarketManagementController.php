<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ManagedMarket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MarketManagementController extends Controller
{
    public function index(): View
    {
        $markets = ManagedMarket::query()->orderBy('id')->get();

        return view('admin.markets.index', [
            'markets' => $markets,
            'activeCount' => $markets->where('is_active', true)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'symbol' => strtoupper(trim((string) $request->input('symbol', ''))),
        ]);

        $validated = $request->validate([
            'symbol' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z0-9]{2,16}USDT$/',
                'unique:markets,symbol',
            ],
        ], [
            'symbol.regex' => 'نماد باید قرارداد خطی USDT در قالبی مانند BTCUSDT باشد.',
            'symbol.unique' => 'این بازار قبلاً به فهرست اضافه شده است.',
        ]);

        ManagedMarket::query()->create([
            'symbol' => $validated['symbol'],
            'is_active' => true,
        ]);

        return redirect()->route('admin.markets')->with('success', "بازار {$validated['symbol']} اضافه و فعال شد.");
    }

    public function toggle(ManagedMarket $market): RedirectResponse
    {
        if ($market->is_active && $this->isUsed($market)) {
            return back()->with('error', 'این بازار توسط کاربران استفاده می‌شود و قابل غیرفعال‌سازی نیست.');
        }
        $market->is_active = !$market->is_active;
        $market->save();

        $status = $market->is_active ? 'فعال' : 'غیرفعال';

        return back()->with('success', "وضعیت {$market->symbol} به {$status} تغییر کرد.");
    }

    public function destroy(ManagedMarket $market): RedirectResponse
    {
        if ($this->isUsed($market)) {
            return back()->with('error', 'این بازار توسط کاربران استفاده می‌شود و قابل حذف نیست.');
        }
        $symbol = $market->symbol;
        $market->delete();

        return back()->with('success', "بازار {$symbol} از فهرست مدیریت حذف شد. تاریخچهٔ کندل‌های ذخیره‌شده باقی می‌ماند.");
    }

    private function isUsed(ManagedMarket $market): bool
    {
        return \App\Models\User::where('selected_market', $market->symbol)->exists()
            || \App\Models\Order::where('symbol', $market->symbol)->whereIn('status', ['pending', 'filled'])->exists()
            || \App\Models\SpotOrder::where('symbol', $market->symbol)->whereIn('status', ['New', 'PartiallyFilled'])->exists()
            || \App\Models\Trade::where('symbol', $market->symbol)->whereNull('closed_at')->exists();
    }
}
