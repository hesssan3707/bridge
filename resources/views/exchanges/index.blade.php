@extends('layouts.app')

@section('title', 'مدیریت صرافی‌ها')

@push('styles')
<style>
    .container {
        width: 100%;
        max-width: 1000px;
        margin: auto;
    }
    .exchanges-header {
        padding: 20px;
        margin-bottom: 20px;
        text-align: center;
        color : #ffffff;
    }
    .exchange-card {
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border-radius: 20px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        margin-bottom: 25px;
        overflow: hidden;
        border: 1px solid rgba(255, 255, 255, 0.2);
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }
    .exchange-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 40px rgba(0,0,0,0.3);
    }
    .exchange-header {
        padding: 25px;
        color: white;
        position: relative;
        overflow: hidden;
    }
    .exchange-header::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: linear-gradient(45deg, transparent 30%, rgba(255,255,255,0.1) 50%, transparent 70%);
        animation: shimmer 3s infinite;
    }
    @keyframes shimmer {
        0% { transform: translateX(-100%); }
        100% { transform: translateX(100%); }
    }
    .exchange-info {
        display: flex;
        align-items: center;
        margin-bottom: 20px;
        position: relative;
        z-index: 1;
    }
    .exchange-logo {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        background: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        color: var(--exchange-color, #007bff);
        box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        border: 1px solid rgba(255,255,255,0.3);
    }
    .exchange-title {
        flex: 1;
        margin-right:20px
    }
    .exchange-title h3 {
        margin: 0 0 8px 0;
        font-size: 24px;
        font-weight: 700;
    }
    .exchange-details {
        padding: 25px;
        color: #333;
    }
    .exchange-details-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 25px;
    }
    .detail-item {
        background: rgba(248, 249, 250, 0.65);
        padding: 15px;
        border-radius: 12px;
    }
    .detail-label {
        font-size: 12px;
        font-weight: 600;
        color: #666;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 5px;
    }
    .detail-value {
        font-size: 14px;
        font-weight: 500;
        color: #333;
        font-family: 'Courier New', monospace;
    }
    .exchange-actions {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        padding-top: 20px;
        border-top: 1px solid rgba(0,0,0,0.1);
    }
    .action-buttons {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }
    .exchange-fees-form .form-group {
        margin-bottom: 20px;
        text-align: right;
    }
    .exchange-fees-form label {
        display: block;
        margin-bottom: 8px;
        font-weight: 600;
        color: var(--modal-text, #e2e8f0);
    }
    .exchange-fees-form input {
        width: 100%;
        padding: 12px;
        border: 1px solid #d8dce4;
        border-radius: 8px;
        font-size: 14px;
        box-sizing: border-box;
        direction: ltr;
        transition: border-color 0.3s, box-shadow 0.3s;
    }
    .exchange-fees-form input:focus {
        border-color: #007bff;
        box-shadow: 0 0 8px rgba(0, 123, 255, 0.25);
        outline: none;
    }
    .status-badges {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 8px;
    }
    .status-badge {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        display: inline-flex;
        align-items: center;
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
        border: 1px solid rgba(255, 255, 255, 0.3);
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }
    .status-active { 
        background: linear-gradient(135deg, rgba(40, 167, 69, 0.9), rgba(40, 167, 69, 0.7)); 
        color: white; 
    }
    .status-pending { 
        background: linear-gradient(135deg, rgba(255, 152, 0, 0.9), rgba(255, 152, 0, 0.7)); 
        color: white; 
    }
    .status-rejected { 
        background: linear-gradient(135deg, rgba(244, 67, 54, 0.9), rgba(244, 67, 54, 0.7)); 
        color: white; 
    }
    .status-suspended {
        background: linear-gradient(135deg, rgba(108, 117, 125, 0.9), rgba(108, 117, 125, 0.7)); 
        color: white; 
    }
    .default-badge {
        background: linear-gradient(135deg, rgba(23, 162, 184, 0.9), rgba(23, 162, 184, 0.7)); 
        color: white;
        margin-right: 10px;
    }
    .btn {
        padding: 10px 20px;
        border: none;
        border-radius: 12px;
        cursor: pointer;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.3s ease;
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
        border: 1px solid rgba(255, 255, 255, 0.2);
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        position: relative;
        overflow: hidden;
        margin: 4px;
    }
    .btn::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
        transition: left 0.5s;
    }
    .btn:hover::before {
        left: 100%;
    }
    .btn-primary { 
        background: linear-gradient(135deg, #007bff, #0056b3); 
        color: white; 
    }
    .exchange-actions .btn-success,
    .exchange-actions .btn-info,
    .exchange-actions .btn-warning {
        background: #334155;
        color: #f1f5f9;
    }
    .btn-danger { 
        background: linear-gradient(135deg, #dc3545, #c82333); 
        color: white; 
    }
    .btn:hover { 
        transform: translateY(-3px); 
        box-shadow: 0 8px 25px rgba(0,0,0,0.2); 
    }
    .btn:active {
        transform: translateY(-1px);
        box-shadow: 0 4px 15px rgba(0,0,0,0.2);
    }
    .btn i {
        font-size: 12px;
    }
    .alert {
        padding: 12px 16px;
        border-radius: 8px;
        margin-bottom: 20px;
        text-align: center;
    }
    .alert-success {
        background-color: #d1e7dd;
        color: #0f5132;
        border: 1px solid #badbcc;
    }
    .alert-error {
        background-color: #f8d7da;
        color: #842029;
        border: 1px solid #f5c2c7;
    }
    .empty-state {
        text-align: center;
        padding: 40px 20px;
        color: #666;
    }
    .masked-key {
        font-family: monospace;
        background: #f8f9fa;
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 12px;
    }
    
    /* Mode Switch Styles */
    .switch {
        position: relative;
        display: inline-block;
        width: 98px;
        height: 46px;
    }

    .switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #000;
        transition: .4s;
        border-radius: 40px;
    }

    .slider:before {
        position: absolute;
        content: "";
        height: 40px;
        width: 40px;
        left: 3px;
        bottom: 3px;
        background-color: white;
        transition: .4s;
        border-radius: 50%;
    }

    input:checked + .slider:before {
        transform: translateX(52px);
    }

    .slider.round {
        border-radius: 36px;
    }

    .slider.round:before {
        border-radius: 50%;
    }

    .switch-labels {
        position: absolute;
        top: 49%;
        left: 0;
        right: 0;
        transform: translateY(-50%);
        display: flex;
        justify-content: space-between;
        padding: 0 10px;
        color: white;
        font-weight: bold;
        pointer-events: none;
        font-size: 12px;
    }
</style>
@endpush

@section('content')
<div class="glass-card container">
    <div class="exchanges-header">
        <h2>مدیریت صرافی‌ها</h2>
    </div>

    @if(session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-error">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @if(!auth()->user()?->isInvestor())
        <div style="margin-bottom: 20px; text-align: center;">
            <a href="{{ route('exchanges.create') }}" class="btn btn-primary">
                + افزودن صرافی جدید
            </a>
        </div>
    @endif

    @if(isset($companyRequests) && $companyRequests->count() > 0)
        @foreach($companyRequests as $req)
            <div class="exchange-card" style="--exchange-color: {{ $req->exchange_color }}">
                <div class="exchange-header">
                    <div class="exchange-info">
                        <div class="exchange-logo">
                            <img src="{{ asset('logos/' . strtolower($req->exchange_name) . '-logo.' . (in_array(strtolower($req->exchange_name), ['lbank', 'weex']) ? 'svg' : 'png')) }}" alt="{{ subStr($req->exchange_display_name , 0 , 2) }}" class="exchange-logo" style="background-color: {{ $req->exchange_color }};">
                        </div>
                        <div class="exchange-title">
                            <h3>{{ $req->exchange_display_name }}</h3>
                            <div class="status-badges">
                                <span class="status-badge status-{{ $req->status }}">
                                    @if($req->status === 'pending')
                                        در انتظار بررسی
                                    @elseif($req->status === 'approved')
                                        تأیید شده
                                    @elseif($req->status === 'rejected')
                                        رد شده
                                    @endif
                                </span>
                                <span class="status-badge" style="background:#e9ecef;color:#333;">نوع حساب: {{ $req->account_type === 'demo' ? 'دمو' : 'واقعی' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="exchange-details">
                    <div class="exchange-details-grid">
                        <div class="detail-item">
                            <div class="detail-label">تاریخ درخواست</div>
                            <div class="detail-value">{{ $req->requested_at ? $req->requested_at->format('Y-m-d H:i') : '-' }}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">یادداشت کاربر</div>
                            <div class="detail-value">{{ $req->user_reason ?: '-' }}</div>
                        </div>
                    </div>

                    @if($req->admin_notes)
                        <div style="margin-bottom: 15px;">
                            <strong>یادداشت مدیر:</strong>
                            <div style="background: #f8f9fa; padding: 10px; border-radius: 6px; margin-top: 5px;">
                                {{ $req->admin_notes }}
                            </div>
                        </div>
                    @endif

                    <div class="exchange-actions">
                        <div class="action-buttons">
                            @if($req->status === 'approved' && $req->assignedExchange)
                                <a href="{{ route('exchanges.edit', $req->assignedExchange) }}" class="btn btn-info">
                                    <i class="fas fa-eye"></i> مشاهده صرافی اختصاص‌یافته
                                </a>
                            @endif
                            @if($req->status === 'pending' && !auth()->user()?->isInvestor())
                                <form method="POST" action="{{ route('exchanges.company-request.withdraw', $req) }}" style="display:inline;">
                                    @csrf
                                    <button type="submit" class="btn btn-glass btn-glass-danger" style="width:auto;">
                                        <i class="fas fa-times-circle"></i> لغو درخواست
                                    </button>
                                </form>
                            @endif
                            @if($req->status === 'rejected' && !auth()->user()?->isInvestor())
                                <form method="POST" action="{{ route('exchanges.company-request.destroy', $req) }}" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger" style="width:auto;">
                                        <i class="fas fa-trash-alt"></i> حذف درخواست رد شده
                                    </button>
                                </form>
                            @endif
                        </div>
                        @if($req->status === 'pending')
                            <span style="color: #aea6a6; font-style: italic;">در انتظار بررسی مدیر...</span>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    @endif

    @if($exchanges->count() > 0)
        @foreach($exchanges as $exchange)
            <div class="exchange-card" style="--exchange-color: {{ $exchange->exchange_color }}">
                <div class="exchange-header">
                    <div class="exchange-info">
                        <div class="exchange-logo">
                            <img src="{{ asset('logos/' . strtolower($exchange->exchange_name) . '-logo.' . (in_array(strtolower($exchange->exchange_name), ['lbank', 'weex']) ? 'svg' : 'png')) }}" alt="{{ subStr($exchange->exchange_display_name , 0 , 2) }}" class="exchange-logo" style="background-color: {{ $exchange->exchange_color }};">
                        </div>
                        <div class="exchange-title">
                            <h3>{{ $exchange->exchange_display_name }}</h3>
                            <div class="status-badges">
                                <span class="status-badge status-{{ $exchange->status === 'approved' && $exchange->is_active ? 'active' : $exchange->status }}">
                                    @if($exchange->status === 'approved' && $exchange->is_active)
                                        فعال
                                    @elseif($exchange->status === 'pending')
                                        در انتظار تأیید
                                    @elseif($exchange->status === 'rejected')
                                        رد شده
                                    @elseif($exchange->status === 'suspended')
                                        تعلیق شده
                                    @else
                                        غیرفعال
                                    @endif
                                </span>
                                @php
                                    $isCompanyAssigned = isset($companyAssignedIds) && in_array($exchange->id, $companyAssignedIds, true);
                                @endphp
                                <span class="status-badge" title="نوع مالکیت صرافی">
                                    {{ $isCompanyAssigned ? 'صرافی واگذار شده' : 'صرافی شخصی' }}
                                </span>
                                @if($exchange->is_default)
                                    <span class="status-badge default-badge">پیش‌فرض</span>
                                @endif
                                @if(!auth()->user()?->isInvestor() && $exchange->supportsDemo() && $exchange->is_active && ($exchange->demo_api_key || $exchange->api_key))
                                    <div style="margin-top: 10px;">
                                        <div class="mode-switch">
                                            <label class="switch">
                                                <input type="checkbox" 
                                                       id="mode-switch-{{ $exchange->id }}" 
                                                       {{ $exchange->is_demo_active ? 'checked' : '' }}
                                                       {{ !$exchange->hasDemoCredentials() || !$exchange->hasRealCredentials() ? 'disabled' : '' }}
                                                       onchange="switchMode({{ $exchange->id }}, this)">
                                                <span class="slider round"></span>
                                                <div class="switch-labels">
                                                    <span>واقعی</span>
                                                    <span>دمو</span>
                                                </div>
                                            </label>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div>
                        @if($exchange->is_active)
                            @if(!$exchange->is_default)
                                <form method="POST" action="{{ route('exchanges.switch', $exchange) }}" style="display: inline;">
                                    @csrf
                                    <button type="submit" class="btn">
                                        تنظیم به عنوان پیش‌فرض
                                    </button>
                                </form>
                            @endif
                        @endif
                    </div>
                </div>

                <div class="exchange-details">
                    <div class="exchange-details-grid">
                        @if(!auth()->user()?->isInvestor())
                            <div class="detail-item">
                                <div class="detail-label">کلید API</div>
                                <div class="detail-value">
                                    {{ $exchange->masked_api_key }}
                                </div>
                            </div>
                        @endif
                        <div class="detail-item">
                            <div class="detail-label">تاریخ درخواست</div>
                            <div class="detail-value">{{ $exchange->activation_requested_at ? $exchange->activation_requested_at->format('Y-m-d H:i') : '-' }}</div>
                        </div>
                    </div>

                    @if($exchange->user_reason)
                        <div style="margin-bottom: 15px;">
                            <strong>دلیل درخواست:</strong>
                            <div style="background: #f8f9fa; padding: 10px; border-radius: 6px; margin-top: 5px;">
                                {{ $exchange->user_reason }}
                            </div>
                        </div>
                    @endif

                    @if($exchange->admin_notes)
                        <div style="margin-bottom: 15px;">
                            <strong>یادداشت مدیر:</strong>
                            <div style="background: #f8f9fa; padding: 10px; border-radius: 6px; margin-top: 5px;">
                                {{ $exchange->admin_notes }}
                            </div>
                        </div>
                    @endif
                    <div class="exchange-actions">
                        <div class="action-buttons">
                            @if(!auth()->user()?->isInvestor())
                                @if($exchange->is_active && $exchange->status === 'approved')
                                    <button type="button" class="btn btn-info dex-balance-open"
                                            data-url="{{ route('balance', ['exchange_id' => $exchange->id]) }}"
                                            data-name="{{ $exchange->exchange_display_name }}">مشاهده موجودی</button>
                                @endif
                                @if($exchange->is_active || $exchange->status === 'rejected')
                                    <a href="{{ route('exchanges.edit', $exchange) }}" class="btn btn-warning">
                                        <i class="fas fa-edit"></i> ویرایش اطلاعات
                                    </a>
                                @endif
                                
                                @if(!empty($exchange->api_key) && !empty($exchange->api_secret))
                                    <button onclick="testRealConnection({{ $exchange->id }})" class="btn btn-success" id="test-real-btn-{{ $exchange->id }}">
                                        <i class="fas fa-plug"></i> تست اتصال حساب واقعی
                                    </button>
                                @endif
                                
                                @if($exchange->supportsDemo() && !empty($exchange->demo_api_key) && !empty($exchange->demo_api_secret))
                                    <button onclick="testDemoConnection({{ $exchange->id }})" class="btn btn-info" id="test-demo-btn-{{ $exchange->id }}">
                                        <i class="fas fa-vial"></i> تست اتصال حساب دمو
                                    </button>
                                @endif
                                <button type="button" class="btn btn-primary exchange-fees-open"
                                        data-action="{{ route('exchanges.fees', $exchange) }}"
                                        data-maker="{{ rtrim(rtrim(number_format((float) ($exchange->maker_fee ?? 0.0002), 5, '.', ''), '0'), '.') }}"
                                        data-taker="{{ rtrim(rtrim(number_format((float) ($exchange->taker_fee ?? 0.0006), 5, '.', ''), '0'), '.') }}">
                                    <i class="fas fa-coins"></i> ثبت کارمزدها
                                </button>
                            @endif
                        </div>
                        
                        @if($exchange->status === 'pending' && !auth()->user()?->isInvestor())
                            <span style="color: #aea6a6; font-style: italic;">در انتظار بررسی مدیر...</span>
                            <form method="POST" action="{{ route('exchanges.cancel-request', $exchange) }}" style="margin-top: 8px;">
                                @csrf
                                <button type="submit" class="btn btn-glass btn-glass-danger" style="width:auto;">
                                    <i class="fas fa-times"></i> لغو درخواست
                                </button>
                            </form>
                        @elseif($exchange->status === 'pending')
                            <span style="color: #aea6a6; font-style: italic;">در انتظار بررسی مدیر...</span>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    @else
        <div class="empty-state">
            <h3>هیچ صرافی‌ای اضافه نکرده‌اید</h3>
            <p>برای شروع معاملات، ابتدا یک صرافی اضافه کنید</p>
            <a href="{{ route('exchanges.create') }}" class="btn btn-primary">
                افزودن اولین صرافی
            </a>
        </div>
    @endif
</div>

@if(!auth()->user()?->isInvestor())
    <div id="dexBalanceModal" class="alert-modal-overlay" style="display:none" role="dialog" aria-modal="true" aria-labelledby="dexBalanceTitle">
        <div class="alert-modal-container">
            <div class="alert-modal-content">
                <div class="alert-modal-header">
                    <div class="alert-modal-icon"><i class="fas fa-wallet" aria-hidden="true"></i></div>
                    <h3 id="dexBalanceTitle">موجودی صرافی</h3>
                    <button type="button" class="alert-modal-close" aria-label="بستن" id="dexBalanceClose"><i class="fas fa-times" aria-hidden="true"></i></button>
                </div>
                <div class="alert-modal-body" id="dexBalanceContent" aria-live="polite">در حال دریافت موجودی...</div>
            </div>
        </div>
    </div>
    <div id="exchangeFeesModal" class="alert-modal-overlay" style="display:none" role="dialog" aria-modal="true" aria-labelledby="exchangeFeesTitle">
        <div class="alert-modal-container">
            <div class="alert-modal-content">
                <div class="alert-modal-header">
                    <div class="alert-modal-icon"><i class="fas fa-coins" aria-hidden="true"></i></div>
                    <h3 id="exchangeFeesTitle">ثبت کارمزدها</h3>
                    <button type="button" class="alert-modal-close" aria-label="بستن" title="بستن" id="exchangeFeesClose"><i class="fas fa-times" aria-hidden="true"></i></button>
                </div>
                <form method="POST" class="exchange-fees-form" id="exchangeFeesForm">
                    @csrf
                    @method('PUT')
                    <div class="alert-modal-body">
                        <div class="form-group">
                            <label for="exchangeMakerFee">کارمزد میکر</label>
                            <input id="exchangeMakerFee" type="number" name="maker_fee" min="0" max="1" step="0.00001" required>
                        </div>
                        <div class="form-group">
                            <label for="exchangeTakerFee">کارمزد تیکر</label>
                            <input id="exchangeTakerFee" type="number" name="taker_fee" min="0" max="1" step="0.00001" required>
                        </div>
                    </div>
                    <div class="alert-modal-footer"><button type="submit" class="btn btn-primary">ذخیره کارمزدها</button></div>
                </form>
            </div>
        </div>
    </div>
@endif

<script>
const dexBalanceModal = document.getElementById('dexBalanceModal');
if (dexBalanceModal) {
    const dexBalanceContent = document.getElementById('dexBalanceContent');
    const dexBalanceTitle = document.getElementById('dexBalanceTitle');
    let dexBalanceTrigger = null;
    const closeDexBalance = () => {
        dexBalanceModal.classList.remove('show');
        dexBalanceModal.style.display = 'none';
        dexBalanceTrigger?.focus();
    };
    document.querySelectorAll('.dex-balance-open').forEach(button => button.addEventListener('click', async () => {
        dexBalanceTrigger = button;
        dexBalanceTitle.textContent = `موجودی ${button.dataset.name}`;
        dexBalanceContent.textContent = 'در حال دریافت موجودی...';
        dexBalanceModal.style.display = 'flex';
        requestAnimationFrame(() => dexBalanceModal.classList.add('show'));
        try {
            const response = await fetch(button.dataset.url, { headers: { 'Accept': 'application/json' } });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'دریافت موجودی ناموفق بود.');
            dexBalanceContent.replaceChildren();
            [['کیف پول اسپات', data.spot], ['کیف پول آتی', data.perpetual]].forEach(([label, wallet]) => {
                const section = document.createElement('section');
                const heading = document.createElement('h4');
                heading.textContent = label;
                section.append(heading);
                if (wallet?.total !== null && wallet?.total !== undefined) {
                    const total = document.createElement('p');
                    total.textContent = `ارزش کل: ${Number(wallet.total).toLocaleString('en-US', { maximumFractionDigits: 2 })}`;
                    section.append(total);
                }
                const balances = wallet?.balances || [];
                if (balances.length) {
                    balances.forEach(item => {
                        const row = document.createElement('p');
                        const currency = item.currency || item.coin || '—';
                        row.textContent = `${currency}: ${Number(item.walletBalance).toLocaleString('en-US', { maximumFractionDigits: 8 })}`;
                        section.append(row);
                    });
                } else {
                    const empty = document.createElement('p');
                    empty.textContent = wallet?.error || 'موجودی‌ای یافت نشد.';
                    section.append(empty);
                }
                dexBalanceContent.append(section);
            });
        } catch (error) {
            dexBalanceContent.textContent = error.message || 'دریافت موجودی ناموفق بود.';
        }
    }));
    document.getElementById('dexBalanceClose').addEventListener('click', closeDexBalance);
    dexBalanceModal.addEventListener('click', event => { if (event.target === dexBalanceModal) closeDexBalance(); });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && dexBalanceModal.style.display !== 'none') closeDexBalance();
    });
}

