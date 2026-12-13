@extends('layouts.app')

@section('title', 'New Order')

@push('styles')
<style>
    .page-container {
        display: flex;
        flex-wrap: wrap;
        gap: 20px;
        max-width: 1200px;
        margin: auto;
    }
    .form-container {
        flex: 1;
        min-width: 300px;
        max-width: 800px;
        margin: auto;
    }
    .market-chart-container {
        flex: 1;
        min-width: 300px;
        margin-bottom: 20px; /* Space between chart and form fields */
    }
    .market-chart-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        margin-bottom: 10px;
        color: #e2e8f0;
    }
    .market-chart-status {
        display: inline-block;
        margin-inline-start: 10px;
        color: #94a3b8;
        font-size: 12px;
    }
    .market-chart-timeframes {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }
    .market-chart-timeframes button {
        padding: 5px 10px;
        border: 1px solid #334155;
        border-radius: 6px;
        background: #172033;
        color: #cbd5e1;
        cursor: pointer;
        font-size: 12px;
    }
    .market-chart-timeframes button:hover,
    .market-chart-timeframes button.active {
        border-color: #38bdf8;
        background: #0c4a6e;
        color: #f8fafc;
    }
    #market-candlestick-chart {
        width: 100%;
        height: 400px;
        min-width: 0;
        overflow: hidden;
        border: 1px solid #263449;
        border-radius: 8px;
        background: #0f172a;
    }
    .market-chart-empty {
        position: absolute;
        inset: 0;
        z-index: 3;
        display: flex;
        align-items: center;
        justify-content: center;
        pointer-events: none;
        color: #94a3b8;
        text-align: center;
    }
    .market-chart-empty svg { width: 64px; height: 64px; fill: none; stroke: currentColor; stroke-width: 1.5; stroke-linecap: round; stroke-linejoin: round; }
    .market-chart-empty[hidden] {
        display: none;
    }
    .container {
        width: 100%;
        padding:20px;
        box-sizing: border-box;
    }
    h2 {
        text-align: center;
        margin-bottom: 20px;
    }
    .form-group {
        margin-bottom: 15px;
    }
    label {
        display: block;
        font-weight: 400;
        color: #ffffff;
        height: 32px;
    }
    input {
        width: 100%;
        padding: 12px;
        border: 1px solid #ccc;
        border-radius: 8px;
        font-size: 14px;
        box-sizing: border-box;
        transition: border-color 0.3s, box-shadow 0.3s;
    }
    input:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 8px rgba(0,123,255,0.25);
        outline: none;
    }
    input[type=number] {
        direction: ltr;
        text-align: left;
    }
    select {
        width: 100%;
        padding: 12px;
        border: 1px solid #ddd;
        border-radius: 5px;
        font-size: 16px;
        background-color: white;
        color: #333;
    }
    select:focus {
        border-color: var(--primary-color);
        outline: none;
    }
    .submit-form-button {
        width: 100%;
        padding: 14px;
        background: linear-gradient(90deg, var(--primary-color), var(--primary-hover));
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 16px;
        font-weight: bold;
        margin-top: 20px;
        cursor: pointer;
        transition: opacity 0.3s;
    }
    .submit-form-button:hover {
        opacity: 0.9;
    }
    .alert {
        padding: 15px;
        margin-bottom: 20px;
        border-radius: 8px;
        text-align: center;
        font-size: 16px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    }
    .alert-success {
        background-color: #d1e7dd;
        color: #0f5132;
    }
    .alert-danger {
        background-color: #f8d7da;
        color: #721c24;
    }
    .alert-warning {
        background-color: #fff3cd;
        color: #856404;
    }
    .invalid-feedback { color: #f00; font-size: 14px; margin-top: 5px; display: block; }

    .form-row {
        display: flex;
        gap: 15px;
    }

    @media (max-width: 768px) {
        .page-container {
            flex-direction: column;
            align-items: center;
        }
        .form-row {
            gap: 10px;
        }
        .container {
            padding: 10px;
        }
    }
    .goals-header {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 12px;
        flex-wrap: wrap;
    }
    .goals-logo {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: radial-gradient(circle at 30% 30%, #facc15, #f97316);
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        border: none;
        transform: scale(1);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
        box-shadow: 0 0 0 0 rgba(250,204,21,0.4);
    }
    .goals-logo:focus-visible {
        outline: none;
        box-shadow: 0 0 0 3px rgba(250,204,21,0.25), 0 0 0 7px rgba(250,204,21,0.14);
    }
    .goals-logo:hover {
        transform: scale(1.08);
        box-shadow: 0 0 0 6px rgba(250,204,21,0.18);
    }
    .goals-logo-icon {
        width: 16px;
        height: 16px;
        color: #0f172a;
    }
    .goals-modal-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15,23,42,0.72);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 1050;
        padding: 16px;
    }
    .goals-modal-backdrop.show {
        display: flex;
        animation: goalsFadeIn 0.2s ease-out;
    }
    .goals-modal {
        width: 100%;
        max-width: 420px;
        background: radial-gradient(circle at top, rgba(59,130,246,0.16), rgba(15,23,42,0.96));
        border-radius: 18px;
        border: 1px solid rgba(148,163,184,0.35);
        box-shadow:
            0 22px 60px rgba(15,23,42,0.7),
            0 0 0 1px rgba(15,23,42,0.8);
        padding: 20px 18px 18px;
        transform: scale(0.82);
        opacity: 0;
        transition: transform 0.22s ease-out, opacity 0.22s ease-out;
    }
    .goals-modal.show {
        transform: scale(1);
        opacity: 1;
    }
    .goals-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        margin-bottom: 12px;
    }
    .goals-modal-title {
        font-size: 15px;
        font-weight: 600;
        color: #e5e7eb;
    }
    .goals-modal-subtitle {
        font-size: 12px;
        color: #9ca3af;
        margin-top: 2px;
    }
    .goals-modal-close {
        border: none;
        background: transparent;
        color: #9ca3af;
        cursor: pointer;
        padding: 4px;
        border-radius: 999px;
        transition: background 0.18s ease, color 0.18s ease;
    }
    .goals-modal-close:hover {
        background: rgba(55,65,81,0.6);
        color: #e5e7eb;
    }
    .goals-progress-group {
        display: grid;
        grid-template-columns: 1fr;
        gap: 12px;
        margin-top: 4px;
    }
    .goals-progress-item {
        padding: 10px 12px;
        border-radius: 12px;
        background: rgba(15,23,42,0.85);
        border: 1px solid rgba(55,65,81,0.7);
    }
    .goals-progress-header {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        margin-bottom: 6px;
    }
    .goals-progress-label {
        font-size: 13px;
        font-weight: 500;
        color: #e5e7eb;
    }
    .goals-progress-value {
        font-size: 12px;
        color: #9ca3af;
    }
    .goals-progress-bar {
        position: relative;
        width: 100%;
        height: 6px;
        border-radius: 999px;
        background: rgba(31,41,55,0.9);
        overflow: hidden;
    }
    .goals-progress-fill {
        position: absolute;
        top: 0;
        bottom: 0;
        left: 0;
        width: 0;
        border-radius: inherit;
        background: linear-gradient(90deg, #22c55e, #a3e635);
        transition: width 0.25s ease-out;
    }
    .goals-progress-fill.loss {
        left: auto;
        right: 0;
        background: linear-gradient(90deg, #f97373, #fb7185);
    }
    .goals-progress-footer {
        margin-top: 6px;
        font-size: 11px;
        color: #6b7280;
        display: flex;
        justify-content: space-between;
    }
    .goals-progress-footer span:last-child {
        text-align: left;
    }
    #ban-countdown {
        direction: ltr;
        unicode-bidi: embed;
        display: inline-block;
    }
    @media (max-width: 480px) {
        .goals-modal {
            max-width: 100%;
            padding-inline: 16px;
        }
        #market-candlestick-chart {
            height: 320px;
        }
    }
    @keyframes goalsFadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }
