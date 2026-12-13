@extends('layouts.app')

@section('body-class', 'admin-page')
@section('title', 'مدیریت بازارها')

@section('content')
<div class="markets-admin">
    @include('admin.partials.navigation')

    <section class="markets-panel" aria-label="مدیریت بازارهای فیوچرز">
        <div class="markets-summary" aria-label="آمار بازارها">
            <span>{{ $markets->count() }} بازار</span>
            <span>{{ $activeCount }} فعال</span>
        </div>

        @if(session('success'))
            <div class="markets-alert markets-alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="markets-alert markets-alert-error" role="alert">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="markets-alert markets-alert-error" role="alert">
                @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        <form class="market-add-form" action="{{ route('admin.markets.store') }}" method="POST">
            @csrf
            <label class="sr-only" for="market-symbol">نماد قرارداد خطی USDT</label>
            <input id="market-symbol" name="symbol" value="{{ old('symbol') }}" placeholder="مثال: BTCUSDT" pattern="[A-Za-z0-9]{2,16}[Uu][Ss][Dd][Tt]" maxlength="20" required autocomplete="off">
            <button type="submit" aria-label="افزودن بازار" title="افزودن بازار"><i class="fas fa-plus" aria-hidden="true"></i></button>
        </form>

        <div class="markets-table-wrap">
            <table class="markets-table admin-table admin-table--markets">
                <caption class="sr-only">فهرست بازارهای فیوچرز</caption>
                <colgroup><col style="width: 65%"><col style="width: 35%"></colgroup>
                <thead><tr><th scope="col">نماد</th><th scope="col">عملیات</th></tr></thead>
                <tbody>
                    @forelse($markets as $market)
                        <tr>
                            <td class="market-symbol" data-label="نماد">{{ $market->symbol }}</td>
                            <td data-label="عملیات">
                                <div class="market-actions">
                                    <form action="{{ route('admin.markets.toggle', $market) }}" method="POST">
                                        @csrf
                                        @method('PATCH')
                                        <button class="admin-switch {{ $market->is_active ? 'is-on' : '' }}" type="submit" role="switch" aria-checked="{{ $market->is_active ? 'true' : 'false' }}" aria-label="{{ $market->is_active ? 'غیرفعال‌کردن' : 'فعال‌کردن' }} {{ $market->symbol }}" title="{{ $market->is_active ? 'غیرفعال‌کردن' : 'فعال‌کردن' }} {{ $market->symbol }}">
                                            <span class="admin-switch__thumb"></span>
                                        </button>
                                    </form>
                                    <form action="{{ route('admin.markets.destroy', $market) }}" method="POST" onsubmit="return confirm('بازار {{ $market->symbol }} از فهرست مدیریت حذف شود؟ تاریخچهٔ کندل‌ها باقی می‌ماند.');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="admin-icon-button admin-icon-button--danger" type="submit" aria-label="حذف {{ $market->symbol }}" title="حذف بازار"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="admin-empty-state" colspan="2">داده‌ای وجود ندارد</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