const exchangeFeesModal = document.getElementById('exchangeFeesModal');
if (exchangeFeesModal) {
    const exchangeFeesForm = document.getElementById('exchangeFeesForm');
    const makerFeeInput = document.getElementById('exchangeMakerFee');
    const takerFeeInput = document.getElementById('exchangeTakerFee');
    let exchangeFeesTrigger = null;
    const closeExchangeFees = () => {
        exchangeFeesModal.classList.remove('show');
        exchangeFeesModal.style.display = 'none';
        exchangeFeesTrigger?.focus();
    };
    document.querySelectorAll('.exchange-fees-open').forEach(button => button.addEventListener('click', () => {
        exchangeFeesTrigger = button;
        exchangeFeesForm.action = button.dataset.action;
        makerFeeInput.value = button.dataset.maker;
        takerFeeInput.value = button.dataset.taker;
        exchangeFeesModal.style.display = 'flex';
        requestAnimationFrame(() => exchangeFeesModal.classList.add('show'));
        makerFeeInput.focus();
    }));
    document.getElementById('exchangeFeesClose').addEventListener('click', closeExchangeFees);
    exchangeFeesModal.addEventListener('click', event => {
        if (event.target === exchangeFeesModal) closeExchangeFees();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && exchangeFeesModal.style.display !== 'none') closeExchangeFees();
    });
}