</style>
@endpush

@section('content')
<div class="page-container">
    <div class="form-container">
        <div class="glass-card container">
    <div class="goals-header">
        @if(isset($user) && $user->future_strict_mode && $selectedMarket)
            <h2>ثبت سفارش جدید - {{ $selectedMarket }}</h2>
        @else
            <h2>ثبت سفارش جدید</h2>
        @endif
        @if(isset($user) && $user->future_strict_mode && (isset($weeklyProfitLimit, $weeklyLossLimit, $monthlyProfitLimit, $monthlyLossLimit)))
            @php
                $hasWeeklyTargets = ($weeklyProfitLimit !== null && $weeklyLossLimit !== null);
                $hasMonthlyTargets = ($monthlyProfitLimit !== null && $monthlyLossLimit !== null);
            @endphp
            @if($hasWeeklyTargets || $hasMonthlyTargets)
                <button type="button" class="goals-logo" id="openGoalsModalBtn" aria-label="اهداف هفتگی و ماهانه">
                    <svg viewBox="0 0 24 24" class="goals-logo-icon" aria-hidden="true">
                        <path d="M12 2c3.87 0 7 3.13 7 7 0 3.6-2.72 6.57-6.2 6.96V20h2.2c.55 0 1 .45 1 1s-.45 1-1 1H9c-.55 0-1-.45-1-1s.45-1 1-1h2.2v-4.04C7.72 15.57 5 12.6 5 9c0-3.87 3.13-7 7-7zm0 2c-2.76 0-5 2.24-5 5s2.24 5 5 5 5-2.24 5-5-2.24-5-5-5zm0 2.2a2.8 2.8 0 1 1 0 5.6 2.8 2.8 0 0 1 0-5.6z"></path>
                    </svg>
                </button>
            @endif
        @endif
    </div>
    <div class="market-chart-container">
        <div class="market-chart-toolbar">
            <div>
                <strong id="market-chart-symbol">{{ $currentSymbol }}</strong>
                <span id="market-chart-status" class="market-chart-status" role="status" aria-live="polite"></span>
            </div>
            <div id="market-chart-timeframes" class="market-chart-timeframes" role="group" aria-label="بازه زمانی نمودار"></div>
        </div>
        <div style="position: relative">
        <div
            id="market-candlestick-chart"
            data-endpoint="{{ route('futures.market-chart-data') }}"
            data-default-interval="{{ $tvDefaultInterval ?? '5' }}"
        ></div>
        <div id="market-chart-empty" class="market-chart-empty" role="img" aria-label="داده‌ای برای نمودار موجود نیست" hidden><svg viewBox="0 0 48 48" aria-hidden="true"><rect x="6" y="9" width="36" height="30" rx="4"/><path d="M6 16h36M14 25h5M29 25h5M16 33h16M10 6l28 36"/></svg></div>
        </div>
    </div>

    @include('partials.exchange-access-check')

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if(!auth()->user()?->isInvestor())
        @if(isset($marketRiskLevel) && $marketRiskLevel === 'critical' && $marketRiskMessage)
            <div class="alert alert-warning">
                {{ $marketRiskMessage }}
            </div>
        @endif

        @if(isset($activeBan) && $activeBan)
            @php
                $sec = isset($banRemainingSeconds) ? (int)$banRemainingSeconds : 0;
                $days = intdiv($sec, 86400);
                $hrs = intdiv($sec % 86400, 3600);
                $mins = intdiv($sec % 3600, 60);
                $initialCountdownText = $days > 0
                    ? sprintf('%d : %02d : %02d', $days, $hrs, $mins)
                    : sprintf('%02d : %02d', $hrs, $mins);
            @endphp
            <div class="alert alert-warning" id="ban-alert">
                {{ $banMessage ?? 'مدیریت ریسک فعال است.' }}
                <span id="ban-countdown" dir="ltr">{{ $sec > 0 ? $initialCountdownText : '' }}</span>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger">
                @php $hedgeHintDetected = false; @endphp
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                    @php
                        // Broaden detection for position mode related errors (Persian & English variants)
                        $msgLower = strtolower($error);
                        $hedgeKeywords = [
                            'حالت معاملاتی',
                            'حالت موقعیت',
                            'دوطرفه',
                            'یک‌طرفه',
                            'یک طرفه', // alternate typing
                            'hedge',
                            'one-way',
                            'position mode',
                            'position side does not match',
                            'positionidx',
                            'idx not match'
                        ];
                        foreach ($hedgeKeywords as $kw) {
                            if (strpos($msgLower, strtolower($kw)) !== false || strpos($error, $kw) !== false) {
                                $hedgeHintDetected = true;
                                break;
                            }
                        }
                    @endphp
                @endforeach
                @php $exchangeAccess = request()->attributes->get('exchange_access'); @endphp
                @if(!empty($exchangeAccess['current_exchange']) && $hedgeHintDetected)
                    <div class="mt-2">
                        <button type="button" class="btn btn-sm btn-primary" id="enable-hedge-btn" data-exchange-id="{{ $exchangeAccess['current_exchange']->id }}">
                            تغییر حالت به Hedge
                        </button>
                    </div>
                @endif
            </div>
        @endif
    @endif

    @if(isset($user) && $user->future_strict_mode)
        @php
            $hasWeeklyTargets = isset($weeklyProfitLimit, $weeklyLossLimit) && $weeklyProfitLimit !== null && $weeklyLossLimit !== null;
            $hasMonthlyTargets = isset($monthlyProfitLimit, $monthlyLossLimit) && $monthlyProfitLimit !== null && $monthlyLossLimit !== null;
            $weeklyPnl = isset($weeklyPnlPercent) ? (float)$weeklyPnlPercent : 0.0;
            $monthlyPnl = isset($monthlyPnlPercent) ? (float)$monthlyPnlPercent : 0.0;
            $weeklyProfitFill = 0.0;
            $weeklyLossFill = 0.0;
            if ($weeklyPnl > 0 && $hasWeeklyTargets && $weeklyProfitLimit > 0) {
                $weeklyProfitFill = max(0, min(100, ($weeklyPnl / $weeklyProfitLimit) * 100));
            } elseif ($weeklyPnl < 0 && $hasWeeklyTargets && $weeklyLossLimit > 0) {
                $weeklyLossFill = max(0, min(100, (abs($weeklyPnl) / $weeklyLossLimit) * 100));
            }
            $monthlyProfitFill = 0.0;
            $monthlyLossFill = 0.0;
            if ($monthlyPnl > 0 && $hasMonthlyTargets && $monthlyProfitLimit > 0) {
                $monthlyProfitFill = max(0, min(100, ($monthlyPnl / $monthlyProfitLimit) * 100));
            } elseif ($monthlyPnl < 0 && $hasMonthlyTargets && $monthlyLossLimit > 0) {
                $monthlyLossFill = max(0, min(100, (abs($monthlyPnl) / $monthlyLossLimit) * 100));
            }
        @endphp

        <div id="goalsModalBackdrop" class="goals-modal-backdrop" style="display:none;">
            <div class="goals-modal" id="goalsModalBox">
                <div class="goals-modal-header">
                    <div>
                        <div class="goals-modal-title">اهداف سود و ضرر</div>
                    </div>
                    <button type="button" class="goals-modal-close" id="closeGoalsModalBtn" aria-label="بستن">
                        <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
                            <path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                        </svg>
                    </button>
                </div>
                <div class="goals-progress-group">
                    @if($hasWeeklyTargets)
                        <div class="goals-progress-item">
                            <div class="goals-progress-header">
                                <div class="goals-progress-label">اهداف هفتگی</div>
                                <div class="goals-progress-value">
                                    {{ number_format($weeklyPnl, 1) }}%
                                </div>
                            </div>
                            <div class="goals-progress-bar">
                                @if($weeklyPnl >= 0)
                                    <div class="goals-progress-fill" style="width: {{ $weeklyProfitFill }}%;"></div>
                                @else
                                    <div class="goals-progress-fill loss" style="width: {{ $weeklyLossFill }}%;"></div>
                                @endif
                            </div>
                            <div class="goals-progress-footer">
                                <span>سود هدف: +{{ number_format($weeklyProfitLimit, 0) }}%</span>
                                <span>حد ضرر: -{{ number_format($weeklyLossLimit, 0) }}%</span>
                            </div>
                        </div>
                    @endif
                    @if($hasMonthlyTargets)
                        <div class="goals-progress-item">
                            <div class="goals-progress-header">
                                <div class="goals-progress-label">اهداف ماهانه</div>
                                <div class="goals-progress-value">
                                    {{ number_format($monthlyPnl, 1) }}%
                                </div>
                            </div>
                            <div class="goals-progress-bar">
                                @if($monthlyPnl >= 0)
                                    <div class="goals-progress-fill" style="width: {{ $monthlyProfitFill }}%;"></div>
                                @else
                                    <div class="goals-progress-fill loss" style="width: {{ $monthlyLossFill }}%;"></div>
                                @endif
                            </div>
                            <div class="goals-progress-footer">
                                <span>سود هدف: +{{ number_format($monthlyProfitLimit, 0) }}%</span>
                                <span>حد ضرر: -{{ number_format($monthlyLossLimit, 0) }}%</span>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <form action="{{ route('futures.order.store') }}" method="POST" id="order-form">
        @csrf

        @if(empty($availableMarkets))
            <div class="alert alert-warning" role="status">در حال حاضر هیچ بازار فعالی برای ثبت سفارش وجود ندارد. از مدیر بخواهید بازارها را فعال کند.</div>
        @endif

        @if(isset($user) && $user->future_strict_mode)
            {{-- For strict mode users, show selected market as read-only --}}
            @if($selectedMarket)
                <input type="hidden" name="symbol" value="{{ $selectedMarket }}">
            @else
                <div class="alert alert-warning">
                    برای استفاده از حالت سخت‌گیرانه، ابتدا باید در تنظیمات بازار مورد نظر را انتخاب کنید.
                </div>
            @endif
        @else
            {{-- For non-strict mode users, show market dropdown --}}
            <div class="form-group">
                <label for="symbol">انتخاب بازار:</label>
                <select id="symbol" name="symbol" required>
                    <option value="">انتخاب بازار...</option>
                    @foreach($availableMarkets as $market)
                        <option value="{{ $market }}" {{ old('symbol', $currentSymbol) == $market ? 'selected' : '' }}>
                            {{ $market }}
                        </option>
                    @endforeach
                </select>
                @error('symbol') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>
        @endif

        <div class="form-row">
            <div class="form-group" style="flex: 1;">
                <label for="entry1">پایین‌ترین نقطه ورود*:</label>
                <input id="entry1" type="number" name="entry1" step="any" required value="{{ old('entry1') }}">
                @error('entry1') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>

            <div class="form-group" style="flex: 1;">
                <label for="entry2">
                    بالاترین نقطه ورود*:
                    <span id="chain-icon" style="cursor: pointer; font-size: 20px;" title="Toggle Chained Prices">⛓️</span>
                </label>
                <input id="entry2" type="number" name="entry2" step="any" required value="{{ old('entry2') }}">
                @error('entry2') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>
        </div>

        <div class="form-row">
            <div class="form-group" style="flex: 1;">
                <label for="sl">حد ضرر (SL)*:</label>
                <input id="sl" type="number" name="sl" step="any" required value="{{ old('sl') }}">
                @error('sl') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>

            <div class="form-group" style="flex: 1;">
                <label for="tp">حد سود (TP)*:</label>
                <input id="tp" type="number" name="tp" step="any" required value="{{ old('tp') }}">
                @error('tp') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>
        </div>

        <div class="form-row">
            <div class="form-group" style="flex: 1;">
                <label for="steps">تعداد پله‌ها*:</label>
                <input id="steps" type="number" name="steps" min="1" max="8" value="{{ old('steps', $defaultFutureOrderSteps ?? 1) }}" required>
                @error('steps') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>

            <div class="form-group" style="flex: 1;">
                <label for="risk_percentage">
                    درصد ریسک @if(isset($user) && $user->future_strict_mode)(حداکثر {{ rtrim(rtrim(number_format((float)($strictMaxRisk ?? 10), 2, '.', ''), '0'), '.') }}٪)@endif:
                </label>
                <input id="risk_percentage" type="number" name="risk_percentage" min="0.1" max="{{ isset($user) && $user->future_strict_mode ? ($strictMaxRisk ?? 10) : '100' }}" step="0.1" value="{{ old('risk_percentage', $defaultRisk ?? 10) }}" required>
                @error('risk_percentage') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>
        </div>

        <div class="form-row">
            <div class="form-group" style="flex: 1;">
                <label for="expire">
                    مدت انقضای سفارش
                </label>
                <input id="expire" type="number" name="expire" min="1" max="999" value="{{ old('expire', $defaultExpiration ?? '') }}" placeholder="دقیقه" >
                @error('expire') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>

            <div class="form-group" style="flex: 1;">
                <label for="cancel_price">
                    قیمت لغو سفارش
                </label>
                <input id="cancel_price" type="number" name="cancel_price" step="any" value="{{ old('cancel_price') }}">
                @error('cancel_price') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>
        </div>

        {{-- Submit button with dynamic state based on access --}}
        @php
            $exchangeAccess = request()->attributes->get('exchange_access');
            $accessRestricted = request()->attributes->get('access_restricted', false);
            $hasAccess = $exchangeAccess && $exchangeAccess['current_exchange'] && !$accessRestricted;
        @endphp

        @php
            $banActive = isset($activeBan) && $activeBan && isset($banRemainingSeconds) && $banRemainingSeconds > 0;
        @endphp
        <button class="submit-form-button" type="submit" {{ (!$hasAccess || $banActive) ? 'disabled' : '' }}>
            @if($hasAccess)
                @if($banActive)
                    مدیریت ریسک فعال است
                @else
                    ارسال سفارش
                @endif
            @else
                برای ارسال سفارش ابتدا صرافی فعال کنید
            @endif
        </button>
    </form>
