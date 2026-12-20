@extends('layouts.app')

@section('title', 'افزودن صرافی جدید')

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
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }
    .exchange-option {
        border: 2px solid #e9ecef;
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 15px;
        cursor: pointer;
        transition: all 0.3s;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .exchange-option:hover {
        border-color: var(--primary-color);
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(0,123,255,0.15);
    }
    .exchange-option.selected {
        border-color: rgba(59,130,246,0.35);
        background: linear-gradient(135deg, rgba(255,255,255,0.14), rgba(255,255,255,0.08));
        color: #e5e7eb;
        box-shadow: 0 6px 16px rgba(0,0,0,0.18);
    }
    .exchange-info {
        display: flex;
        align-items: center;
    }
    .exchange-logo {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        margin-left: 15px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        font-size: 18px;
        color: white;
    }
    .form-group {
        margin-bottom: 20px;
    }
    .form-group.hidden {
        display: none;
    }
    label {
        display: block;
        margin-bottom: 8px;
        font-weight: 400;
        color: white;
    }
    input {
        width: 100%;
        padding: 12px;
        border: 1px solid #ccc;
        border-radius: 8px;
        font-size: 14px;
        box-sizing: border-box;
        transition: border-color 0.3s, box-shadow 0.3s;
        direction:ltr;
    }
    textarea {
        width: 100%;
        padding: 12px;
        border: 1px solid #ccc;
        border-radius: 8px;
        font-size: 14px;
        box-sizing: border-box;
        transition: border-color 0.3s, box-shadow 0.3s;
        direction:rtl;
    }
    input:focus, textarea:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 8px rgba(0,123,255,0.25);
        outline: none;
    }
    input::placeholder, textarea::placeholder { color: #64748b; opacity: 1; }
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
        color: var(--primary-color);
        text-decoration: none;
        font-weight: 500;
    }
    .back-link:hover {
        text-decoration: underline;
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
        color: var(--primary-color);
    }
    /* Request Type Switch (Tabs) */
    .request-switch {
        display: flex;
        width: 100%;
        gap: 0;
        border: 1px solid var(--border-color);
        border-radius: 12px;
        overflow: hidden;
        margin-bottom: 16px;
        background: rgba(255,255,255,0.04);
        backdrop-filter: blur(6px);
    }
    .request-switch__btn {
        flex: 1;
        background: transparent;
        color: #fff;
        border: none;
        padding: 12px 16px;
        cursor: pointer;
        text-align: center;
        font-weight: 600;
        transition: background 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
    }
    .request-switch__btn + .request-switch__btn { border-right: 1px solid var(--border-color); }
    .request-switch__btn:hover { background: rgba(255,255,255,0.08); }
    .request-switch__btn.active {
        background: linear-gradient(135deg, rgba(255,255,255,0.16), rgba(255,255,255,0.10));
        color: #e5e7eb;
        font-weight: 700;
        box-shadow: 0 6px 16px rgba(0,0,0,0.18);
    }
    .request-switch__btn:focus-visible {
        outline: none;
        box-shadow: 0 0 0 3px rgba(0,123,255,0.25);
    }
    /* Account type toggles */
    .account-type-group {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
    }
    .account-type {
        position: relative;
        display: inline-flex;
        align-items: center;
        cursor: pointer;
    }
    .account-type input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }
    .account-type__box {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 14px;
        border: 1px solid var(--glass-border);
        border-radius: 22px;
        background: linear-gradient(135deg, rgba(255,255,255,0.10), rgba(255,255,255,0.06));
        color: #e5e7eb;
        transition: all 0.2s ease;
        user-select: none;
    }
    .account-type__dot {
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: #6b7280;
        box-shadow: inset 0 0 0 2px rgba(255,255,255,0.2);
    }
    .account-type:hover .account-type__box { background: #243142; }
    .account-type input:checked + .account-type__box {
        border-color: rgba(59,130,246,0.35);
        background: linear-gradient(135deg, rgba(255,255,255,0.16), rgba(255,255,255,0.10));
        color: #f3f4f6;
        box-shadow: 0 6px 16px rgba(0,0,0,0.18);
    }
    .account-type input:checked + .account-type__box .account-type__dot {
        background: #17d80dff;
        box-shadow: inset 0 0 0 2px rgba(0,0,0,0.2);
    }
    .form-card { padding: 28px; }
    .credential-section { margin-bottom: 20px; padding: 18px; border: 1px solid rgba(255,255,255,.2); border-radius: 12px; background: rgba(15,23,42,.28); }
    .credential-section h3 { margin: 0 0 18px; color: #f1f5f9; font-size: 1rem; }
    .credential-section .form-group:last-child { margin-bottom: 0; }
    .form-card .exchange-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; }
    .form-card .exchange-actions .btn { flex: 1 1 200px; width: auto; margin: 0; color: #f1f5f9; }
    .form-card .exchange-hint { display: block; color: #cbd5e1; line-height: 1.7; }
    .form-card .invalid-feedback { color: #fecaca; }
    @media (max-width: 600px) {
        .form-card { padding: 18px; }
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
        <h2 style="text-align: center; margin-bottom: 30px;">درخواست فعال‌سازی صرافی جدید</h2>

        @if(!auth()->user()?->isInvestor())
        <!-- تب‌های انتخاب نوع درخواست -->
        <div class="request-switch">
<button type="button" class="request-switch__btn active" id="switch-own" onclick="switchTab('own')">درخواست اتصال صرافی شخصی</button>
<button type="button" class="request-switch__btn" id="switch-company" onclick="switchTab('company')">درخواست ایجاد صرافی </button>
        </div>

        @if($errors->any())
            <div class="alert alert-error">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @if(!auth()->user()?->isInvestor())
        <!-- هشدار اختصاصی برای تب اتصال با کلیدهای خود -->
        <div id="own-warning" class="warning-box" style="display:block;">
            <h4>⚠️ نکات مهم قبل از ارسال درخواست:</h4>
            <ul>
                <li>دقت کنید که API Key حتماً دارای دسترسی‌های لازم (Futures/Spot) باشد</li>
                <li>برای امنیت بیشتر، حتماً IP های سرور را در پنل صرافی خود محدود کنید</li>
                <li>تأیید صرافی توسط مدیر ممکن است تا ۲۴ ساعت زمان ببرد</li>
                <li>اطلاعات شما به صورت کاملاً امن و رمزگذاری شده ذخیره می‌شود</li>
                <li>شما می‌توانید اطلاعات حساب دمو یا واقعی یا هر دو را وارد کنید</li>
            </ul>
        </div>
        @endif

        <!-- فرم اتصال با کلیدهای خود -->
        <form id="own-form" method="POST" action="{{ route('exchanges.store') }}">
            @csrf
            <input type="hidden" name="form_type" value="own">

            <!-- Exchange Selection -->
            <div class="form-group">
                <label>انتخاب صرافی:</label>
                @if(count($availableExchanges) > 0)
                    @foreach($availableExchanges as $key => $exchange)
                        <div class="exchange-option" data-demo-supported="{{ ($exchange['demo_supported'] ?? true) ? '1' : '0' }}" onclick="selectExchangeOwn('{{ $key }}', '{{ $exchange['color'] }}')" id="own-exchange-{{ $key }}">
                            <div class="exchange-info">
                                <img src="{{ asset('logos/' . $key . '-logo.' . (in_array($key, ['lbank', 'weex']) ? 'svg' : 'png')) }}" alt="{{ subStr($exchange['name'] , 0 , 2) }}" class="exchange-logo" style="background-color: {{ $exchange['color'] }};">
                                <div>
                                    <h4 style="margin: 0;">{{ $exchange['name'] }}</h4>
                                </div>
                            </div>
                            <div>
                                <input type="radio" name="exchange_name" value="{{ $key }}" style="width: auto;" required>
                            </div>
                        </div>
                    @endforeach
                @else
                    <div style="text-align: center; padding: 20px; color: #666;">
                        همه صرافی‌های موجود قبلاً اضافه شده‌اند
                    </div>
                @endif
            </div>

            @if(count($availableExchanges) > 0)
                <!-- API Credentials Form -->
                <div id="credentials-form" class="form-group hidden">
                    <div class="form-group" style="display:flex; align-items:center; justify-content:flex-start; gap:12px;">
                        <button type="button" id="open-api-help" class="btn btn-glass btn-glass-muted is-active" style="padding:6px 10px;">
                            راهنمای دریافت API Key/Secret
                        </button>
                    </div>
                    <div id="dex-credentials" style="display:none;">
                        <div class="form-group dex-lighter"><label for="account_index">شناسه حساب Lighter</label><input id="account_index" name="account_index" value="{{ old('account_index') }}" inputmode="numeric"></div>
                        <div class="form-group dex-lighter"><label for="key_index">شناسه کلید API</label><input id="key_index" name="key_index" value="{{ old('key_index') }}" inputmode="numeric"></div>
                        <div class="form-group dex-aster"><label for="wallet_address">آدرس کیف پول اصلی Aster</label><input id="wallet_address" name="wallet_address" value="{{ old('wallet_address') }}"></div>
                        <div class="form-group dex-aster"><label for="signer_address">آدرس کیف پول API</label><input id="signer_address" name="signer_address" value="{{ old('signer_address') }}"></div>
                        <div class="form-group"><label for="private_key">کلید خصوصی API</label><input id="private_key" name="private_key" type="password" autocomplete="new-password"></div>
                    </div>
                    <div id="centralized-credentials"><div class="credential-section">
                    <h3>اطلاعات حساب واقعی</h3>
                    <div class="form-group">
                        <label for="api_key">کلید API (API Key):</label>
                        <input id="api_key" type="text" name="api_key" autocomplete="off" value="{{ old('api_key') }}"
                               placeholder="مثال: K2IS7FEKFM3G15T4VXVUHY75QCGN4ZT6LEZJ">
                        @error('api_key')
                            <span class="invalid-feedback" role="alert">
                                <strong>{{ $message }}</strong>
                            </span>
                        @enderror
                    </div>

                    <div class="form-group">
                        <label for="api_secret">کلید محرمانه (API Secret):</label>
                        <div class="password-field">
                            <input id="api_secret" type="password" autocomplete="off" name="api_secret"
                                   placeholder="کلید محرمانه صرافی خود را وارد کنید">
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

                    <div class="form-group weex-passphrase" style="display:none;">
                        <label for="api_passphrase">API Passphrase واقعی WEEX:</label>
                        <input id="api_passphrase" type="password" name="api_passphrase" autocomplete="new-password">
                        @error('api_passphrase') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
                    </div>
                    </div>

                    <!-- Demo Credentials Section -->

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
                        <div class="form-group weex-passphrase" style="display:none;">
                            <label for="demo_api_passphrase">API Passphrase دمو WEEX:</label>
                            <input id="demo_api_passphrase" type="password" name="demo_api_passphrase" autocomplete="new-password">
                            @error('demo_api_passphrase') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
                            <small class="exchange-hint">دموی WEEX فقط برای فیوچرز در دسترس است.</small>
                        </div>
                    </div>

                    <small id="demo-unavailable-message" style="display:none;color:#f2a900;">برای LBank در این اتصال، کلید دمو قابل استفاده نیست و فقط حساب واقعی پشتیبانی می‌شود.</small>

                    <div class="exchange-actions">
                        <button type="button" onclick="testRealConnectionCreate()" class="btn btn-glass" id="test-real-btn-create">
                            <i class="fas fa-plug"></i> تست اتصال حساب واقعی
                        </button>

                        <button type="button" onclick="testDemoConnectionCreate()" class="btn btn-glass" id="test-demo-btn-create" style="display: none;">
                            <i class="fas fa-vial"></i> تست اتصال حساب دمو
                        </button>
                        <small class="exchange-hint">این دکمه‌ها فقط تست اتصال هستند و درخواست ارسال نمی‌شود.</small>
                    </div>
                    </div>

                    <button type="submit" class="btn btn-glass btn-glass-primary is-active">
                        ارسال درخواست فعال‌سازی
                    </button>
                </div>
            @endif
        </form>

            <!-- هشدار اختصاصی برای تب درخواست دسترسی صرافی شرکت -->
            <div id="company-warning" class="warning-box" style="display:none;border-radius:8px;">
                <h4>راهنمای درخواست دسترسی صرافی شرکتی:</h4>
                <ul>
                    <li>پس از بررسی و تأیید مدیر، دسترسی حساب شرکتی برای شما فعال می‌شود.</li>
                    <li>نیازی به وارد کردن API Key و Secret نیست؛ کلیدها توسط سایت ایجاد و به شما اختصاص داده میشود.</li>
                    <li>می‌توانید یکی یا هر دو نوع حساب (واقعی و دمو) را انتخاب کنید.</li>
                </ul>
            </div>

            <!-- فرم درخواست دسترسی صرافی شرکت -->
            <form id="company-form" method="POST" action="{{ route('exchanges.company-request.store') }}" style="display:none;">
                @csrf
                <input type="hidden" name="form_type" value="company">

            <!-- انتخاب صرافی برای درخواست شرکت -->
            <div class="form-group">
                <label>انتخاب صرافی:</label>
                @if(count($availableExchanges) > 0)
                    @foreach($availableExchanges as $key => $exchange)
                        @continue(in_array($key, ['lighter', 'aster'], true))
                        <div class="exchange-option" data-demo-supported="{{ ($exchange['demo_supported'] ?? true) ? '1' : '0' }}" onclick="selectExchangeCompany('{{ $key }}', '{{ $exchange['color'] }}')" id="company-exchange-{{ $key }}">
                            <div class="exchange-info">
                                <img src="{{ asset('logos/' . $key . '-logo.' . (in_array($key, ['lbank', 'weex']) ? 'svg' : 'png')) }}" alt="{{ subStr($exchange['name'] , 0 , 2) }}" class="exchange-logo" style="background-color: {{ $exchange['color'] }};">
                                <div>
                                    <h4 style="margin: 0;">{{ $exchange['name'] }}</h4>
                                </div>
                            </div>
                            <div>
                                <input type="radio" name="exchange_name" value="{{ $key }}" style="width: auto;" required>
                            </div>
                        </div>
                    @endforeach
                @else
                    <div style="text-align: center; padding: 20px; color: #666;">
                        همه صرافی‌های موجود قبلاً اضافه شده‌اند
                    </div>
                @endif
            </div>

            <!-- نوع حساب (دمو/واقعی) -->
            <div class="form-group">
                <label>نوع حساب (امکان انتخاب چندگانه):</label>
                <div class="account-type-group">
                    <label class="account-type">
                        <input id="company-type-live" type="checkbox" name="account_types[]" value="live" @checked(in_array('live', old('account_types', [])))>
                        <span class="account-type__box radio-glass">
                            <span class="account-type__dot radio-dot" aria-hidden="true"></span>
                            واقعی (Live)
                        </span>
                    </label>
                    <label class="account-type" id="company-demo-account-option">
                        <input id="company-type-demo" type="checkbox" name="account_types[]" value="demo" @checked(in_array('demo', old('account_types', [])))>
                        <span class="account-type__box radio-glass">
                            <span class="account-type__dot radio-dot" aria-hidden="true"></span>
                            دمو (Demo)
                        </span>
                    </label>
                </div>
                <div id="company-pending-info" style="color:#6b7280; margin-top:8px; display:none; font-size:13px;"></div>
            </div>



            <button type="submit" class="btn btn-glass btn-glass-primary is-active">
                ارسال درخواست ایجاد صرافی
            </button>
        </form>
        @else
            <div class="alert alert-error">
                کاربر سرمایه‌گذار اجازه افزودن صرافی را ندارد.
            </div>
        @endif
    </div>
</div>

<script>
function switchTab(type) {
    const ownForm = document.getElementById('own-form');
    const companyForm = document.getElementById('company-form');
    const tabOwn = document.getElementById('switch-own');
    const tabCompany = document.getElementById('switch-company');
    const ownWarning = document.getElementById('own-warning');
    const companyWarning = document.getElementById('company-warning');

    if (type === 'company') {
        ownForm.style.display = 'none';
        companyForm.style.display = 'block';
        tabOwn.classList.remove('active');
        tabCompany.classList.add('active');
        if (ownWarning) ownWarning.style.display = 'none';
        if (companyWarning) companyWarning.style.display = 'block';
        const credForm = document.getElementById('credentials-form');
        if (credForm) credForm.classList.add('hidden');
    } else {
        ownForm.style.display = 'block';
        companyForm.style.display = 'none';
        tabCompany.classList.remove('active');
        tabOwn.classList.add('active');
        if (ownWarning) ownWarning.style.display = 'block';
        if (companyWarning) companyWarning.style.display = 'none';
    }
}

function selectExchangeOwn(exchangeName, color) {
    // Remove previous selections
    document.querySelectorAll('[id^="own-exchange-"]').forEach(option => {
        option.classList.remove('selected');
        option.style.background = '';
        option.style.color = '';
    });

    // Select current exchange
    const selectedOption = document.getElementById(`own-exchange-${exchangeName}`);
    selectedOption.classList.add('selected');
    selectedOption.style.background = '';
    selectedOption.style.color = '';

    // Check the radio button
    selectedOption.querySelector('input[type="radio"]').checked = true;

    // Show credentials form
    document.getElementById('credentials-form').classList.remove('hidden');
    const isDex = ['lighter', 'aster'].includes(exchangeName);
    document.getElementById('dex-credentials').style.display = isDex ? '' : 'none';
    document.getElementById('centralized-credentials').style.display = isDex ? 'none' : '';
    document.querySelectorAll('.dex-lighter').forEach(element => element.style.display = exchangeName === 'lighter' ? '' : 'none');
    document.querySelectorAll('.dex-aster').forEach(element => element.style.display = exchangeName === 'aster' ? '' : 'none');
    document.querySelectorAll('.weex-passphrase').forEach(element => element.style.display = exchangeName === 'weex' ? '' : 'none');

    // Update form styling to match exchange color
    document.documentElement.style.setProperty('--primary-color', color);

    const demoSupported = selectedOption.dataset.demoSupported !== '0';
    const demoCredentials = document.getElementById('demo-credentials');
    const demoMessage = document.getElementById('demo-unavailable-message');
    const demoTestButton = document.getElementById('test-demo-btn-create');
    if (demoCredentials) demoCredentials.style.display = demoSupported ? '' : 'none';
    if (demoMessage) demoMessage.style.display = exchangeName === 'lbank' ? 'block' : 'none';
    if (!demoSupported) {
        document.getElementById('demo_api_key').value = '';
        document.getElementById('demo_api_secret').value = '';
        if (demoTestButton) demoTestButton.style.display = 'none';
    }
}

function selectExchangeCompany(exchangeName, color) {
    // Remove previous selections
    document.querySelectorAll('[id^="company-exchange-"]').forEach(option => {
        option.classList.remove('selected');
        option.style.background = '';
        option.style.color = '';
    });

    // Select current exchange
    const selectedOption = document.getElementById(`company-exchange-${exchangeName}`);
    selectedOption.classList.add('selected');
    selectedOption.style.background = '';
    selectedOption.style.color = '';

    // Check the radio button
    selectedOption.querySelector('input[type="radio"]').checked = true;

    // Update form styling to match exchange color
    document.documentElement.style.setProperty('--primary-color', color);

    // Apply locks for pending company requests on selected exchange
    applyCompanyTypeLocks(exchangeName);
}

function checkDemoInputs() {
    const demoApiKey = document.getElementById('demo_api_key').value.trim();
    const demoApiSecret = document.getElementById('demo_api_secret').value.trim();
    const demoTestBtn = document.getElementById('test-demo-btn-create');
    const selectedOption = document.querySelector('[id^="own-exchange-"].selected');
    if (selectedOption?.dataset.demoSupported === '0') {
        if (demoTestBtn) demoTestBtn.style.display = 'none';
        return;
    }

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

async function testRealConnectionCreate() {
    const btn = document.getElementById('test-real-btn-create');
    const originalText = btn.textContent;
    const apiKey = document.getElementById('api_key').value;
    const apiSecret = document.getElementById('api_secret').value;
    const exchangeName = document.querySelector('input[name="exchange_name"]:checked')?.value;

    const isDex = ['lighter', 'aster'].includes(exchangeName);
    if (!isDex && (!apiKey || !apiSecret)) {
        modernAlert('لطفاً ابتدا کلید API و کلید محرمانه را وارد کنید.', 'warning', 'اطلاعات ناقص');
        return;
    }

    if (!exchangeName) {
        modernAlert('لطفاً ابتدا یک صرافی انتخاب کنید.', 'warning', 'صرافی انتخاب نشده');
        return;
    }

    btn.textContent = 'در حال تست...';
    btn.disabled = true;

    try {
        const response = await fetch('/exchanges/test-real-connection', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({
                exchange_name: exchangeName,
                api_key: apiKey,
                api_secret: apiSecret,
                api_passphrase: document.getElementById('api_passphrase').value,
                account_index: document.getElementById('account_index')?.value,
                key_index: document.getElementById('key_index')?.value,
                wallet_address: document.getElementById('wallet_address')?.value,
                signer_address: document.getElementById('signer_address')?.value,
                private_key: document.getElementById('private_key')?.value,
                is_demo: false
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
        modernAlert('خطا در برقراری ارتباط با سرور', 'error', 'خطا در تست اتصال');
    }
}

async function testDemoConnectionCreate() {
    const exchangeName = document.querySelector('input[name="exchange_name"]:checked')?.value;
    const demoApiKey = document.getElementById('demo_api_key').value;
    const demoApiSecret = document.getElementById('demo_api_secret').value;
    const button = document.getElementById('test-demo-btn-create');
    const originalText = button.textContent;

    if (!exchangeName || !demoApiKey || !demoApiSecret) {
        modernAlert('لطفاً تمام فیلدهای مورد نیاز را پر کنید', 'warning', 'اطلاعات ناقص');
        return;
    }

    button.disabled = true;
    button.textContent = 'در حال تست...';

    try {
        const response = await fetch('/exchanges/test-demo-connection', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({
                exchange_name: exchangeName,
                api_key: demoApiKey,
                api_secret: demoApiSecret,
                api_passphrase: document.getElementById('demo_api_passphrase').value,
                is_demo: true
            })
        });

        const data = await response.json();

        if (data.success) {
            button.textContent = '✓ موفق';
            button.classList.remove('btn-glass-info','btn-glass-danger');
            button.classList.add('btn-glass-success');
            setTimeout(() => {
                button.textContent = originalText;
                button.classList.remove('btn-glass-success','btn-glass-danger');
                button.classList.add('btn-glass-success');
                button.disabled = false;
            }, 2000);
            modernAlert(data.message || 'تست اتصال حساب دمو موفق بود', 'success', 'تست اتصال موفق');
        } else {
            button.textContent = '✗ خطا';
            button.classList.remove('btn-glass-info','btn-glass-success');
            button.classList.add('btn-glass-danger');
            setTimeout(() => {
                button.textContent = originalText;
                button.classList.remove('btn-glass-success','btn-glass-danger');
                button.classList.add('btn-glass-success');
                button.disabled = false;
            }, 2000);
            modernAlert(data.message || 'خطا در تست اتصال حساب دمو', 'error', 'خطا در تست اتصال');
        }
    } catch (error) {
        button.textContent = '✗ خطا';
        button.classList.remove('btn-glass-success');
        button.classList.add('btn-glass-danger');
        setTimeout(() => {
            button.textContent = originalText;
            button.classList.remove('btn-glass-danger');
            button.classList.add('btn-glass-success');
            button.disabled = false;
        }, 2000);
        modernAlert('خطا در برقراری ارتباط با سرور', 'error', 'خطا در تست اتصال');
    }
}

// ------- API Help Modal (Create) ---------
const ApiHelpCreate = (function(){
    function getSelectedExchange() {
        const el = document.querySelector('#own-form input[name="exchange_name"]:checked');
        return el ? el.value.toLowerCase() : null;
    }
    function helpHtmlFor(exchangeKey){
        const commonWarn = '<div style="margin:10px 0; padding:10px; background:#f9fafb; border:1px dashed #e5e7eb; border-radius:8px; color:#111;">' +
          'توجه: هنگام ساخت کلیدها، دسترسی معاملات (Trade)، اطلاعات بازار (Market Data) و فیوچرز را فعال کنید. IP WhiteList را غیرفعال کنید یا IP سرور را در لیست مجاز قرار دهید.'+
        '</div>';
        switch((exchangeKey||'').toLowerCase()){
            case 'binance':
                return `
                <div>
                    <h4 style="margin:6px 0 10px 0;">Binance</h4>
                    <ol style="line-height:1.9; padding-right:18px; text-align:right;">
                        <li>ورود به حساب: binance.com</li>
                        <li>Profile → API Management</li>
                        <li>Create API را بزنید و یک نام تعیین کنید</li>
                        <li>مجوزهای معاملات Spot و Futures را فعال کنید</li>
                        <li>برای Testnet: futures-testnet.binancefuture.com</li>
                        <li>API Key و Secret را در فرم وارد کنید</li>
                    </ol>
                    ${commonWarn}
                </div>`;
            case 'bybit':
                return `
                <div>
                    <h4 style="margin:6px 0 10px 0;">Bybit</h4>
                    <ol style="line-height:1.9; padding-right:18px; text-align:right;">
                        <li>User Center → API Management</li>
                        <li>Create New Key → تعیین نام</li>
                        <li>Unified/Derivatives را انتخاب و مجوزها را فعال کنید</li>
                        <li>برای Testnet: testnet.bybit.com</li>
                    </ol>
                    ${commonWarn}
                </div>`;
            case 'bingx':
                return `
                <div>
                    <h4 style="margin:6px 0 10px 0;">BingX</h4>
                    <ol style="line-height:1.9; padding-right:18px; text-align:right;">
                        <li>User Center → API Management</li>
                        <li>Create New API → تعیین نام</li>
                        <li>مجوزهای Spot و Futures با سطح دسترسی معاملات</li>
                        <li>در صورت نیاز، محیط Test فعال شود</li>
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
                        <li>این اتصال محیط Sandbox رسمی ندارد؛ کلیدهای واردشده به حساب واقعی متصل می‌شوند.</li>
                    </ol>
                    ${commonWarn}
                </div>`;
            case 'lighter':
                return `
                <div>
                    <h4 style="margin:6px 0 10px 0;">Lighter</h4>
                    <ol style="line-height:1.9; padding-right:18px; text-align:right;">
                        <li>وارد <a href="https://lighter.xyz" target="_blank" rel="noopener noreferrer">Lighter</a> شوید و کیف پول خود را متصل کنید.</li>
                        <li>در بخش مدیریت API حساب، یک کلید API بسازید و شناسه حساب (Account Index) و شناسه کلید (API Key Index) را یادداشت کنید. شناسه‌های ۰ تا ۳ برای برنامه‌های Lighter رزرو شده‌اند؛ از شناسه ۴ تا ۲۵۴ استفاده کنید.</li>
                        <li>کلید خصوصی همان API را در زمان ساخت نگهداری کنید و آن را همراه دو شناسه در فرم وارد کنید.</li>
                    </ol>
                    <p>از کلید خصوصی یا عبارت بازیابی کیف پول اصلی به جای کلید خصوصی API استفاده نکنید.</p>
                </div>`;
            case 'aster':
                return `
                <div>
                    <h4 style="margin:6px 0 10px 0;">Aster</h4>
                    <ol style="line-height:1.9; padding-right:18px; text-align:right;">
                        <li>وارد <a href="https://www.asterdex.com" target="_blank" rel="noopener noreferrer">Aster</a> شوید و کیف پول اصلی خود را متصل کنید.</li>
                        <li>در بخش مدیریت API یک کیف پول API بسازید یا ثبت کنید و دسترسی لازم برای معامله را به آن بدهید.</li>
                        <li>آدرس کیف پول اصلی را در فیلد مربوط و آدرس کیف پول API را در فیلد آدرس امضاکننده وارد کنید.</li>
                        <li>کلید خصوصی کیف پول API را در فیلد کلید خصوصی API وارد کنید.</li>
                    </ol>
                    <p>از کلید خصوصی یا عبارت بازیابی کیف پول اصلی استفاده نکنید.</p>
                </div>`;
            default:
                return `<div>لطفاً ابتدا صرافی را انتخاب کنید تا راهنما نمایش داده شود.</div>`;
        }
    }
    function show(){
        const key = getSelectedExchange();
        const html = helpHtmlFor(key);
        showAlertModal({ title: 'راهنمای دریافت اطلاعات اتصال', message: '', type: 'info' });
        const msgEl = document.getElementById('alertModalMessage');
        if (msgEl) { msgEl.innerHTML = html; }
    }
    return { show };
})();

// Check demo inputs on page load
document.addEventListener('DOMContentLoaded', function() {
    checkDemoInputs();
    const formType = @json(old('form_type') ?? 'own');
    const oldExchange = @json(old('exchange_name'));
    switchTab(formType === 'company' ? 'company' : 'own');

    const helpBtn = document.getElementById('open-api-help');
    if (helpBtn) helpBtn.addEventListener('click', function(){ ApiHelpCreate.show(); });

    // Client-side validation: ensure at least one account type selected for company request
    const companyForm = document.getElementById('company-form');
    if (companyForm) {
        companyForm.addEventListener('submit', function(e) {
            const checkedCount = document.querySelectorAll('input[name="account_types[]"]:checked').length;
            if (checkedCount === 0) {
                e.preventDefault();
                if (typeof modernAlert === 'function') {
                    modernAlert('لطفاً حداقل یک نوع حساب (دمو یا واقعی) را انتخاب کنید.', 'warning', 'نوع حساب نامعتبر');
                } else {
                    alert('لطفاً حداقل یک نوع حساب (دمو یا واقعی) را انتخاب کنید.');
                }
            }
        });
    }

    // Inject pending company requests map for gating
    window.pendingCompanyMap = window.pendingCompanyMap || @json($pendingCompanyMap ?? []);
    if (oldExchange) {
        const option = document.getElementById((formType === 'company' ? 'company-exchange-' : 'own-exchange-') + oldExchange);
        if (option) option.click();
    }
});

function applyCompanyTypeLocks(exchangeName) {
    const map = window.pendingCompanyMap || {};
    const pendingTypes = map[exchangeName] || [];
    const liveCb = document.getElementById('company-type-live');
    const demoCb = document.getElementById('company-type-demo');
    const infoEl = document.getElementById('company-pending-info');
    const selectedOption = document.getElementById('company-exchange-' + exchangeName);
    const demoSupported = selectedOption?.dataset.demoSupported !== '0';
    const demoLabel = document.getElementById('company-demo-account-option');

    // Reset state
    [liveCb, demoCb].forEach(cb => {
        if (!cb) return;
        cb.disabled = false;
        cb.checked = false;
        const box = cb.closest('.account-type')?.querySelector('.account-type__box');
        if (box) box.style.opacity = '1';
    });
    if (demoCb) {
        demoCb.disabled = !demoSupported;
        demoCb.checked = false;
    }
    if (demoLabel) demoLabel.style.display = demoSupported ? '' : 'none';
    if (infoEl) { infoEl.style.display = 'none'; infoEl.textContent = ''; }

    // Apply locks
    let messages = [];
    if (pendingTypes.includes('live') && liveCb) {
        liveCb.disabled = true;
        const box = liveCb.closest('.account-type')?.querySelector('.account-type__box');
        if (box) box.style.opacity = '0.5';
        messages.push('واقعی');
    }
    if (pendingTypes.includes('demo') && demoCb) {
        demoCb.disabled = true;
        const box = demoCb.closest('.account-type')?.querySelector('.account-type__box');
        if (box) box.style.opacity = '0.5';
        messages.push('دمو');
    }

    if (messages.length > 0 && infoEl) {
        infoEl.style.display = 'block';
        infoEl.textContent = 'برای '+ messages.join(' و ') +' این صرافی درخواست در انتظار بررسی دارید؛ ' ;
    }
}
</script>
@endsection