async function switchMode(exchangeId, checkbox) {
            const originalState = checkbox.checked;
            
            try {
                const response = await fetch(`/exchanges/${exchangeId}/switch-mode`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify({
                        is_demo_mode: checkbox.checked
                    })
                });

                const data = await response.json();
                
                if (data.success) {
                    // Update checkbox to reflect the actual database state
                    checkbox.checked = data.is_demo_mode;
                    // Success is silent - no modal shown
                } else {
                    // Revert checkbox state if the switch failed
                    checkbox.checked = originalState;
                    
                    // Translate English error messages to Persian
                    let errorMessage = data.message || 'خطا در تغییر حالت صرافی';
                    
                    // Common English error messages and their Persian translations
                    const errorTranslations = {
                        'Demo credentials are not configured for this exchange.': 'اطلاعات حساب آزمایشی برای این صرافی تنظیم نشده است.',
                        'Demo credentials are not configured for this exchange': 'اطلاعات حساب آزمایشی برای این صرافی تنظیم نشده است.',
                        'Invalid API credentials': 'اطلاعات API نامعتبر است',
                        'API credentials not found': 'اطلاعات API یافت نشد',
                        'Exchange connection failed': 'اتصال به صرافی ناموفق بود',
                        'Unauthorized': 'عدم دسترسی',
                        'Forbidden': 'دسترسی مجاز نیست'
                    };
                    
                    // Check if the error message matches any known English messages
                    if (errorTranslations[errorMessage]) {
                        errorMessage = errorTranslations[errorMessage];
                    }
                    
                    // Show error modal with translated message
                    modernAlert(
                        errorMessage,
                        'error',
                        'خطا در تغییر حالت'
                    );
                }
            } catch (error) {
                console.error('Error switching mode:', error);
                // Revert checkbox state on error
                checkbox.checked = originalState;
                // Show error modal for network/connection errors
                modernAlert(
                    'خطا در برقراری ارتباط با سرور. لطفاً دوباره تلاش کنید.',
                    'error',
                    'خطا در اتصال'
                );
            }
        }