</div>
</div>
</div>
@endsection

@include('partials.alert-modal')

@push('scripts')
<script src="https://unpkg.com/lightweight-charts@4.1.1/dist/lightweight-charts.standalone.production.js"></script>
<script src="{{ asset('js/candle-timeline.js') }}"></script>
<script>
(function () {
    const chartElement = document.getElementById('market-candlestick-chart');
    if (!chartElement) return;

    const statusElement = document.getElementById('market-chart-status');
    if (!window.LightweightCharts) {
        statusElement.textContent = 'کتابخانهٔ نمودار بارگذاری نشد.';
        return;
    }
    const symbolElement = document.getElementById('market-chart-symbol');
    const timeframeElement = document.getElementById('market-chart-timeframes');
    const emptyElement = document.getElementById('market-chart-empty');
    const symbolField = document.querySelector('#order-form [name="symbol"]');
    const endpoint = chartElement.dataset.endpoint;
    const intervalMap = { '1': '1m', '5': '5m', '15': '15m', '60': '1h', '240': '4h', 'D': '1d' };
    const defaultTimeframe = intervalMap[chartElement.dataset.defaultInterval] || '5m';
    let activeTimeframe = defaultTimeframe;
    let requestNumber = 0;
    let shouldFitContent = true;
    let renderedSeriesKey = null;
    let latestCandleTime = null;
    let renderedCandles = [];
    let polling = false;
    let loadingHistory = false;
    let hasMoreHistory = false;

    const chart = LightweightCharts.createChart(chartElement, {
        width: chartElement.clientWidth,
        height: chartElement.clientHeight,
        layout: {
            background: { type: 'solid', color: '#0f172a' },
            textColor: '#cbd5e1'
        },
        grid: {
            vertLines: { color: '#1e293b' },
            horzLines: { color: '#1e293b' }
        },
        rightPriceScale: { borderColor: '#334155', scaleMargins: { top: 0.1, bottom: 0.1 } },
        timeScale: {
            borderColor: '#334155',
            timeVisible: true,
            secondsVisible: false,
            barSpacing: 6,
            shiftVisibleRangeOnNewBar: false
        },
        localization: { locale: 'en-US' }
    });
    const candleSeries = chart.addCandlestickSeries({
        upColor: '#22c55e',
        downColor: '#ef4444',
        borderUpColor: '#22c55e',
        borderDownColor: '#ef4444',
        wickUpColor: '#22c55e',
        wickDownColor: '#ef4444'
    });

    function currentSymbol() {
        return symbolField ? symbolField.value.trim().toUpperCase() : '';
    }

    function renderTimeframes(timeframes) {
        const renderedTimeframes = Array.from(timeframeElement.querySelectorAll('button'))
            .map(function (button) { return button.dataset.timeframe; });

        if (JSON.stringify(renderedTimeframes) !== JSON.stringify(timeframes)) {
            timeframeElement.replaceChildren();
            timeframes.forEach(function (timeframe) {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = timeframe;
                button.dataset.timeframe = timeframe;
                button.addEventListener('click', function () {
                    if (activeTimeframe === timeframe) return;
                    activeTimeframe = timeframe;
                    shouldFitContent = true;
                    renderTimeframes(timeframes);
                    refreshChart();
                });
                timeframeElement.appendChild(button);
            });
        }

        timeframeElement.querySelectorAll('button').forEach(function (button) {
            const selected = button.dataset.timeframe === activeTimeframe;
            button.classList.toggle('active', selected);
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });
    }

    async function refreshChart() {
        const symbol = currentSymbol();
        if (!symbol) {
            candleSeries.setData([]);
            emptyElement.hidden = false;
            statusElement.textContent = 'بازاری برای نمایش انتخاب نشده است.';
            return;
        }

        const thisRequest = ++requestNumber;
        const params = new URLSearchParams({ symbol: symbol, timeframe: activeTimeframe || defaultTimeframe });

        try {
            const response = await fetch(endpoint + '?' + params.toString(), {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });
            if (!response.ok) throw new Error('Chart request failed');

            const result = await response.json();
            if (thisRequest !== requestNumber || currentSymbol() !== symbol) return;
            if (!result.success) throw new Error(result.message || 'Chart data unavailable');

            const data = result.data || {};
            const timeframes = Array.isArray(data.timeframes) ? data.timeframes : [];
            if (data.timeframe) activeTimeframe = data.timeframe;
            renderTimeframes(timeframes);
            symbolElement.textContent = data.market || symbol;

            let candles = (Array.isArray(data.candles) ? data.candles : []).map(function (candle) {
                return {
                    time: Number(candle.time),
                    open: Number(candle.open),
                    high: Number(candle.high),
                    low: Number(candle.low),
                    close: Number(candle.close)
                };
            }).filter(function (candle) {
                return Number.isFinite(candle.time)
                    && Number.isFinite(candle.open)
                    && Number.isFinite(candle.high)
                    && Number.isFinite(candle.low)
                    && Number.isFinite(candle.close);
            });

            if (candles.length === 0) {
                candleSeries.setData([]);
                renderedSeriesKey = null;
                renderedCandles = [];
                latestCandleTime = null;
                shouldFitContent = true;
                emptyElement.hidden = false;
                statusElement.textContent = '';
                return;
            }

            emptyElement.hidden = true;
            const seriesKey = (data.exchange || '') + '|' + symbol + '|' + activeTimeframe;
            if (renderedSeriesKey === seriesKey && !shouldFitContent) {
                const merged = new Map(renderedCandles.map(candle => [candle.time, candle]));
                candles.forEach(candle => merged.set(candle.time, candle));
                candles = Array.from(merged.values()).sort((left, right) => left.time - right.time);
            } else {
                hasMoreHistory = !!data.has_more;
            }
            const timeline = window.candleTimeline(candles, activeTimeframe);
            const latestCandle = candles[candles.length - 1];
            const previous = new Map(renderedCandles.map(candle => [candle.time, candle]));
            const historyChanged = candles.slice(0, -1).some(candle => {
                const old = previous.get(candle.time);
                return !old || ['open', 'high', 'low', 'close'].some(field => old[field] !== candle[field]);
            });
            if (shouldFitContent || renderedSeriesKey !== seriesKey) {
                candleSeries.priceScale().applyOptions({ autoScale: true });
                candleSeries.setData(timeline);
                chart.timeScale().applyOptions({ barSpacing: 6 });
                chart.timeScale().setVisibleLogicalRange({
                    from: Math.max(0, timeline.length - 140),
                    to: timeline.length + 8
                });
                shouldFitContent = false;
                renderedSeriesKey = seriesKey;
                latestCandleTime = latestCandle.time;
            } else if (historyChanged) {
                const range = chart.timeScale().getVisibleLogicalRange();
                candleSeries.setData(timeline);
                if (range) chart.timeScale().setVisibleLogicalRange(range);
                latestCandleTime = latestCandle.time;
            } else if (latestCandleTime === null || latestCandle.time >= latestCandleTime) {
                const range = chart.timeScale().getVisibleLogicalRange();
                const previousLast = renderedCandles[renderedCandles.length - 1];
                const additions = timeline.filter(candle => candle.time > (previousLast?.time ?? 0));
                if (additions.length > 1) candleSeries.setData(timeline);
                else candleSeries.update(latestCandle);
                if (range) chart.timeScale().setVisibleLogicalRange(range);
                latestCandleTime = latestCandle.time;
            }
            renderedCandles = candles;

            statusElement.textContent = '';
        } catch (error) {
            if (thisRequest !== requestNumber) return;
            statusElement.textContent = 'ارتباط با داده‌های نمودار برقرار نشد.';
        }
    }

    async function loadOlderCandles() {
        if (loadingHistory || !hasMoreHistory || !renderedCandles.length || !renderedSeriesKey) return;
        loadingHistory = true;
        const seriesKey = renderedSeriesKey, symbol = currentSymbol(), frame = activeTimeframe;
        const params = new URLSearchParams({symbol: symbol, timeframe: frame, before: String(renderedCandles[0].time)});
        try {
            const response = await fetch(endpoint + '?' + params.toString(), {headers: {'Accept': 'application/json'}, cache: 'no-store'});
            if (!response.ok) throw new Error('History request failed');
            const result = await response.json();
            if (renderedSeriesKey !== seriesKey || currentSymbol() !== symbol || activeTimeframe !== frame) return;
            const older = (result.data?.candles || []).map(candle => ({time:Number(candle.time), open:Number(candle.open), high:Number(candle.high), low:Number(candle.low), close:Number(candle.close)}));
            const merged = new Map(older.map(candle => [candle.time, candle]));
            renderedCandles.forEach(candle => merged.set(candle.time, candle));
            const range = chart.timeScale().getVisibleLogicalRange();
            const previousFirst = renderedCandles[0].time;
            renderedCandles = Array.from(merged.values()).sort((left, right) => left.time - right.time);
            const timeline = window.candleTimeline(renderedCandles, frame);
            const added = timeline.findIndex(candle => candle.time === previousFirst);
            hasMoreHistory = !!result.data?.has_more;
            candleSeries.setData(timeline);
            if (range && added >= 0) chart.timeScale().setVisibleLogicalRange({from: range.from + added, to: range.to + added});
        } catch (_) {
            statusElement.textContent = 'دریافت تاریخچه نمودار با خطا روبه‌رو شد.';
        } finally { loadingHistory = false; }
    }
    chart.timeScale().subscribeVisibleLogicalRangeChange(range => {
        if (range && range.from < 50) loadOlderCandles();
    });

    if (symbolField) {
        symbolField.addEventListener('change', function () {
            shouldFitContent = true;
            refreshChart();
        });
    }

    if (typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(function (entries) {
            if (entries[0]) chart.applyOptions({ width: entries[0].contentRect.width });
        }).observe(chartElement);
    } else {
        window.addEventListener('resize', function () {
            chart.applyOptions({ width: chartElement.clientWidth });
        });
    }

    refreshChart();
    window.setInterval(function () {
        if (!document.hidden && !polling) {
            polling = true;
            refreshChart().finally(() => { polling = false; });
        }
    }, 3000);
})();
</script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const entry1Input = document.getElementById('entry1');
        const entry2Input = document.getElementById('entry2');
        const chainIcon = document.getElementById('chain-icon');
        const symbolSelect = document.getElementById('symbol');
        const stepsInput = document.getElementById('steps');
        const stepsNote = document.getElementById('steps-note');
        let isChained = true; // Chained by default

        function updateChainIcon() {
            if (isChained) {
                chainIcon.textContent = '⛓️';
                chainIcon.title = 'Prices are chained. Click to unchain.';
            } else {
                chainIcon.textContent = '🚫'; // Or any other "unchained" icon
                chainIcon.title = 'Prices are unchained. Click to chain.';
            }
        }

        // Function to fetch market price for selected symbol
        function fetchMarketPrice(symbol) {
            if (!symbol) return;

            // Show loading state with visual feedback
            entry1Input.style.backgroundColor = '#f8f9fa';
            entry2Input.style.backgroundColor = '#f8f9fa';
            entry1Input.placeholder = 'در حال دریافت قیمت بازار...';
            entry2Input.placeholder = 'در حال دریافت قیمت بازار...';

            fetch(`/api/market-price/${symbol}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
            .then(response => response.json())
            .then(data => {
                // Clear loading state first
                entry1Input.style.backgroundColor = '';
                entry2Input.style.backgroundColor = '';
                entry1Input.placeholder = '';
                entry2Input.placeholder = '';

                if (data.success && data.price) {
                        entry1Input.dataset.lastMarketPrice = data.price;
                        entry1Input.value = data.price;
                        if (isChained) {
                            entry2Input.value = data.price;
                        }
                        // Sync hidden entry2 when steps == 1
                        if (stepsInput && parseInt(stepsInput.value || '1', 10) <= 1) {
                            var h = document.getElementById('entry2_hidden');
                            if (h) h.value = data.price;
                        }
                        // Flash success feedback
                        entry1Input.style.backgroundColor = '#d4edda';
                        if (isChained) {
                            entry2Input.style.backgroundColor = '#d4edda';
                        }
                        setTimeout(() => {
                            entry1Input.style.backgroundColor = '';
                            entry2Input.style.backgroundColor = '';
                        }, 1000);

                } else {
                    // On error, clear the input values silently (no alert)
                    console.warn('Failed to fetch market price:', data.message);
                    entry1Input.value = '';
                    entry2Input.value = '';
                }
            })
            .catch(error => {
                console.error('Error fetching market price:', error);
                // Clear loading state and input values on network error
                entry1Input.style.backgroundColor = '';
                entry2Input.style.backgroundColor = '';
                entry1Input.placeholder = '';
                entry2Input.placeholder = '';
                entry1Input.value = '';
                entry2Input.value = '';
            });

            updateChainIcon();
        }

        // Initial state
        updateChainIcon();
        if (entry1Input.value !== entry2Input.value) {
            isChained = false;
            updateChainIcon();
        }

        // Event Listeners
        entry1Input.addEventListener('input', function() {
            if (isChained) {
                entry2Input.value = this.value;
            }
            if (stepsInput && parseInt(stepsInput.value || '1', 10) <= 1) {
                entry2Input.value = this.value;
                var h = document.getElementById('entry2_hidden');
                if (h) h.value = this.value;
            }
        });

        entry2Input.addEventListener('input', function() {
            if (isChained && entry1Input.value !== this.value) {
                isChained = false;
                updateChainIcon();
            }
        });

        chainIcon.addEventListener('click', function() {
            if (stepsInput && parseInt(stepsInput.value || '1', 10) <= 1) {
                return; // prevent toggling when only one step
            }
            isChained = !isChained;
            if (isChained) {
                entry2Input.value = entry1Input.value;
            }
            updateChainIcon();
        });

        // Market selection change event (only for non-strict mode)
        if (symbolSelect) {
            symbolSelect.addEventListener('change', function() {
                const selectedSymbol = this.value;
                if (selectedSymbol) {
                    fetchMarketPrice(selectedSymbol);
                }
            });
        }

        // Steps-based control: disable entry2 and use hidden input when steps == 1
        function ensureHiddenEntry2() {
            var h = document.getElementById('entry2_hidden');
            if (!h) {
                h = document.createElement('input');
                h.type = 'hidden';
                h.name = 'entry2';
                h.id = 'entry2_hidden';
                h.value = entry1Input.value;
                var form = document.getElementById('order-form');
                if (form) form.appendChild(h);
            }
            return h;
        }

        function updateStepsControls() {
            if (!stepsInput) return;
            var stepsVal = parseInt(stepsInput.value || '1', 10);
            var isSingle = stepsVal <= 1;
            entry2Input.disabled = isSingle;
            if (isSingle) {
                // Force chained behavior visually and sync hidden value
                isChained = true;
                entry2Input.value = entry1Input.value;
                var h = ensureHiddenEntry2();
                h.value = entry1Input.value;
                updateChainIcon();
            } else {
                // Remove hidden input if exists
                var h2 = document.getElementById('entry2_hidden');
                if (h2) h2.remove();
            }
        }
        if (stepsInput) {
            updateStepsControls();
            stepsInput.addEventListener('input', updateStepsControls);
        }

        const isStrictMode = {{ isset($user) && $user->future_strict_mode ? 'true' : 'false' }};
        const strictMaxRisk = parseFloat('{{ $strictMaxRisk ?? 10 }}') || 10;
        const selectedMarket = '{{ $selectedMarket ?? '' }}';

        if (isStrictMode && '{{ $marketPrice ?? '' }}' !== '') {
            entry1Input.dataset.lastMarketPrice = '{{ $marketPrice }}';
        }

        // --- Frontend Validation Logic ---
        const orderForm = document.getElementById('order-form');
        
        if (orderForm) {
            orderForm.addEventListener('submit', function(e) {
                const riskPercentageInput = document.getElementById('risk_percentage');
                const riskPercentage = parseFloat(riskPercentageInput ? (riskPercentageInput.value || '0') : '0');
                if (isStrictMode && riskPercentage > strictMaxRisk) {
                    e.preventDefault();
                    modernAlert(`در حالت سخت‌گیرانه، حداکثر ریسک مجاز ${strictMaxRisk}٪ است.`, 'error');
                    return;
                }

                const entry1 = parseFloat(entry1Input.value);
                const entry2 = parseFloat(entry2Input.value) || entry1;
                const sl = parseFloat(document.getElementById('sl').value);
                const tp = parseFloat(document.getElementById('tp').value);
                const avgEntry = (entry1 + entry2) / 2;

                // 1. Unreasonable deviation from market price (e.g. > 15%)
                // We use the last fetched market price or server-provided price
                const currentPrice = parseFloat(entry1Input.dataset.lastMarketPrice || '{{ $marketPrice ?? 0 }}');
                if (currentPrice > 0) {
                    const deviation = Math.abs(avgEntry - currentPrice) / currentPrice;
                    if (deviation > 0.15) { // 15% threshold
                        e.preventDefault();
                        modernAlert(`قیمت ورود انتخابی (${avgEntry.toLocaleString()}) تفاوت زیادی با قیمت فعلی بازار (${currentPrice.toLocaleString()}) دارد (بیش از ۱۵٪). لطفاً قیمت را بررسی کنید.`, 'error');
                        return;
                    }
                }

                // 2. Risk:Reward ratio checks
                const riskDist = Math.abs(avgEntry - sl);
                const rewardDist = Math.abs(tp - avgEntry);
                
                if (riskDist > 0) {
                    const rr = rewardDist / riskDist;
                    
                    if (rr > 5.0) {
                        e.preventDefault();
                        modernAlert(`نسبت سود به ضرر (R:R) این معامله ${rr.toFixed(1)} است که بیش از حد مجاز (5x) می‌باشد. لطفاً حد سود را کاهش دهید.`, 'error');
                        return;
                    } else if (rr >= 3.0) {
                        // Show confirmation modal for 3x - 5x RR
                        if (!orderForm.dataset.rrConfirmed) {
                            e.preventDefault();
                            modernConfirm(
                                'تایید معامله با ریسک بالا',
                                `نسبت سود به ضرر این معامله ${rr.toFixed(1)} است (بیش از 3x). آیا از ثبت این سفارش اطمینان دارید؟`,
                                function() {
                                    orderForm.dataset.rrConfirmed = "true";
                                    orderForm.submit();
                                }
                            );
                            return;
                        }
                    }
                }
            });
        }

        // --- Initial market price logic ---
        const marketPrice = '{{ $marketPrice ?? '' }}';

        // For strict mode, use server-provided price
        if (isStrictMode && marketPrice && marketPrice !== '0') {
            if (entry1Input.value === '') {
                entry1Input.value = marketPrice;
                if (isChained) {
                    entry2Input.value = marketPrice;
                }
            }
        }
        // For non-strict mode, fetch price for the default selected market
        else if (!isStrictMode && symbolSelect) {
            const defaultSymbol = symbolSelect.value;
            if (defaultSymbol && entry1Input.value === '') {
                fetchMarketPrice(defaultSymbol);
            }
        }

        // --- Ban countdown ---
        (function() {
            var countdownEl = document.getElementById('ban-countdown');
            var submitBtn = document.querySelector('.submit-form-button');
            var banSeconds = {{ isset($banRemainingSeconds) ? (int)$banRemainingSeconds : 0 }};
            function pad(n) { return (n < 10 ? '0' : '') + n; }
            function formatRemaining(sec) {
                if (sec <= 0) return '00 : 00';
                var days = Math.floor(sec / 86400);
                var hrs = Math.floor((sec % 86400) / 3600);
                var mins = Math.floor((sec % 3600) / 60);
                if (days > 0) return days + ' : ' + pad(hrs) + ' : ' + pad(mins);
                return pad(hrs) + ' : ' + pad(mins);
            }
            function tick() {
                if (!countdownEl) return;
                if (banSeconds <= 0) {
                    countdownEl.textContent = '00 : 00';
                    if (submitBtn) submitBtn.disabled = false;
                    var banAlert = document.getElementById('ban-alert');
                    if (banAlert) banAlert.style.display = 'none';
                    return;
                }
                countdownEl.textContent = formatRemaining(banSeconds);
                banSeconds -= 1;
                setTimeout(tick, 1000);
            }
            if (banSeconds > 0) {
                if (submitBtn) submitBtn.disabled = true;
                tick();
            }
        })();

        // Hedge mode enable handler if error hint detected
        var hedgeBtn = document.getElementById('enable-hedge-btn');
        if (hedgeBtn) {
            hedgeBtn.addEventListener('click', function () {
                var exchangeId = this.getAttribute('data-exchange-id');
                modernConfirm(
                    'تغییر حالت معاملاتی',
                    'حساب شما در حالت One-way است. با تایید، به Hedge تغییر داده می‌شود.',
                    function () {
                        var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                        fetch('/exchanges/' + exchangeId + '/enable-hedge', {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
                        }).then(function (res) { return res.json(); })
                        .then(function (data) {
                            if (data && data.success) {
                                modernAlert('حالت معاملاتی به Hedge تغییر شد. لطفاً مجدد سفارش خود را ثبت کنید.', 'success');
                            } else {
                                modernAlert((data && data.message) ? data.message : 'خطا در تغییر حالت معاملاتی', 'error');
                            }
                        }).catch(function () {
                            modernAlert('خطا در ارتباط با سرور', 'error');
                        });
                    },
                    function () {}
                );
            });
        }

        (function() {
            var openBtn = document.getElementById('openGoalsModalBtn');
            var closeBtn = document.getElementById('closeGoalsModalBtn');
            var backdrop = document.getElementById('goalsModalBackdrop');
            var modal = document.getElementById('goalsModalBox');

            if (!openBtn || !backdrop || !modal) return;

            function openModal() {
                backdrop.style.display = 'flex';
                requestAnimationFrame(function () {
                    backdrop.classList.add('show');
                    modal.classList.add('show');
                });
            }

            function closeModal() {
                modal.classList.remove('show');
                backdrop.classList.remove('show');
                setTimeout(function () {
                    backdrop.style.display = 'none';
                }, 220);
            }

            openBtn.addEventListener('click', function () {
                openModal();
            });

            if (closeBtn) {
                closeBtn.addEventListener('click', function () {
                    closeModal();
                });
            }

            backdrop.addEventListener('click', function (e) {
                if (e.target === backdrop) {
                    closeModal();
                }
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && backdrop.style.display !== 'none') {
                    closeModal();
                }
            });
        })();

        // --- Strict mode: update TP placeholder based on SL & RR ---
        (function() {
            const tpInput = document.getElementById('tp');
            const slInput = document.getElementById('sl');
            if (!tpInput || !slInput) return;

            const minRrStr = '{{ isset($user) ? \App\Models\UserAccountSetting::getMinRrRatio($user->id) : '3:1' }}';

            function parseRr(str) {
                var parts = (str || '').split(':');
                var loss = parseFloat(parts[0] || '1');
                var profit = parseFloat(parts[1] || '1');
                if (!isFinite(loss) || loss <= 0) loss = 1;
                if (!isFinite(profit) || profit <= 0) profit = 1;
                return { loss: loss, profit: profit };
            }

            function formatPrice(v) {
                if (!isFinite(v)) return '';
                // Shorter placeholder: show 2 decimals
                return Number(v).toFixed(2).replace(/\.0+$/,'');
            }

            function computeAvgEntry() {
                var e1 = parseFloat(entry1Input.value);
                var e2 = parseFloat(entry2Input.value);
                if (!isFinite(e1)) return null;
                if (!isFinite(e2)) e2 = e1;
                return (e1 + e2) / 2.0;
            }

            function updateTpPlaceholder() {
                // Only apply in strict mode
                if (!isStrictMode) { tpInput.placeholder = ''; return; }

                var avgEntry = computeAvgEntry();
                var slVal = parseFloat(slInput.value);
                if (!isFinite(avgEntry) || !isFinite(slVal)) { tpInput.placeholder = ''; return; }

                var rr = parseRr(minRrStr);
                var minProfitOverLoss = rr.profit / rr.loss; // align with backend validation

                var slDistance = Math.abs(avgEntry - slVal);
                if (slDistance <= 0) { tpInput.placeholder = ''; return; }

                var side = (slVal > avgEntry) ? 'Sell' : 'Buy';
                var minTpDistance = minProfitOverLoss * slDistance;
                var minTpPrice = side === 'Buy' ? (avgEntry + minTpDistance) : (avgEntry - minTpDistance);

                tpInput.placeholder = 'حداقل مقدار ' + formatPrice(minTpPrice);
            }

            // Update on SL change, and also when entry changes to keep guidance fresh
            slInput.addEventListener('input', updateTpPlaceholder);
            entry1Input.addEventListener('input', updateTpPlaceholder);
            entry2Input.addEventListener('input', updateTpPlaceholder);

            // Initial run
            updateTpPlaceholder();
        })();
    });
</script>
@endpush
