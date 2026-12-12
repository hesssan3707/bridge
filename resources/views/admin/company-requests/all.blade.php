@extends('layouts.app')

@section('body-class', 'admin-page')

@section('title', 'همه درخواست‌های دسترسی صرافی شرکت')

@push('styles')
<style>
    .admin-container { max-width: 1200px; margin:0 auto; padding:20px; }
    .admin-header { background: rgba(255,255,255,0.95); border-radius:20px; padding:24px; margin-bottom:20px; text-align:center; }
    .admin-nav { display:flex; justify-content:center; gap:10px; flex-wrap:wrap; }
    .nav-btn { background: linear-gradient(135deg, #667eea, #764ba2); color:white; padding:10px 18px; border-radius:50px; text-decoration:none; }
    .nav-btn.active { background: linear-gradient(135deg, #764ba2, #667eea); }
    .content-card { background: rgba(255,255,255,0.95); border-radius:20px; padding:20px; }
    .exchanges-table { width:100%; border-collapse: collapse; }
    th, td { padding:12px; border-bottom:1px solid #eee; text-align:right; }
    th { background:#f8f9fa; }
    .badge { display:inline-block; background:#e9ecef; color:#333; border-radius:6px; padding:4px 8px; font-size:12px; margin-right:6px; }
    .badge-demo { background:#cff4fc; color:#055160; }
    .badge-live { background:#d1e7dd; color:#0f5132; }
    .status-approved { background:#d1e7dd; color:#0f5132; }
    .status-pending { background:#fff3cd; color:#664d03; }
    .status-rejected { background:#f8d7da; color:#842029; }
    .exchange-logo { width:30px; height:30px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; color:white; font-size:12px; margin-left:8px; }
    @media (max-width: 768px) { .content-card { overflow-x:hidden; } }
</style>
@endpush

@section('content')
<div class="admin-container">
    @include('admin.partials.navigation')

    <div class="content-card">
        <div class="table-container">
        <table class="exchanges-table admin-table admin-table--company-requests">
            <colgroup>
                <col style="width: 20%"><col style="width: 17%"><col style="width: 10%"><col style="width: 12%">
                <col style="width: 12%"><col style="width: 13%"><col style="width: 16%">
            </colgroup>
            <thead>
                <tr>
                    <th>کاربر</th>
                    <th>صرافی</th>
                    <th>نوع حساب</th>
                    <th>وضعیت</th>
                    <th>تاریخ ثبت</th>
                    <th>تاریخ پردازش</th>
                    <th>حساب اختصاص داده‌شده</th>
                </tr>
            </thead>
            <tbody>
            @forelse($requests as $req)
                <tr>
                    <td data-label="کاربر">
                        <span class="admin-cell-primary">{{ $req->user->name }}</span>
                        <span class="admin-cell-tooltip-source" hidden>شناسه کاربر: {{ $req->user->id }}</span>
                    </td>
                    <td data-label="صرافی">
                        <span class="admin-cell-primary">{{ $req->getExchangeDisplayNameAttribute() }}</span>
                        <span class="exchange-logo" style="background-color: {{ $req->exchange_color }};">{{ strtoupper(substr($req->exchange_name,0,2)) }}</span>
                    </td>
                    <td data-label="نوع حساب">
                        @if($req->account_type === 'demo')
                            <span class="badge badge-demo">دمو</span>
                        @else
                            <span class="badge badge-live">واقعی</span>
                        @endif
                    </td>
                    <td data-label="وضعیت">
                        @if($req->status === 'approved')
                            <span class="badge status-approved">تأیید شده</span>
                        @elseif($req->status === 'pending')
                            <span class="badge status-pending">در انتظار</span>
                        @else
                            <span class="badge status-rejected">رد شده</span>
                        @endif
                    </td>
                    <td data-label="تاریخ ثبت">{{ optional($req->requested_at)->format('Y-m-d H:i') }}</td>
                    <td data-label="تاریخ پردازش">{{ optional($req->processed_at)->format('Y-m-d H:i') }}</td>
                    <td data-label="حساب اختصاص داده‌شده">
                        @if($req->assignedExchange)
                            <span class="admin-cell-primary">{{ $req->assignedExchange->exchange_display_name }}</span>
                            <span class="admin-cell-tooltip-source" hidden>شناسه حساب: #{{ $req->assignedExchange->id }}</span>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td class="admin-empty-state" colspan="7">داده‌ای وجود ندارد</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        <div style="margin-top:12px;">
            {{ method_exists($requests, 'links') ? $requests->links() : '' }}
        </div>
    </div>
</div>
@endsection