async function testRealConnection(exchangeId) {
    const btn = document.getElementById(`test-real-btn-${exchangeId}`);
    const originalText = btn.textContent;

    btn.textContent = 'در حال تست...';
    btn.disabled = true;

    try {
        const response = await fetch(`/exchanges/${exchangeId}/test-real-connection`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            }
        });

        const data = await response.json();

        if (data.success) {
            btn.textContent = '✓ موفق';
            btn.style.backgroundColor = '#28a745';
            btn.style.color = 'white';
            setTimeout(() => {
                btn.textContent = originalText;
                btn.style.backgroundColor = '';
                btn.style.color = '';
                btn.disabled = false;
            }, 2000);
        } else {
            btn.textContent = '✗ خطا';
            btn.style.backgroundColor = '#dc3545';
            btn.style.color = 'white';
            setTimeout(() => {
                btn.textContent = originalText;
                btn.style.backgroundColor = '';
                btn.style.color = '';
                btn.disabled = false;
            }, 2000);
            modernAlert(
                data.message || 'تست اتصال حساب واقعی ناموفق بود. لطفاً کلیدهای API و تنظیمات شبکه خود را بررسی کنید.',
                'error',
                'خطا در تست اتصال واقعی'
            );
        }
    } catch (error) {
        btn.textContent = '✗ خطا';
        btn.style.backgroundColor = '#dc3545';
        btn.style.color = 'white';
        setTimeout(() => {
            btn.textContent = originalText;
            btn.style.backgroundColor = '';
            btn.style.color = '';
            btn.disabled = false;
        }, 2000);
        modernAlert('خطا در تست اتصال حساب واقعی', 'error', 'خطا در تست اتصال');
    }
}

