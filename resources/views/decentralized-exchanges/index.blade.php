@extends('layouts.app')

@section('title', 'صرافی‌های غیرمتمرکز')

@section('content')
<div class="container" style="max-width: 900px; margin: auto; color: white;">
    <h1>صرافی‌های غیرمتمرکز</h1>
    <p>این بخش مستقل از حساب صرافی‌های متمرکز است و اطلاعات عمومی بازارها را نمایش می‌دهد.</p>
    <p>می‌توانید حساب عمومی لایتر یا استر را فقط برای مشاهده اضافه کنید. این کار مالکیت حساب را تأیید نمی‌کند و امکان معامله نمی‌دهد.</p>
    <a href="{{ route('exchanges.index') }}" style="color: #93c5fd;">بازگشت به مدیریت صرافی‌ها</a>
    <h2>حساب‌های فقط‌خواندنی</h2>
    @if ($errors->any())
        <div role="alert">{{ $errors->first() }}</div>
    @endif
    @if (isset($enabledProviders['lighter']))
    <form method="POST" action="{{ route('decentralized-accounts.store') }}">
        @csrf
        <input type="hidden" name="provider" value="lighter">
        <label for="account_reference">شناسه عددی حساب لایتر</label>
        <input id="account_reference" name="account_reference" inputmode="numeric" value="{{ old('account_reference') }}" required>
        <button type="submit">افزودن برای مشاهده</button>
    </form>
    @endif
    @if (isset($enabledProviders['aster']))
    <form method="POST" action="{{ route('decentralized-accounts.store') }}">
        @csrf
        <input type="hidden" name="provider" value="aster">
        <label for="aster_reference">آدرس عمومی کیف پول استر</label>
        <input id="aster_reference" name="account_reference" dir="ltr" required>
        <button type="submit">افزودن برای مشاهده</button>
    </form>
    @endif
    @foreach ($accounts as $account)
        <div style="margin: 12px 0;">
            @if (isset($enabledProviders[$account->provider]))
                <a style="color: #93c5fd;" href="{{ route('decentralized-accounts.show', $account) }}">{{ ucfirst($account->provider) }} <span dir="ltr">{{ $account->account_reference }}</span></a>
                <a style="color: #93c5fd;" href="{{ route('decentralized-accounts.edit', $account) }}">ویرایش</a>
            @else
                {{ ucfirst($account->provider) }} <span dir="ltr">{{ $account->account_reference }}</span> (غیرفعال)
            @endif
            <form method="POST" action="{{ route('decentralized-accounts.destroy', $account) }}" style="display: inline;">
                @csrf
                @method('DELETE')
                <button type="submit">حذف از فهرست</button>
            </form>
        </div>
    @endforeach
    @foreach ($exchanges as $name => $exchange)
    <h2>{{ $name }}</h2>
    @if ($exchange['unavailable'])
        <p>دریافت بازارهای این صرافی در حال حاضر امکان‌پذیر نیست. بعداً دوباره تلاش کنید.</p>
    @elseif (count($exchange['markets']) === 0)
        <p>بازاری برای نمایش وجود ندارد.</p>
    @else
        <table style="width: 100%; text-align: right; border-collapse: collapse;">
            <thead><tr><th>بازار</th><th>شناسه</th><th>وضعیت</th></tr></thead>
            <tbody>
                @foreach ($exchange['markets'] as $market)
                    <tr><td>{{ $market['symbol'] }}</td><td>{{ $market['id'] }}</td><td>{{ $market['status'] ?? '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @endforeach
</div>
@endsection
