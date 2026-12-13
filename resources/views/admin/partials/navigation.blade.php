<nav class="admin-panel-nav" aria-label="ناوبری پنل مدیریت">
    <a href="{{ route('admin.all-users') }}" @if(request()->routeIs('admin.all-users')) aria-current="page" @endif>کاربران</a>
    <a href="{{ route('admin.pending-users') }}" @if(request()->routeIs('admin.pending-users')) aria-current="page" @endif>کاربران در انتظار</a>
    <a href="{{ route('admin.pending-exchanges') }}" @if(request()->routeIs('admin.pending-exchanges')) aria-current="page" @endif>درخواست صرافی</a>
    <a href="{{ route('admin.all-exchanges') }}" @if(request()->routeIs('admin.all-exchanges')) aria-current="page" @endif>صرافی‌ها</a>
    <a href="{{ route('admin.company-requests.pending') }}" @if(request()->routeIs('admin.company-requests.pending')) aria-current="page" @endif>درخواست شرکت</a>
    <a href="{{ route('admin.company-requests.all') }}" @if(request()->routeIs('admin.company-requests.all')) aria-current="page" @endif>همه درخواست‌ها</a>
    <a href="{{ route('admin.tickets') }}" @if(request()->routeIs('admin.tickets')) aria-current="page" @endif>تیکت‌ها</a>
    <a href="{{ route('admin.providers') }}" @if(request()->routeIs('admin.providers*')) aria-current="page" @endif>مدیریت صرافی‌ها</a>
    <a href="{{ route('admin.markets') }}" @if(request()->routeIs('admin.markets*')) aria-current="page" @endif>بازارها</a>
</nav>