async function testDemoConnection(exchangeId) {
    const btn = document.getElementById(`test-demo-btn-${exchangeId}`);
    const originalText = btn.textContent;

    btn.textContent = 'در حال تست...';
    btn.disabled = true;

    try {
        const response = await fetch(`/exchanges/${exchangeId}/test-demo-connection`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            }
        });

        const data = await response.json();

        if (data.success) {
            btn.textContent = '✓ موفق';
            btn.style.backgroundColor = '#28a745';
            btn.style.color = 'white';
            setTimeout(() => {
                btn.textContent = originalText;
                btn.style.backgroundColor = '';
                btn.style.color = '';
                btn.disabled = false;
            }, 2000);
        } else {
            btn.textContent = '✗ خطا';
            btn.style.backgroundColor = '#dc3545';
            btn.style.color = 'white';
            setTimeout(() => {
                btn.textContent = originalText;
                btn.style.backgroundColor = '';
                btn.style.color = '';
                btn.disabled = false;
            }, 2000);
            modernAlert(
                data.message || 'تست اتصال حساب دمو ناموفق بود. لطفاً کلیدهای API دمو و تنظیمات شبکه خود را بررسی کنید.',
                'error',
                'خطا در تست اتصال دمو'
            );
        }
    } catch (error) {
        btn.textContent = '✗ خطا';
        btn.style.backgroundColor = '#dc3545';
        btn.style.color = 'white';
        setTimeout(() => {
            btn.textContent = originalText;
            btn.style.backgroundColor = '';
            btn.style.color = '';
            btn.disabled = false;
        }, 2000);
        modernAlert('خطا در تست اتصال حساب دمو', 'error', 'خطا در تست اتصال');
    }
}
</script>
@endsection
