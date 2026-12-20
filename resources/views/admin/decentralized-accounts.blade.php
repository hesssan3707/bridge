@extends('layouts.app')
@section('body-class', 'admin-page')
@section('title', 'حساب‌های غیرمتمرکز')
@section('content')
<div class="markets-admin">
    @include('admin.partials.navigation')
    <section class="markets-panel">
        <h1>حساب‌های غیرمتمرکز کاربران</h1>
        <p>این حساب‌ها فقط برای مشاهده ثبت شده‌اند؛ مالکیت کیف پول تأیید نشده است.</p>
        <div class="markets-table-wrap">
            <table class="markets-table admin-table admin-table--markets">
                <thead><tr><th>کاربر</th><th>صرافی</th><th>شناسه عمومی</th><th>تاریخ ثبت</th></tr></thead>
                <tbody>
                    @forelse ($accounts as $account)
                        <tr><td>{{ $account->user?->username ?? '—' }}</td><td>{{ ucfirst($account->provider) }}</td><td dir="ltr">{{ $account->account_reference }}</td><td>{{ $account->created_at }}</td></tr>
                    @empty
                        <tr><td colspan="4">حسابی ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $accounts->links() }}
    </section>
</div>
@endsection
