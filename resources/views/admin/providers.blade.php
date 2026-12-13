@extends('layouts.app')
@section('body-class', 'admin-page')
@section('title', 'مدیریت صرافی‌ها')
@section('content')
<div class="markets-admin">
    @include('admin.partials.navigation')
    <section class="markets-panel">
        @if(session('success'))<div class="markets-alert markets-alert-success" role="status">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="markets-alert markets-alert-error" role="alert">{{ session('error') }}</div>@endif
        <div class="markets-table-wrap">
            <table class="markets-table admin-table admin-table--markets">
                <thead><tr><th>صرافی</th><th>دسترسی کاربران</th></tr></thead>
                <tbody>
                @foreach($providers as $name => $provider)
                    @php($active = isset($enabled[$name]))
                    <tr><td>{{ $provider['name'] }}</td><td>
                        <form method="POST" action="{{ route('admin.providers.update', $name) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="enabled" value="{{ $active ? 0 : 1 }}">
                            <button type="submit" class="admin-switch {{ $active ? 'is-on' : '' }}" role="switch" aria-checked="{{ $active ? 'true' : 'false' }}" aria-label="دسترسی به {{ $provider['name'] }}">
                                <span class="admin-switch__thumb"></span>
                            </button>
                        </form>
                    </td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
