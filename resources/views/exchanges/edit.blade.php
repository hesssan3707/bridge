@extends('layouts.app')

@section('title', 'ویرایش اطلاعات صرافی')

@push('styles')
<style>
    .container {
        width: 100%;
        max-width: 600px;
        margin: auto;
    }
    .form-card {
        padding: 20px;
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.4);
    }
    .exchange-header {
        text-align: center;
        margin-bottom: 30px;
        padding: 20px;
        border-radius: 10px;
        color: white;
    }
    .exchange-logo {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        margin: 0 auto 15px auto;
        background: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        font-size: 24px;
        color: {{ $exchange->exchange_color }};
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
    .form-group {
        margin-bottom: 20px;
    }
    label {
        display: block;
        margin-bottom: 8px;
        font-weight: 400;
        color: #ffffff;
    }
    input {
        width: 100%;
        padding: 12px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        font-size: 14px;
        box-sizing: border-box;
        transition: border-color 0.3s, box-shadow 0.3s;
        direction:ltr;
    }
    textarea {
        width: 100%;
        padding: 12px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        font-size: 14px;
        box-sizing: border-box;
        transition: border-color 0.3s, box-shadow 0.3s;
        direction:rtl;
    }
    input:focus, textarea:focus {
        border-color: {{ $exchange->exchange_color }};
        box-shadow: 0 0 8px rgba(0,123,255,0.25);
        outline: none;
    }
    .btn {
        width: 100%;
        padding: 14px;
        color: #000000;
        border: none;
        border-radius: 8px;
        font-size: 16px;
        font-weight: bold;
        margin-top: 10px;
        cursor: pointer;
        transition: opacity 0.3s;
    }
    .btn:hover {
        opacity: 0.9;
    }
    .invalid-feedback {
        color: var(--error-text);
        font-size: 14px;
        margin-top: 5px;
        display: block;
    }
    .alert {
        padding: 12px 16px;
        border-radius: 8px;
        margin-bottom: 20px;
        text-align: center;
    }
    .alert-error {
        background-color: #f8d7da;
        color: #842029;
        border: 1px solid #f5c2c7;
    }
    .back-link {
        display: inline-block;
        margin-bottom: 20px;
        color: {{ $exchange->exchange_color }};
        text-decoration: none;
        font-weight: 500;
    }
    .back-link:hover {
        text-decoration: underline;
    }
    .current-info {
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 20px;
    }
    .masked-key {
        font-family: monospace;
        background: #e9ecef;
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 12px;
    }
    .password-field {
        position: relative;
    }
    .password-toggle {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        cursor: pointer;
        color: #666;
        font-size: 18px;
        user-select: none;
    }
    .password-toggle:hover {
        color: {{ $exchange->exchange_color }};
    }
    .form-card { padding: 28px; }
    .exchange-header { margin: 0 0 22px; padding: 8px 0; }
    .exchange-header h2 { margin: 0; }
    .exchange-details-grid { gap: 12px; margin-bottom: 18px; }
    .detail-item { background: rgba(255,255,255,.9); }
    .detail-value { overflow-wrap: anywhere; }
    .credential-section { margin-bottom: 20px; padding: 18px; border: 1px solid rgba(255,255,255,.2); border-radius: 12px; background: rgba(15,23,42,.28); }
    .credential-section h3 { margin: 0 0 18px; color: #f1f5f9; font-size: 1rem; }
    .credential-section .form-group:last-child { margin-bottom: 0; }
    .form-card input:not([type=hidden]), .form-card textarea { border: 1px solid #ccc; background: #fff; color: #333; font-family: inherit; }
    .form-card input:focus, .form-card textarea:focus { border-color: var(--primary-color); }
    .form-card input::placeholder, .form-card textarea::placeholder { color: #64748b; opacity: 1; }
    .form-card .invalid-feedback { color: #fecaca; }
    .form-card .exchange-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; }
    .form-card .exchange-actions .btn { flex: 1 1 200px; width: auto; margin: 0; color: #f1f5f9; }
    .form-card .exchange-hint { display: block; color: #cbd5e1; line-height: 1.7; }
    .form-card .exchange-submit { background: linear-gradient(90deg, var(--primary-color), var(--primary-hover)); color: #fff; }
    @media (max-width: 600px) {
        .form-card { padding: 18px; }
        .exchange-details-grid { grid-template-columns: 1fr; }
        .credential-section { padding: 14px; }
    }
</style>
@endpush

@section('content')
<div class="glass-card container">
    <div class="form-card">
        <a href="{{ route('exchanges.index') }}" class="btn btn-glass btn-glass-primary is-active" style="width:95%; margin-bottom:12px;text-decoration:none">
            بازگشت به مدیریت صرافی‌ها
        </a>
        <div class="exchange-header">
            <h2>ویرایش اطلاعات {{ $exchange->exchange_display_name }}</h2>
        </div>

        @if($errors->any())
            <div class="alert alert-error">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @if(!auth()->user()?->isInvestor())
        <div class="exchange-details-grid">
            <div class="detail-item">
                <div class="detail-label">کلید API</div>
                <div class="detail-value">{{ $exchange->masked_api_key }}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">وضعیت</div>
                <div class="detail-value"><span style="color:
                        @if($exchange->is_active) #28a745
                        @elseif($exchange->status === 'pending') #ffc107
                        @else #dc3545 @endif">
                        @if($exchange->is_active)
                            فعال
                        @elseif($exchange->status === 'pending')
                            در انتظار تأیید
                        @else
                            {{ $exchange->status === 'rejected' ? 'رد شده' : 'غیرفعال' }}
                        @endif
                    </span></div>
            </div>
        </div>
        @endif

        @if(!auth()->user()?->isInvestor())
        <div class="warning-box">
            <h4>⚠️ نکات مهم:</h4>
            <ul>
                <li>با تغییر اطلاعات API، صرافی غیرفعال شده و نیاز به تأیید مجدد مدیر خواهد داشت</li>
                <li>تا زمان تأیید، امکان استفاده از این صرافی وجود نخواهد داشت</li>
                <li>اطلاعات جدید به صورت امن و رمزگذاری شده ذخیره می‌شود</li>
                <li>حتماً API Key جدید دارای مجوزهای لازم باشد</li>
				<li>شما میتوانید اطلاعات حساب دمو یا واقعی یا هردو را وارد کنید</li>
            </ul>
        </div>
        @endif

        @if(!auth()->user()?->isInvestor())
        <form method="POST" action="{{ route('exchanges.update', $exchange) }}">
            @csrf
            @method('PUT')

            @if(in_array($exchange->exchange_name, ['lighter', 'aster'], true))
                <p>پس از ویرایش، اتصال دوباره توسط مدیر بررسی می‌شود. فقط کلید خصوصی API را وارد کنید.</p>
                @if($exchange->exchange_name === 'lighter')
                    <div class="form-group"><label for="account_index">شناسه حساب Lighter</label><input id="account_index" name="account_index" value="{{ old('account_index', $exchange->dex_credentials['account_index'] ?? '') }}" required></div>
                    <div class="form-group"><label for="key_index">شناسه کلید API</label><input id="key_index" name="key_index" value="{{ old('key_index', $exchange->dex_credentials['key_index'] ?? '') }}" required></div>
                @else
                    <div class="form-group"><label for="wallet_address">آدرس کیف پول اصلی Aster</label><input id="wallet_address" name="wallet_address" value="{{ old('wallet_address', $exchange->dex_credentials['wallet_address'] ?? '') }}" required></div>
                    <div class="form-group"><label for="signer_address">آدرس کیف پول API</label><input id="signer_address" name="signer_address" value="{{ old('signer_address', $exchange->dex_credentials['signer_address'] ?? '') }}" required></div>
                @endif
                <div class="form-group"><label for="private_key">کلید خصوصی API جدید (در صورت تغییر)</label><input id="private_key" name="private_key" type="password" autocomplete="new-password"></div>
            @else
            <div class="form-group" style="display:flex; align-items:center; justify-content:flex-start; gap:12px;">
                <button type="button" id="open-api-help-edit" class="btn btn-glass btn-glass-muted is-active" style="padding:6px 10px;">
                    راهنمای دریافت API Key/Secret
                </button>
            </div>

            <div class="credential-section">
            <h3>اطلاعات حساب واقعی</h3>
            <div class="form-group">
                <label for="api_key">کلید API جدید (API Key):</label>
                <input id="api_key" type="text" name="api_key" autocomplete="off" value="{{ old('api_key') }}" placeholder="کلید API جدید صرافی خود را وارد کنید">
                @error('api_key')
                    <span class="invalid-feedback" role="alert">
                        <strong>{{ $message }}</strong>
                    </span>
                @enderror
            </div>

            <div class="form-group">
                <label for="api_secret">کلید محرمانه جدید (API Secret):</label>
                <div class="password-field">
                    <input id="api_secret" type="password" name="api_secret" autocomplete="off" placeholder="کلید محرمانه جدید صرافی خود را وارد کنید">
                    <span class="password-toggle" onclick="togglePassword('api_secret')">
                        <i id="api_secret-icon" class="fas fa-eye"></i>
                    </span>
                </div>
                @error('api_secret')
                    <span class="invalid-feedback" role="alert">
                        <strong>{{ $message }}</strong>
                    </span>
                @enderror
            </div>

            @if($exchange->exchange_name === 'weex')
            <div class="form-group">
                <label for="api_passphrase">API Passphrase واقعی WEEX:</label>
                <input id="api_passphrase" type="password" name="api_passphrase" autocomplete="new-password">
                @error('api_passphrase') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
            </div>
            @endif
            </div>

            <!-- Demo Credentials Section -->

            @if($exchange->supportsDemo())
            <div id="demo-credentials" class="credential-section">
                <h3>اطلاعات حساب دمو</h3>
                <div class="form-group">
                    <label for="demo_api_key">کلید API دمو (Demo API Key):</label>
                    <input id="demo_api_key" type="text" name="demo_api_key" autocomplete="off" value="{{ old('demo_api_key') }}"
                           placeholder="کلید API حساب دمو خود را وارد کنید" oninput="checkDemoInputs()">
                    @error('demo_api_key')
                        <span class="invalid-feedback" role="alert">
                            <strong>{{ $message }}</strong>
                        </span>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="demo_api_secret">کلید محرمانه دمو (Demo API Secret):</label>
                    <div class="password-field">
                        <input id="demo_api_secret" type="password" autocomplete="off" name="demo_api_secret"
                               placeholder="کلید محرمانه حساب دمو خود را وارد کنید" oninput="checkDemoInputs()">
                        <span class="password-toggle" onclick="togglePassword('demo_api_secret')">
                            <i id="demo_api_secret-icon" class="fas fa-eye"></i>
                        </span>
                    </div>
                    @error('demo_api_secret')
                        <span class="invalid-feedback" role="alert">
                            <strong>{{ $message }}</strong>
                        </span>
                    @enderror
                </div>
                @if($exchange->exchange_name === 'weex')
                <div class="form-group">
                    <label for="demo_api_passphrase">API Passphrase دمو WEEX:</label>
                    <input id="demo_api_passphrase" type="password" name="demo_api_passphrase" autocomplete="new-password">
                    @error('demo_api_passphrase') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
                    <small class="exchange-hint">دموی WEEX فقط برای فیوچرز در دسترس است.</small>
                </div>
                @endif
            </div>
            @else
                <small style="color:#f2a900;">برای LBank در این اتصال، کلید دمو قابل استفاده نیست و فقط حساب واقعی پشتیبانی می‌شود.</small>
            @endif

            @endif
            <div class="exchange-actions">
                <button type="button" onclick="testRealConnectionEdit()" class="btn btn-glass" id="test-real-btn-edit">
                    <i class="fas fa-plug"></i> تست اتصال حساب واقعی
                </button>
                
                @if($exchange->supportsDemo())
                <button type="button" onclick="testDemoConnectionEdit()" class="btn btn-glass" id="test-demo-btn-edit" style="display: none;">
                    <i class="fas fa-vial"></i> تست اتصال حساب دمو
                </button>
                @endif
                <small class="exchange-hint">این دکمه‌ها فقط تست اتصال هستند و درخواست ارسال نمی‌شود.</small>
            </div>
            <div class="form-group">
                <label for="reason">دلیل تغییر (اختیاری):</label>
                <textarea id="reason" name="reason" rows="3"
                          placeholder="دلیل تغییر اطلاعات را بنویسید...">{{ old('reason') }}</textarea>
                @error('reason')
                    <span class="invalid-feedback" role="alert">
                        <strong>{{ $message }}</strong>
                    </span>
                @enderror
            </div>

            <button type="submit" class="btn exchange-submit">
                ارسال درخواست به‌روزرسانی
            </button>
        </form>
        @else
            <div class="alert alert-error">
                شما اجازه ویرایش اطلاعات صرافی را ندارید.
            </div>
        @endif

        @if($exchange->status === 'pending' && !auth()->user()?->isInvestor())
        <form method="POST" action="{{ route('exchanges.cancel-request', $exchange) }}" style="margin-top: 10px;">
            @csrf
            <button type="submit" class="btn btn-glass btn-glass-danger">لغو درخواست در انتظار</button>
        </form>
        @endif
    </div>
</div>

<script>
function checkDemoInputs() {
    const keyInput = document.getElementById('demo_api_key');
    const secretInput = document.getElementById('demo_api_secret');
    const demoTestBtn = document.getElementById('test-demo-btn-edit');
    if (!keyInput || !secretInput || !demoTestBtn) return;
    const demoApiKey = keyInput.value.trim();
    const demoApiSecret = secretInput.value.trim();
    
    if (demoApiKey && demoApiSecret) {
        demoTestBtn.style.display = 'inline-block';
    } else {
        demoTestBtn.style.display = 'none';
    }
}

function togglePassword(fieldId) {
    const field = document.getElementById(fieldId);
    const icon = document.getElementById(fieldId + '-icon');
    
    if (field.type === 'password') {
        field.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        field.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}

async function testRealConnectionEdit() {
    const btn = document.getElementById('test-real-btn-edit');
    const originalText = btn.textContent;
    const apiKey = document.getElementById('api_key')?.value;
    const apiSecret = document.getElementById('api_secret')?.value;
    const exchangeId = {{ $exchange->id }};

    const isDex = {{ in_array($exchange->exchange_name, ['lighter', 'aster'], true) ? 'true' : 'false' }};
    if (!isDex && (!apiKey || !apiSecret)) {
        modernAlert('لطفاً ابتدا کلید API و کلید محرمانه را وارد کنید.', 'warning', 'اطلاعات ناقص');
        return;
    }

    btn.textContent = 'در حال تست...';
    btn.disabled = true;

    try {
        const response = await fetch(`/exchanges/${exchangeId}/test-real-connection`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({
                api_key: apiKey,
                api_secret: apiSecret,
                api_passphrase: document.getElementById('api_passphrase')?.value,
                account_index: document.getElementById('account_index')?.value,
                key_index: document.getElementById('key_index')?.value,
                wallet_address: document.getElementById('wallet_address')?.value,
                signer_address: document.getElementById('signer_address')?.value,
                private_key: document.getElementById('private_key')?.value
            })
        });

        const data = await response.json();

        if (data.success) {
            btn.textContent = '✓ موفق';
            btn.classList.remove('btn-glass-info','btn-glass-danger');
            btn.classList.add('btn-glass-success');
            setTimeout(() => {
                btn.textContent = originalText;
                btn.classList.remove('btn-glass-success','btn-glass-danger');
                btn.classList.add('btn-glass-info');
                btn.disabled = false;
            }, 2000);
        } else {
            btn.textContent = '✗ خطا';
            btn.classList.remove('btn-glass-info','btn-glass-success');
            btn.classList.add('btn-glass-danger');
            setTimeout(() => {
                btn.textContent = originalText;
                btn.classList.remove('btn-glass-success','btn-glass-danger');
                btn.classList.add('btn-glass-info');
                btn.disabled = false;
            }, 2000);
            modernAlert(data.message || 'خطا در تست اتصال حساب واقعی', 'error', 'خطا در تست اتصال');
        }
    } catch (error) {
        btn.textContent = '✗ خطا';
        btn.classList.remove('btn-glass-info','btn-glass-success');
        btn.classList.add('btn-glass-danger');
        setTimeout(() => {
            btn.textContent = originalText;
            btn.classList.remove('btn-glass-success','btn-glass-danger');
            btn.classList.add('btn-glass-info');
            btn.disabled = false;
        }, 2000);
        modernAlert('خطا در تست اتصال حساب واقعی', 'error', 'خطا در تست اتصال');
    }
}

async function testDemoConnectionEdit() {
    const btn = document.getElementById('test-demo-btn-edit');
    const originalText = btn.textContent;
    const demoApiKey = document.getElementById('demo_api_key').value;
    const demoApiSecret = document.getElementById('demo_api_secret').value;
    const exchangeId = {{ $exchange->id }};

    if (!demoApiKey || !demoApiSecret) {
        modernAlert('لطفاً ابتدا کلید API و کلید محرمانه دمو را وارد کنید.', 'warning', 'اطلاعات ناقص');
        return;
    }

    btn.textContent = 'در حال تست...';
    btn.disabled = true;

    try {
        const response = await fetch(`/exchanges/${exchangeId}/test-demo-connection`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({
                demo_api_key: demoApiKey,
                demo_api_secret: demoApiSecret,
                demo_api_passphrase: document.getElementById('demo_api_passphrase')?.value
            })
        });

        const data = await response.json();

        if (data.success) {
            btn.textContent = '✓ موفق';
            btn.classList.remove('btn-glass-info','btn-glass-danger');
            btn.classList.add('btn-glass-success');
            setTimeout(() => {
                btn.textContent = originalText;
                btn.classList.remove('btn-glass-success','btn-glass-danger');
                btn.classList.add('btn-glass-success');
                btn.disabled = false;
            }, 2000);
        } else {
            btn.textContent = '✗ خطا';
            btn.classList.remove('btn-glass-info','btn-glass-success');
            btn.classList.add('btn-glass-danger');
            setTimeout(() => {
                btn.textContent = originalText;
                btn.classList.remove('btn-glass-success','btn-glass-danger');
                btn.classList.add('btn-glass-success');
                btn.disabled = false;
            }, 2000);
            modernAlert(data.message || 'خطا در تست اتصال حساب دمو', 'error', 'خطا در تست اتصال');
        }
    } catch (error) {
        btn.textContent = '✗ خطا';
        btn.classList.remove('btn-glass-success');
        btn.classList.add('btn-glass-danger');
        setTimeout(() => {
            btn.textContent = originalText;
            btn.classList.remove('btn-glass-danger');
            btn.classList.add('btn-glass-success');
            btn.disabled = false;
        }, 2000);
        modernAlert('خطا در تست اتصال حساب دمو', 'error', 'خطا در تست اتصال');
    }
}

// Check demo inputs on page load
document.addEventListener('DOMContentLoaded', function() {
    checkDemoInputs();
    const helpBtn = document.getElementById('open-api-help-edit');
    if (helpBtn) helpBtn.addEventListener('click', function(){ ApiHelpEdit.show(); });
});

// ------- API Help Modal (Edit) ---------
const ApiHelpEdit = (function(){
    const exchangeKey = ('{{ strtolower($exchange->exchange_name) }}' || '').toLowerCase();
    function helpHtmlFor(exchangeKey){
        const commonWarn = '<div style="margin:10px 0; padding:10px; background:#f9fafb; border:1px dashed #e5e7eb; border-radius:8px; color:#111;">' +
          'توجه: هنگام ساخت کلیدها، دسترسی معاملات (Trade)، اطلاعات بازار (Market Data) و فیوچرز را فعال کنید. IP WhiteList را غیرفعال کنید یا IP سرور را در لیست مجاز قرار دهید.'+
        '</div>';
        switch((exchangeKey||'').toLowerCase()){
            case 'binance':
                return `
                <div>
                    <h4 style=\"margin:6px 0 10px 0;\">Binance</h4>
                    <ol style=\"line-height:1.9; padding-right:18px; text-align:right;\">
                        <li>Profile → API Management → Create API</li>
                        <li>فعال‌سازی Enable Futures و مجوز معاملات Spot/Futures</li>
                        <li>برای Testnet: futures-testnet.binancefuture.com</li>
                        <li>API Key و Secret را در فرم وارد کنید</li>
                    </ol>
                    ${commonWarn}
                </div>`;
            case 'bybit':
                return `
                <div>
                    <h4 style=\"margin:6px 0 10px 0;\">Bybit</h4>
                    <ol style=\"line-height:1.9; padding-right:18px; text-align:right;\">
                        <li>User Center → API Management → Create New Key</li>
                        <li>Unified Trading/Derivatives را انتخاب و مجوزها را فعال کنید</li>
                        <li>برای Testnet: testnet.bybit.com</li>
                    </ol>
                    ${commonWarn}
                </div>`;
            case 'bingx':
                return `
                <div>
                    <h4 style=\"margin:6px 0 10px 0;\">BingX</h4>
                    <ol style=\"line-height:1.9; padding-right:18px; text-align:right;\">
                        <li>User Center → API Management → Create New API</li>
                        <li>مجوزهای Spot/Futures با Trade را فعال کنید</li>
                        <li>کلیدها را در فرم وارد کنید</li>
                    </ol>
                    ${commonWarn}
                </div>`;
            case 'lbank':
                return `
                <div>
                    <h4 style="margin:6px 0 10px 0;">LBank</h4>
                    <ol style="line-height:1.9; padding-right:18px; text-align:right;">
                        <li>حساب را به نسخهٔ V3 ارتقا دهید و سپس از بخش API Management کلید API V3 و Secret بسازید.</li>
                        <li>مجوزهای خواندن و معاملهٔ Spot و Perpetual را فعال کنید.</li>
                        <li>دسترسی ثبت سفارش OpenAPI V3 در حالت Beta است؛ برای فعال‌سازی آن با تیم BD صرافی تماس بگیرید.</li>
                        <li>این اتصال به حساب واقعی متصل می‌شود و محیط Sandbox رسمی در تنظیمات اتصال وجود ندارد.</li>
                    </ol>
                    ${commonWarn}
                </div>`;
            default:
                return `<div>راهنمای این صرافی در حال حاضر موجود نیست.</div>`;
        }
    }
    function show(){
        showAlertModal({ title: 'راهنمای دریافت API Key و Secret', message: '', type: 'info' });
        const contentEl = document.getElementById('alertModalMessage');
        if (contentEl) contentEl.innerHTML = helpHtmlFor(exchangeKey);
    }
    return { show };
})();
</script>
@endsection
