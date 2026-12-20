@extends('layouts.app')
@section('title', 'ویرایش حساب غیرمتمرکز')
@section('content')
<div style="max-width: 900px; margin: auto; color: white;">
    <h1>ویرایش حساب {{ ucfirst($account->provider) }}</h1>
    <p>این حساب فقط برای مشاهده اطلاعات عمومی است.</p>
    @if ($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('decentralized-accounts.update', $account) }}">
        @csrf @method('PUT')
        <label for="account_reference">{{ $account->provider === 'lighter' ? 'شناسه عددی حساب' : 'آدرس عمومی کیف پول' }}</label>
        <input id="account_reference" name="account_reference" dir="ltr" value="{{ old('account_reference', $account->account_reference) }}" required>
        <button type="submit">ذخیره</button>
    </form>
    <a href="{{ route('decentralized-exchanges.index') }}" style="color: #93c5fd;">بازگشت</a>
</div>
@endsection
