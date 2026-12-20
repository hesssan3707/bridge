@extends('layouts.app')

@section('title', 'P&L History')

@push('styles')
<style>
    .container {
        padding: 20px;
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }
    h2 {
        text-align: center;
        margin-bottom: 25px;
    }

    /* Old mobile redirect buttons removed; using compact tabs partial instead */

    .pnl-row { transition: background-color 0.2s ease; cursor: pointer; }
    .pnl-row:hover { background-color: rgba(0, 123, 255, 0.08); }
    .row-highlight { background-color: rgba(0, 123, 255, 0.18) !important; box-shadow: inset 0 0 0 2px rgba(0,123,255,0.35); }
    .pagination {
        margin-top: 20px;
        display: flex;
        justify-content: center;
    }
    .no-orders {
        text-align: center !important;
        direction: rtl;
    }

    /* Close button style */
    .close-btn {
        background: linear-gradient(135deg, #dc3545, #c82333);
        color: #fff;
        border: none;
        border-radius: 8px;
        padding: 8px 14px;
        cursor: pointer;
        box-shadow: 0 4px 12px rgba(220,53,69,0.35);
        transition: all 0.25s ease;
        font-weight: 600;
    }
    .close-btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 6px 16px rgba(220,53,69,0.5);
    }


    /* Open positions card layout (mobile-first) */
    .open-positions-table { display: block; }

    .position-card {
        background: rgba(255,255,255,0.06);
        backdrop-filter: blur(4px);
        border: 1px solid rgba(255,255,255,0.08);
        border-radius: 12px;
        padding: 12px 14px;
        box-shadow: 0 6px 18px rgba(0,0,0,0.08);
    }
    .position-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 8px;
        font-weight: 700;
    }
    .position-meta {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px 14px;
        margin-bottom: 10px;
    }
    .position-field {
        display: flex;
        justify-content: space-between;
    }
    .position-label { color: #cbd5e0; font-weight: 600; }
    .position-value { color: #fff; }
    .pnl-positive { color: #28a745; font-weight: 700; }
    .pnl-negative { color: #dc3545; font-weight: 700; }
    /* Badge styles for readable PnL values */
    .pnl-badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-weight: 700; font-size: 0.95em; }
    .badge-positive { background: rgba(251, 251, 251, 0.85); color: #28a745; border: 1px solid rgba(40,167,69,0.35); }
    .badge-negative { background: rgba(0, 0, 0, 0.7); color: #dc3545; border: 1px solid rgba(220,53,69,0.35); }
    .sync-warning { display: inline-block; margin-right: 6px; color: #ffcc00; font-weight: 900; cursor: help; }
    @media screen and (max-width: 768px) {
      .pnl-badge { font-size: 1.05em; padding: 6px 12px; }
    }
    @media screen and (max-width: 768px) {
        /* Turn tables into cards on mobile */
        table thead { display: none; }
        table tr {
            display: block;
            margin-bottom: 15px;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        table td {
            display: flex;
            justify-content: space-between;
            text-align: right;
            padding: 10px 15px;
            border: none;
            border-bottom: 1px solid rgba(238, 238, 238, 0.25);
        }
        table td:last-child { border-bottom: 0; }
        table td::before {
            content: attr(data-label);
            font-weight: bold;
            padding-left: 10px;
            text-align: left;
        }
        .no-orders {
            display: block;
            width: 100%;
            padding: 15px 0;
            border: 0;
            box-shadow: none;
        }

        /* Open positions: show cards, hide table */
    .position-card { font-size: 0.95rem; }
    }
    .week-separator td {
        padding: 0 !important;
        height: 6px;
        background: rgba(255, 255, 255, 0.08);
        cursor: help;
        border: none !important;
        transition: all 0.3s ease;
        border-radius: 4px;
        position: relative;
        overflow: hidden;
    }
    .week-separator:hover td {
        background: var(--primary-color, #007bff);
    }
    .week-separator.active td {
        height: auto;
        padding: 8px 12px !important;
        background: rgba(0, 123, 255, 0.15);
        color: #fff;
        font-size: 0.9em;
        text-align: center;
        cursor: pointer;
    }
    .week-separator-content {
        display: none;
    }
    .week-separator.active .week-separator-content {
        display: block;
    }
    @media screen and (max-width: 768px) {
        tr.week-separator {
            box-shadow: none !important;
            background: transparent !important;
            margin: 8px 0 !important;
        }
        tr.week-separator td {
            display: block !important;
            width: 100% !important;
        }
    }
</style>
@endpush

@section('content')
<div class="glass-card container">
    <h2>تاریخچه سود و زیان</h2>

    @include('partials.exchange-access-check')

    @if(session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif
    @if(!auth()->user()?->isInvestor())
        @if($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif
    @endif

    @include('partials.mobile-tabs-futures')

    @php
        $symbols = isset($filterSymbols) && is_array($filterSymbols) && count($filterSymbols) > 0
            ? $filterSymbols
            : (collect($openTrades ?? [])->pluck('symbol')
                ->merge(collect(($closedTrades ?? null) && method_exists($closedTrades, 'items') ? $closedTrades->items() : ($closedTrades ?? []))->pluck('symbol'))
                ->filter()->unique()->values()->all());
    @endphp

    @include('partials.filter-bar', [
        'action' => route('futures.pnl_history'),
        'method' => 'GET',
        'from' => request('from'),
        'to' => request('to'),
        'symbol' => request('symbol'),
        'symbols' => $symbols,
        'hideSymbol' => (auth()->user()->future_strict_mode ?? false),
        'resetUrl' => route('futures.pnl_history')
    ])

    <div class="table-responsive trade-table-wrap">
        <table class="trade-table">
            <thead>
                <tr>
                    <th>نماد</th>
                    <th>جهت</th>
                    <th>مقدار</th>
                    <th>میانگین قیمت ورود</th>
                    <th>میانگین قیمت خروج</th>
                    <th>سود و زیان</th>
                    <th>زمان بسته شدن</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($openTrades as $trade)
                    <tr>
                        <td data-label="نماد">{{ $trade->symbol }}</td>
                        <td data-label="جهت">{{ $trade->side }}</td>
                        <td data-label="مقدار">{{ rtrim(rtrim(number_format($trade->qty, 4), '0'), '.') }}</td>
                        <td data-label="میانگین قیمت ورود">{{ rtrim(rtrim(number_format($trade->avg_entry_price, 2), '0'), '.') }}</td>
                        <td data-label="میانگین قیمت خروج">--</td>
                        <td data-label="سود و زیان">
                            <span style="direction: ltr;" class="pnl-badge {{ $trade->pnl >= 0 ? 'badge-positive' : 'badge-negative' }}">
                                {{ rtrim(rtrim(number_format($trade->pnl, 2), '0'), '.') }}
                            </span>
                        </td>
                        <td data-label="زمان بسته شدن">
                            @php $oid = $orderModelByOrderId[$trade->order_id] ?? null; @endphp
                            @if($oid)
                                <form action="{{ url('/futures/orders/' . $oid . '/close') }}" method="POST" style="display:inline;" class="close-position-form" title="بستن موقعیت باز">
                                    @csrf
                                    <button type="submit" class="close-btn">بستن</button>
                                </form>
                            @else
                                <span class="text-muted" title="سفارش مرتبط برای بستن یافت نشد">سفارش مرتبط یافت نشد</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                @if(isset($openTrades[0]))
                    <tr><td colspan="7" class="section-separator"></td></tr>
                @endif
                @php
                    $closedItems = ($closedTrades instanceof \Illuminate\Pagination\LengthAwarePaginator) ? $closedTrades->items() : (is_array($closedTrades) ? $closedTrades : collect($closedTrades)->all());
                    $weekCounts = [];
                    $weekRanges = [];
                    foreach ($closedItems as $ct) {
                        $wStart = \Carbon\Carbon::parse($ct->closed_at)->setTimezone(config('app.timezone'))->startOfWeek(\Carbon\Carbon::MONDAY);
                        $wkKey = $wStart->format('o-W');
                        $weekCounts[$wkKey] = ($weekCounts[$wkKey] ?? 0) + 1;
                        $weekRanges[$wkKey] = [$wStart->copy(), $wStart->copy()->endOfWeek(\Carbon\Carbon::SUNDAY)];
                    }
                    $currentWeekKey = null;
                @endphp
                @forelse ($closedTrades as $trade)
                    @php
                        $dt = \Carbon\Carbon::parse($trade->closed_at)->setTimezone(config('app.timezone'));
                        $wStart = $dt->copy()->startOfWeek(\Carbon\Carbon::MONDAY);
                        $wkKey = $wStart->format('o-W');
                        if ($currentWeekKey !== $wkKey) {
                            $currentWeekKey = $wkKey;
                            $range = $weekRanges[$wkKey] ?? [$wStart->copy(), $wStart->copy()->endOfWeek(\Carbon\Carbon::SUNDAY)];
                            $count = $weekCounts[$wkKey] ?? 0;
                        }
                    @endphp
                    @if ($loop->first || $wkKey !== (\Carbon\Carbon::parse(($closedItems[$loop->index - 1]->closed_at ?? null))->setTimezone(config('app.timezone'))->startOfWeek(\Carbon\Carbon::MONDAY)->format('o-W') ?? null))
                        @php $range = $weekRanges[$wkKey]; @endphp
                        <tr class="week-separator" onclick="this.classList.toggle('active')" title="برای مشاهده جزئیات کلیک کنید">
                            <td colspan="7">
                                <div class="week-separator-content">
                                    هفته: {{ $range[0]->format('Y/m/d') }} تا {{ $range[1]->format('Y/m/d') }} | تعداد معاملات: {{ $weekCounts[$wkKey] ?? 0 }}
                                </div>
                            </td>
                        </tr>
                    @endif
                    <tr class="pnl-row" data-exchange-order-id="{{ $trade->order_id }}">
                        <td data-label="نماد">{{ $trade->symbol }}</td>
                        <td data-label="جهت">{{ $trade->side }}</td>
                        <td data-label="مقدار">{{ rtrim(rtrim(number_format($trade->qty, 8), '0'), '.') }}</td>
                        <td data-label="میانگین قیمت ورود">{{ rtrim(rtrim(number_format($trade->avg_entry_price, 2), '0'), '.') }}</td>
                        <td data-label="میانگین قیمت خروج">{{ rtrim(rtrim(number_format($trade->avg_exit_price, 2), '0'), '.') }}</td>
                        <td data-label="سود و زیان">
                            @if(($trade->synchronized ?? 0) === 2)
                                <span class="sync-warning" title="این عدد ممکن است اشتباه باشد">!</span>
                            @endif
                            <span style="direction: ltr;" class="pnl-badge {{ $trade->pnl >= 0 ? 'badge-positive' : 'badge-negative' }}">
                                {{ rtrim(rtrim(number_format($trade->pnl, 2), '0'), '.') }}
                            </span>
                        </td>
                        <td data-label="زمان بسته شدن">
                            @php
                                $dt = \Carbon\Carbon::parse($trade->closed_at)->setTimezone(config('app.timezone'));
                                $daysAgo = \Carbon\Carbon::now(config('app.timezone'))->startOfDay()->diffInDays($dt->copy()->startOfDay());
                                $label = ($daysAgo === 0) ? 'امروز' : (($daysAgo === 1) ? 'دیروز' : (($daysAgo <= 4) ? ($daysAgo . ' روز پیش') : $dt->format('Y-m-d')));
                            @endphp
                            {{ $label }} — {{ $dt->format('H:i') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="no-orders">هیچ معامله‌ای یافت نشد.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $closedTrades->appends(request()->except('page'))->links() }}
    <form id="closeAllForm" action="{{ route('futures.orders.close_all') }}" method="POST" style="display:none;">
        @csrf
    </form>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const forms = document.querySelectorAll('.close-position-form');
    const openCount = {{ count($openTrades) }};
    const manualCloseBanActive = {{ $manualCloseBanActive ? 'true' : 'false' }};
    const strictModeActive = {{ $strictModeActive ? 'true' : 'false' }};
    const manualCloseBanRemainingFa = @json($manualCloseBanRemainingFa);
    forms.forEach(function(form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            if (strictModeActive && manualCloseBanActive) {
                const msg = manualCloseBanRemainingFa
                    ? ('شما مجاز به بستن دستی موقعیت نیستید. لطفاً ' + manualCloseBanRemainingFa + ' صبر کنید.')
                    : 'شما مجاز به بستن دستی موقعیت نیستید.';
                showAlertModal({
                    title: 'خطا',
                    message: msg,
                    type: 'error',
                    confirmText: 'متوجه شدم',
                    showCancel: false
                });
                return;
            }

            if (openCount > 1) {
                showAlertModal({
                    title: 'بستن موقعیت',
                    message: 'کدام اقدام را می‌خواهید انجام دهید؟',
                    type: 'warning',
                    confirmText: 'بستن پوزیشن فعلی',
                    cancelText: 'انصراف',
                    showCancel: true,
                    secondaryConfirmText: 'بستن تمام پوزیشن ها',
                    showSecondaryConfirm: true,
                    onConfirm: function() { form.submit(); },
                    onSecondaryConfirm: function() { document.getElementById('closeAllForm').submit(); }
                });
            } else {
                modernConfirm(
                    'بستن موقعیت',
                    'آیا از بستن این موقعیت مطمئن هستید؟',
                    function() { form.submit(); }
                );
            }
        });
    });

    var params = new URLSearchParams(window.location.search);
    var highlightOid = params.get('highlight_oid');
    if (highlightOid) {
        var row = document.querySelector('tr.pnl-row[data-exchange-order-id="' + highlightOid + '"]');
        if (row) {
            row.classList.add('row-highlight');
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else {
            showToast('رکورد سود و زیان مرتبط یافت نشد.', 'error', 5000);
        }
        params.delete('highlight_oid');
        params.delete('from');
        if (params.has('order_not_found')) params.delete('order_not_found');
        var q = params.toString();
        history.replaceState(null, '', window.location.pathname + (q ? ('?' + q) : ''));
    }

    document.querySelectorAll('tr.pnl-row').forEach(function(tr) {
        tr.addEventListener('click', function() {
            var oid = this.getAttribute('data-exchange-order-id');
            window.location.href = '{{ route('futures.orders') }}' + '?highlight_oid=' + encodeURIComponent(oid) + '&from=pnl';
        });
    });
});
</script>
@endpush

@include('partials.alert-modal')
    @php $orderNotFound = request('order_not_found'); @endphp
    @if($orderNotFound)
        <script>document.addEventListener('DOMContentLoaded', function(){ showToast('سفارش مرتبط یافت نشد.', 'error'); });</script>
    @endif
