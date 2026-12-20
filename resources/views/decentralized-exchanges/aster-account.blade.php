@extends('layouts.app')

@section('title', 'حساب استر')

@section('content')
<div style="max-width: 900px; margin: auto; color: white;">
    <h1>حساب عمومی استر</h1>
    <p>این اطلاعات فقط‌خواندنی است و مالکیت حساب تأیید نشده است.</p>
    <p>آدرس: <span dir="ltr">{{ $account->account_reference }}</span></p>
    @if ($details['accountPrivacy'] === 'enabled')
        <p>حریم خصوصی این حساب فعال است و اطلاعات موجودی و موقعیت‌ها در دسترس نیست.</p>
    @else
        @foreach (['perpAssets' => 'دارایی فیوچرز', 'spotAssets' => 'دارایی اسپات'] as $key => $label)
            <h2>{{ $label }}</h2>
            @forelse ($details[$key] ?? [] as $asset)
                @if (is_array($asset))
                    <p>{{ $asset['asset'] ?? '—' }}: {{ $asset['walletBalance'] ?? '—' }}</p>
                @endif
            @empty
                <p>دارایی برای نمایش وجود ندارد.</p>
            @endforelse
        @endforeach
        <h2>موقعیت‌ها</h2>
        @forelse ($details['positions'] ?? [] as $group)
            @if (is_array($group) && is_array($group['positions'] ?? null))
                @foreach ($group['positions'] as $position)
                    @if (is_array($position))
                        <p>{{ $group['tradingProduct'] ?? '—' }} — {{ $position['symbol'] ?? '—' }}، مقدار: {{ $position['positionAmount'] ?? '—' }}، جهت: {{ $position['positionSide'] ?? '—' }}، سود و زیان تحقق‌نیافته: {{ $position['unrealizedProfit'] ?? '—' }}</p>
                    @endif
                @endforeach
            @endif
        @empty
            <p>موقعیتی برای نمایش وجود ندارد.</p>
        @endforelse
    @endif
    <a href="{{ route('decentralized-exchanges.index') }}" style="color: #93c5fd;">بازگشت</a>
</div>
@endsection
