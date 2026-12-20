@extends('layouts.app')

@section('title', 'حساب لایتر')

@section('content')
<div style="max-width: 900px; margin: auto; color: white;">
    <h1>حساب عمومی لایتر {{ $account->account_reference }}</h1>
    <p>این اطلاعات عمومی و فقط‌خواندنی است و مالکیت حساب تأیید نشده است.</p>
    <p>موجودی قابل استفاده: {{ $details['available_balance'] }}</p>
    <p>ارزش کل دارایی: {{ $details['total_asset_value'] }}</p>
    @if ($details['l1_address'])
        <p>آدرس لایه یک: <span dir="ltr">{{ $details['l1_address'] }}</span></p>
    @endif
    <h2>دارایی‌ها</h2>
    @forelse ($details['assets'] as $asset)
        @if (is_array($asset))
            <p>{{ $asset['symbol'] ?? '—' }}: {{ $asset['balance'] ?? '—' }} (قفل‌شده: {{ $asset['locked_balance'] ?? '—' }})</p>
        @endif
    @empty
        <p>دارایی برای نمایش وجود ندارد.</p>
    @endforelse
    <h2>موقعیت‌ها</h2>
    @forelse ($details['positions'] as $position)
        @if (is_array($position))
            <p>{{ $position['symbol'] ?? '—' }} — مقدار: {{ $position['position'] ?? '—' }}، جهت: {{ ($position['sign'] ?? 0) == -1 ? 'فروش' : (($position['sign'] ?? 0) == 1 ? 'خرید' : 'نامشخص') }}، قیمت ورود: {{ $position['avg_entry_price'] ?? '—' }}، سود و زیان تحقق‌نیافته: {{ $position['unrealized_pnl'] ?? '—' }}</p>
        @endif
    @empty
        <p>موقعیتی برای نمایش وجود ندارد.</p>
    @endforelse
    <a href="{{ route('decentralized-exchanges.index') }}" style="color: #93c5fd;">بازگشت</a>
</div>
@endsection
