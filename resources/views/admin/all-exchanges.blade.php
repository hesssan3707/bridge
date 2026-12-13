@extends('layouts.app')

@section('body-class', 'admin-page')

@section('title', 'همه صرافی‌ها')

@push('styles')
<style>
    * {
        box-sizing: border-box;
    }
    
    body {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        min-height: 100vh;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }
    
    .admin-container {
        max-width: 1400px;
        margin: 0 auto;
        padding: 20px;
    }
    
    .admin-header {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        border-radius: 20px;
        padding: 30px;
        margin-bottom: 30px;
        text-align: center;
        border: 1px solid rgba(255, 255, 255, 0.2);
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    }
    
    .admin-header h1 {
        margin: 0;
        color: #2c3e50;
        font-size: 2.5rem;
        font-weight: 700;
        background: linear-gradient(135deg, #667eea, #764ba2);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        background-clip: text;
    }
    
    .admin-nav {
        display: flex;
        justify-content: center;
        gap: 15px;
        margin-top: 20px;
        flex-wrap: wrap;
    }
    
    .nav-btn {
        background: linear-gradient(135deg, #667eea, #764ba2);
        color: white;
        text-decoration: none;
        padding: 12px 24px;
        border-radius: 50px;
        font-weight: 600;
        transition: all 0.3s ease;
        border: none;
        cursor: pointer;
        box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
    }
    
    .nav-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
        color: white;
        text-decoration: none;
    }
    
    .nav-btn.active {
        background: linear-gradient(135deg, #764ba2, #667eea);
        box-shadow: 0 6px 20px rgba(118, 75, 162, 0.4);
    }
    
    .content-card {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        border-radius: 20px;
        padding: 30px;
        border: 1px solid rgba(255, 255, 255, 0.2);
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    }
    
    .table-container {
        overflow-x: hidden;
        border-radius: 15px;
        background: white;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
    }
    .exchanges-table {
        background: #ffffff;
        border-radius: 12px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        overflow: hidden;
        border: 1px solid #e9ecef;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        margin: 0;
        background: white;
    }
    
    th, td {
        padding: 20px 15px;
        text-align: right;
        border-bottom: 1px solid #f0f0f0;
    }
    
    th {
        background: linear-gradient(135deg, #f8f9fa, #e9ecef);
        font-weight: 700;
        color: #2c3e50;
        font-size: 0.95rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 2px solid #dee2e6;
    }
    
    tr:hover {
        background: linear-gradient(135deg, #f8f9fa, #ffffff);
        transform: scale(1.01);
        transition: all 0.3s ease;
    }
    .exchange-info {
        display: flex;
        align-items: center;
    }
    .exchange-logo {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        margin-left: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        font-size: 12px;
        color: white;
    }
    .status-badge {
        display: inline-block;
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 11px;
        font-weight: bold;
    }
    .status-active {
        background-color: #d1e7dd;
        color: #0f5132;
    }
    .status-pending {
        background-color: #fff3cd;
        color: #664d03;
    }
    .status-rejected {
        background-color: #f8d7da;
        color: #842029;
    }
    .status-suspended {
        background-color: #e2e3e5;
        color: #41464b;
    }
    .default-badge {
        background-color: #cff4fc;
        color: #055160;
        margin-right: 5px;
        font-size: 10px;
    }
    .btn {
        padding: 10px 20px;
        border: none;
        border-radius: 25px;
        cursor: pointer;
        font-size: 0.9rem;
        font-weight: 600;
        text-decoration: none;
        display: inline-block;
        margin: 3px;
        transition: all 0.3s ease;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    }
    
    .btn:hover {
        transform: translateY(-2px);
        text-decoration: none;
    }
    
    .btn-success {
        background: linear-gradient(135deg, #28a745, #20c997);
        color: white;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }
    
    .btn-success:hover {
        background: linear-gradient(135deg, #20c997, #28a745);
        box-shadow: 0 8px 25px rgba(40, 167, 69, 0.3);
        color: white;
    }
    
    .btn-warning {
        background: linear-gradient(135deg, #ffc107, #ffca2c);
        color: #212529;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }
    
    .btn-warning:hover {
        background: linear-gradient(135deg, #ffca2c, #ffc107);
        box-shadow: 0 8px 25px rgba(255, 193, 7, 0.3);
        color: #212529;
    }
    
    .btn-danger {
        background: linear-gradient(135deg, #dc3545, #e74c3c);
        color: white;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }
    
    .btn-danger:hover {
        background: linear-gradient(135deg, #e74c3c, #dc3545);
        box-shadow: 0 8px 25px rgba(220, 53, 69, 0.3);
        color: white;
    }
    
    .btn-info {
        background: linear-gradient(135deg, #17a2b8, #20c997);
        color: white;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }
    
    .btn-info:hover {
        background: linear-gradient(135deg, #20c997, #17a2b8);
        box-shadow: 0 8px 25px rgba(23, 162, 184, 0.3);
        color: white;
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
    .admin-nav-links {
        margin-bottom: 20px;
        text-align: center;
    }
    .admin-nav-links a {
        display: inline-block;
        padding: 10px 20px;
        margin: 0 5px;
        background-color: var(--primary-color);
        color: white;
        text-decoration: none;
        border-radius: 8px;
        font-weight: bold;
    }
    .admin-nav-links a:hover {
        opacity: 0.8;
    }
    .admin-nav-links a.active {
        background-color: var(--primary-hover, #5a32a3) !important;
        opacity: 1;
    }
    .admin-nav-links a.active {
        background-color: var(--primary-hover);
    }
    .masked-key {
        font-family: monospace;
        font-size: 10px;
    }
    .notes-cell {
        max-width: 200px;
        word-wrap: break-word;
        font-size: 11px;
    }
    .action-form {
        display: inline;
    }

    /* Mobile Responsive Styles */
    @media (max-width: 768px) {
        .container {
            padding: 0;
            margin: 0 auto;
            width: 100%;
        }

        .admin-header {
            padding: 15px;
            margin: 10px;
            width: calc(100% - 20px);
            box-sizing: border-box;
        }

        .admin-header h2 {
            font-size: 1.3em;
            margin: 0;
        }

        .admin-nav-links {
            margin: 10px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
        }

        .admin-nav-links a {
            padding: 8px 12px;
            margin: 0;
            font-size: 0.85em;
            text-align: center;
        }

        .exchanges-table {
            margin: 10px;
            width: calc(100% - 20px);
            box-sizing: border-box;
            border-radius: 10px;
        }

        /* Convert table to card layout on mobile */
        table {
            display: block;
            width: 100%;
            overflow-x: hidden;
            white-space: nowrap;
        }

        thead {
            display: none;
        }

        tbody {
            display: block;
        }

        tr {
            display: block;
            background: #fff;
            margin-bottom: 10px;
            padding: 15px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            white-space: normal;
        }

        td {
            display: block;
            padding: 8px 0;
            border-bottom: 1px solid rgba(238, 238, 238, 0.25);
            text-align: right;
        }

        td:last-child {
            border-bottom: none;
        }

        td:before {
            content: attr(data-label) ": ";
            font-weight: bold;
            display: inline-block;
            margin-left: 10px;
            color: #333;
        }

        .exchange-info {
            flex-direction: column;
            align-items: flex-start;
            text-align: right;
        }

        .exchange-logo {
            width: 25px;
            height: 25px;
            font-size: 10px;
            margin: 0 0 5px 10px;
        }

        .status-badge {
            padding: 3px 6px;
            font-size: 10px;
        }

        .default-badge {
            font-size: 9px;
            padding: 2px 4px;
        }

        .masked-key {
            font-size: 9px;
            word-break: break-all;
        }

        .notes-cell {
            max-width: none;
            font-size: 10px;
        }

        .btn {
            padding: 8px 12px;
            margin: 2px;
            font-size: 11px;
            display: inline-block;
        }

        .alert {
            padding: 10px 12px;
            margin: 10px;
            font-size: 0.9em;
        }

        /* Modal responsiveness */
        #rejectModal > div,
        #deactivateModal > div {
            width: 90%;
            max-width: 350px;
            padding: 20px;
        }

        #rejectModal h3,
        #deactivateModal h3 {
            font-size: 1.1em;
            margin-bottom: 15px;
        }

        #rejectModal textarea,
        #deactivateModal textarea {
            font-size: 14px;
            min-height: 60px;
        }

        #rejectModal button,
        #deactivateModal button {
            padding: 8px 15px;
            font-size: 12px;
        }
    }

    /* Extra small screens */
    @media (max-width: 480px) {
        .admin-header {
            padding: 10px;
            margin: 5px;
            width: calc(100% - 10px);
        }

        .admin-header h2 {
            font-size: 1.1em;
        }

        .admin-nav-links {
            margin: 5px;
            grid-template-columns: 1fr;
            gap: 5px;
        }

        .admin-nav-links a {
            padding: 6px 10px;
            font-size: 0.8em;
        }

        .exchanges-table {
            margin: 5px;
            width: calc(100% - 10px);
        }

        tr {
            padding: 10px;
            margin-bottom: 8px;
        }

        td {
            padding: 6px 0;
            font-size: 0.85em;
        }

        .exchange-logo {
            width: 20px;
            height: 20px;
            font-size: 8px;
        }

        .btn {
            padding: 6px 10px;
            font-size: 10px;
            margin: 1px;
        }

        #rejectModal > div,
        #deactivateModal > div {
            width: 95%;
            padding: 15px;
        }
    }
</style>
@endpush

@section('content')
<div class="admin-container">
    @include('admin.partials.navigation')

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

    <div class="content-card">
        @if($exchanges->count() > 0)
            <div class="table-container">
                <table class="admin-table admin-table--exchanges">
                    <colgroup>
                        <col style="width: 14%"><col style="width: 19%"><col style="width: 20%">
                        <col style="width: 11%"><col style="width: 11%"><col style="width: 8%"><col style="width: 17%">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>صرافی</th>
                            <th>کاربر</th>
                            <th>کلید API</th>
                            <th>تاریخ درخواست</th>
                            <th>فعال شده توسط</th>
                            <th>یادداشت مدیر</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($exchanges as $exchange)
                        <tr>
                            <td data-label="صرافی">
                                <div class="exchange-info">
                                    <div class="exchange-logo" style="background-color: {{ $exchange->exchange_color }}">
                                        {{ substr($exchange->exchange_display_name, 0, 2) }}
                                    </div>
                                    <div class="exchange-primary">
                                        <span class="admin-cell-primary">{{ $exchange->exchange_display_name }}</span>
                                        @if($exchange->is_default)
                                            <span class="status-badge default-badge admin-cell-tooltip-source" hidden>پیش‌فرض</span>
                                        @endif
                                        @if($exchange->status === 'pending')
                                            <span class="status-badge status-pending admin-cell-tooltip-source" hidden>در انتظار</span>
                                        @elseif($exchange->status === 'rejected')
                                            <span class="status-badge status-rejected admin-cell-tooltip-source" hidden>رد شده</span>
                                        @elseif($exchange->status === 'suspended')
                                            <span class="status-badge status-suspended admin-cell-tooltip-source" hidden>تعلیق</span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td data-label="کاربر">
                                @if($exchange->user)
                                    <span class="admin-cell-primary">{{ $exchange->user->email }}</span>
                                    <span class="admin-cell-tooltip-source" hidden>نام کاربری: {{ $exchange->user->username }}</span>
                                @else
                                    <span class="admin-cell-primary">کاربر حذف شده</span>
                                    <span class="admin-cell-tooltip-source" hidden>شناسه کاربر: {{ $exchange->user_id }}</span>
                                @endif
                            </td>
                            <td data-label="کلید API">
                                <span class="admin-cell-primary"><strong>واقعی:</strong> <span class="masked-key">{{ $exchange->masked_api_key }}</span></span>
                                @if($exchange->hasDemoCredentials())
                                    <span class="admin-cell-tooltip-source" hidden>دمو: {{ $exchange->masked_demo_api_key }}</span>
                                @endif
                            </td>
                            <td data-label="تاریخ درخواست">{{ $exchange->activation_requested_at ? $exchange->activation_requested_at->format('Y-m-d') : '-' }}</td>
                            <td data-label="فعال شده توسط">
                                @if($exchange->activatedBy)
                                    {{ $exchange->activatedBy->username }}
                                @else
                                    -
                                @endif
                            </td>
                            <td data-label="یادداشت مدیر" class="notes-cell admin-cell-tooltip-only">
                                @if($exchange->admin_notes)
                                    <span class="admin-cell-tooltip-source" hidden>{{ $exchange->admin_notes }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td data-label="عملیات">
                                <div class="admin-actions">
                                @if($exchange->status === 'pending')
                                    <form method="POST" action="{{ route('admin.approve-exchange', $exchange) }}" class="action-form" id="approve-form-{{ $exchange->id }}">
                                        @csrf
                                        <button type="button" class="admin-icon-button admin-icon-button--success" aria-label="تأیید صرافی {{ $exchange->exchange_display_name }}" title="تأیید صرافی" onclick="confirmApproveExchange({{ $exchange->id }})"
                                                {{ !$exchange->user ? 'disabled title="کاربر حذف شده"' : '' }}>
                                            <i class="fas fa-check" aria-hidden="true"></i>
                                        </button>
                                    </form>

                                    <button type="button" onclick="showRejectModal({{ $exchange->id }})" class="admin-icon-button admin-icon-button--danger" aria-label="رد صرافی {{ $exchange->exchange_display_name }}" title="رد صرافی"
                                            {{ !$exchange->user ? 'disabled title="کاربر حذف شده"' : '' }}>
                                        <i class="fas fa-xmark" aria-hidden="true"></i>
                                    </button>

                                    <button type="button" class="admin-icon-button admin-icon-button--info" aria-label="آزمایش اتصال حساب واقعی صرافی {{ $exchange->exchange_display_name }}" title="آزمایش اتصال واقعی" onclick="testRealConnection({{ $exchange->id }})" id="test-real-btn-{{ $exchange->id }}">
                                        <i class="fas fa-plug" aria-hidden="true"></i>
                                    </button>
                                    @if($exchange->hasDemoCredentials())
                                        <button type="button" class="admin-icon-button admin-icon-button--info" aria-label="آزمایش اتصال حساب دمو صرافی {{ $exchange->exchange_display_name }}" title="آزمایش اتصال دمو" onclick="testDemoConnection({{ $exchange->id }})" id="test-demo-btn-{{ $exchange->id }}">
                                            <i class="fas fa-flask" aria-hidden="true"></i>
                                        </button>
                                    @endif
                                @elseif($exchange->is_active)
                                    <button type="button" role="switch" aria-checked="true" class="admin-switch is-on" aria-label="غیرفعال‌کردن صرافی {{ $exchange->exchange_display_name }}" title="غیرفعال‌کردن صرافی" onclick="showDeactivateModal({{ $exchange->id }})">
                                        <span class="admin-switch__thumb"></span>
                                    </button>
                                @elseif($exchange->status === 'rejected')
                                    <form method="POST" action="{{ route('admin.approve-exchange', $exchange) }}" class="action-form" id="reactivate-form-{{ $exchange->id }}">
                                        @csrf
                                        <button type="button" role="switch" aria-checked="false" class="admin-switch" aria-label="فعال‌کردن مجدد صرافی {{ $exchange->exchange_display_name }}" title="فعال‌کردن مجدد صرافی" onclick="confirmReactivateExchange({{ $exchange->id }})">
                                            <span class="admin-switch__thumb"></span>
                                        </button>
                                    </form>
                                @else
                                    <button type="button" role="switch" aria-checked="false" class="admin-switch" aria-label="صرافی {{ $exchange->exchange_display_name }} غیرفعال است" title="صرافی غیرفعال است" disabled>
                                        <span class="admin-switch__thumb"></span>
                                    </button>
                                @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div style="padding: 20px;">
                {{ $exchanges->links() }}
            </div>
        @else
            <div class="admin-empty-state">داده‌ای وجود ندارد</div>
        @endif
    </div>
</div>

<!-- Reject Modal -->
<div id="rejectModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000;">
    <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 30px; border-radius: 15px; width: 400px;">
        <h3>رد درخواست</h3>
        <form id="rejectForm" method="POST">
            @csrf
            <div style="margin-bottom: 15px;">
                <label>دلیل رد:</label>
                <textarea name="admin_notes" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px; resize: vertical; min-height: 80px; box-sizing: border-box;" placeholder="دلیل رد درخواست را بنویسید..."></textarea>
            </div>
            <div style="text-align: left;">
                <button type="button" class="admin-icon-button" aria-label="انصراف" title="انصراف" onclick="hideRejectModal()"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                <button type="submit" class="admin-icon-button admin-icon-button--danger" aria-label="رد کردن درخواست" title="رد کردن"><i class="fas fa-ban" aria-hidden="true"></i></button>
            </div>
        </form>
    </div>
</div>

<!-- Deactivate Modal -->
<div id="deactivateModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000;">
    <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 30px; border-radius: 15px; width: 400px;">
        <h3>غیرفعال‌سازی صرافی</h3>
        <form id="deactivateForm" method="POST">
            @csrf
            <div style="margin-bottom: 15px;">
                <label>دلیل غیرفعال‌سازی:</label>
                <textarea name="admin_notes" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px; resize: vertical; min-height: 80px; box-sizing: border-box;" placeholder="دلیل غیرفعال‌سازی را بنویسید..."></textarea>
            </div>
            <div style="text-align: left;">
                <button type="button" class="admin-icon-button" aria-label="انصراف" title="انصراف" onclick="hideDeactivateModal()"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                <button type="submit" class="admin-icon-button admin-icon-button--warning" aria-label="غیرفعال کردن صرافی" title="غیرفعال کردن"><i class="fas fa-power-off" aria-hidden="true"></i></button>
            </div>
        </form>
    </div>
</div>

<script>
// CSRF token for AJAX requests
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

function testRealConnection(exchangeId) {
    const button = document.getElementById(`test-real-btn-${exchangeId}`);

    if (!button) return;

    // Show loading state
    const originalLabel = button.getAttribute('aria-label') || button.title;
    button.disabled = true;
    button.setAttribute('aria-label', 'در حال آزمایش اتصال');
    button.title = 'در حال آزمایش اتصال';
    button.querySelector('i')?.classList.add('fa-spin');

    // Make AJAX request
    fetch(`/admin/exchanges/${exchangeId}/test`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
        },
        body: JSON.stringify({ test_type: 'real' })
    })
    .then(response => response.json())
    .then(data => {
        button.disabled = false;
        button.setAttribute('aria-label', originalLabel);
        button.title = originalLabel;
        button.querySelector('i')?.classList.remove('fa-spin');

        if (data.success && data.overall_success) {
            modernAlert('موفقیت', `نتیجه تست حساب واقعی: ${data.message}`, 'success');
        } else if (data.success) {
            modernAlert('نیاز به بررسی', data.message, 'warning');
        } else {
            modernAlert('خطا', `خطا در تست حساب واقعی: ${data.message}`, 'error');
        }
    })
    .catch(error => {
        button.disabled = false;
        button.setAttribute('aria-label', originalLabel);
        button.title = originalLabel;
        button.querySelector('i')?.classList.remove('fa-spin');
        modernAlert('خطا', 'خطا در ارتباط: لطفاً دوباره تلاش کنید', 'error');
        console.error('Test real connection error:', error);
    });
}

function testDemoConnection(exchangeId) {
    const button = document.getElementById(`test-demo-btn-${exchangeId}`);

    if (!button) return;

    // Show loading state
    const originalLabel = button.getAttribute('aria-label') || button.title;
    button.disabled = true;
    button.setAttribute('aria-label', 'در حال آزمایش اتصال');
    button.title = 'در حال آزمایش اتصال';
    button.querySelector('i')?.classList.add('fa-spin');

    // Make AJAX request
    fetch(`/admin/exchanges/${exchangeId}/test`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
        },
        body: JSON.stringify({ test_type: 'demo' })
    })
    .then(response => response.json())
    .then(data => {
        button.disabled = false;
        button.setAttribute('aria-label', originalLabel);
        button.title = originalLabel;
        button.querySelector('i')?.classList.remove('fa-spin');

        if (data.success && data.overall_success) {
            modernAlert('موفقیت', `نتیجه تست حساب دمو: ${data.message}`, 'success');
        } else if (data.success) {
            modernAlert('نیاز به بررسی', data.message, 'warning');
        } else {
            modernAlert('خطا', `خطا در تست حساب دمو: ${data.message}`, 'error');
        }
    })
    .catch(error => {
        button.disabled = false;
        button.setAttribute('aria-label', originalLabel);
        button.title = originalLabel;
        button.querySelector('i')?.classList.remove('fa-spin');
        modernAlert('خطا', 'خطا در ارتباط: لطفاً دوباره تلاش کنید', 'error');
        console.error('Test demo connection error:', error);
    });
}

function showRejectModal(exchangeId) {
    document.getElementById('rejectForm').action = `/admin/exchanges/${exchangeId}/reject`;
    document.getElementById('rejectModal').style.display = 'block';
}

function hideRejectModal() {
    document.getElementById('rejectModal').style.display = 'none';
}

function showDeactivateModal(exchangeId) {
    document.getElementById('deactivateForm').action = `{{ url('/admin/exchanges') }}/${exchangeId}/deactivate`;
    document.getElementById('deactivateModal').style.display = 'block';
}

function hideDeactivateModal() {
    document.getElementById('deactivateModal').style.display = 'none';
}

// Close modals when clicking outside
window.onclick = function(event) {
    const rejectModal = document.getElementById('rejectModal');
    const deactivateModal = document.getElementById('deactivateModal');
    if (event.target === rejectModal) {
        hideRejectModal();
    }
    if (event.target === deactivateModal) {
        hideDeactivateModal();
    }
}

function confirmApproveExchange(exchangeId) {
    modernConfirm(
        'تأیید صرافی',
        'آیا مطمئن هستید که می‌خواهید این صرافی را تأیید کنید؟',
        function() {
            document.getElementById('approve-form-' + exchangeId).submit();
        }
    );
}

function confirmReactivateExchange(exchangeId) {
    modernConfirm(
        'فعال‌سازی مجدد صرافی',
        'آیا مطمئن هستید که می‌خواهید این صرافی را مجدداً فعال کنید؟',
        function() {
            document.getElementById('reactivate-form-' + exchangeId).submit();
        }
    );
}
</script>

@include('partials.alert-modal')
@endsection
