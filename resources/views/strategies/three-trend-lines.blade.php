@extends('layouts.app')

@section('title', 'سه ترند لاین')

@push('styles')
<style>
    .ttl-page { max-width: 1400px; margin: 24px auto; padding: 0 18px; color: #e2e8f0; }
    .ttl-card { background: #111827; border: 1px solid #263449; border-radius: 16px; padding: 22px; margin-bottom: 18px; }
    .ttl-tabs { display:flex; gap:8px; padding:0; }
    .ttl-tab-button { position:relative; display:grid; place-items:center; flex:0 0 38px; width:38px; height:38px; padding:0; color:#cbd5e1; background:#0f172a; border:1px solid #334155; border-radius:9px; cursor:pointer; }
    .ttl-tab-button svg { width:19px; height:19px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-tab-button[aria-selected="true"] { color:#fff; background:#1e293b; border-color:#334155; }
    .ttl-tab-button.has-alert { color:#fecaca; border-color:#ef4444; background:rgba(127,29,29,.36); animation:ttl-news-pulse 1.2s ease-in-out infinite; }
    .ttl-tab-button.has-alert[aria-selected="true"] { background:rgba(153,27,27,.55); }
    .ttl-alert-mark { position:absolute; top:-6px; right:-6px; display:inline-grid; place-items:center; min-width:19px; height:19px; padding:0 4px; color:#fff; background:#dc2626; border:2px solid #111827; border-radius:999px; font-size:.7rem; font-weight:800; }
    .ttl-alert-mark[hidden], .ttl-news-alert[hidden] { display:none; }
    @keyframes ttl-news-pulse { 50% { box-shadow:0 0 0 4px rgba(239,68,68,.16); } }
    .ttl-chart-toolbar { display:grid; grid-template-columns:auto auto minmax(0,1fr) auto; align-items:center; gap:12px; margin-bottom:18px; }
    .ttl-chart-controls { display:contents; }
    .ttl-chart-controls[hidden] { display:none; }
    .ttl-status { color:#94a3b8; font-size:.9rem; }
    .ttl-timeframes { display:flex; justify-content:center; gap:6px; flex-wrap:wrap; }
    .ttl-market { background:#1e293b; color:#cbd5e1; border:1px solid #334155; border-radius:7px; padding:6px 10px; }
    .ttl-timeframes button { background:#1e293b; color:#cbd5e1; border:1px solid #334155; border-radius:7px; padding:6px 10px; cursor:pointer; }
    .ttl-timeframes button.active { background:#2563eb; color:white; border-color:#3b82f6; }
    .ttl-drawing-controls { display:flex; justify-self:end; gap:8px; align-items:center; flex-wrap:wrap; }
    .ttl-drawing-controls button { width:38px; height:38px; display:grid; place-items:center; background:#1e293b; color:#cbd5e1; border:1px solid #334155; border-radius:9px; cursor:pointer; }
    .ttl-drawing-controls button svg { width:19px; height:19px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-drawing-controls button.active { background:#b45309; border-color:#f59e0b; color:white; }
    .ttl-chart-wrap { position:relative; width:100%; }
    #ttl-chart { width:100%; height:480px; }
    #ttl-drawing-layer { position:absolute; z-index:2; inset:0; width:100%; height:100%; pointer-events:none; touch-action:none; }
    #ttl-drawing-layer.interactive { pointer-events:auto; cursor:move; }
    .ttl-lines-list { display:flex; gap:8px; flex-wrap:wrap; margin-top:12px; }
    .ttl-line-item { display:flex; align-items:center; gap:8px; background:#0f172a; border:1px solid #334155; border-radius:8px; padding:6px 8px; color:#cbd5e1; cursor:pointer; }
    .ttl-line-select { display:flex; align-items:center; gap:8px; padding:0; color:inherit; background:none; border:0; cursor:pointer; }
    .ttl-line-remove { display:grid; place-items:center; width:28px; height:28px; padding:0; background:#1e293b; color:#cbd5e1; border:1px solid #334155; border-radius:7px; cursor:pointer; }
    .ttl-line-remove svg { width:16px; height:16px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-line-color { width:10px; height:10px; border-radius:50%; }
    .ttl-news-table-wrap { overflow-x:auto; }
    .ttl-news-table { width:100%; border-collapse:collapse; min-width:620px; }
    .ttl-news-table th, .ttl-news-table td { padding:11px 12px; border-bottom:1px solid #263449; text-align:right; }
    .ttl-news-table th { color:#94a3b8; font-weight:600; }
    .ttl-empty { padding:14px; color:#fbbf24; text-align:center; }
    #ttl-empty { position:absolute; z-index:3; inset:0; display:grid; place-items:center; pointer-events:none; color:#94a3b8; }
    #ttl-empty[hidden] { display:none; }
    #ttl-empty svg { width:64px; height:64px; fill:none; stroke:currentColor; stroke-width:1.5; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-signal { display:flex; align-items:center; gap:12px; color:#cbd5e1; }
    .ttl-signal-mark { width:10px; height:10px; border-radius:50%; background:#64748b; }
    .ttl-result-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; margin-top:16px; }
    .ttl-result-item { min-height:90px; padding:14px; background:#0f172a; border:1px solid #263449; border-radius:10px; }
    .ttl-result-item span { display:block; margin-bottom:8px; color:#94a3b8; font-size:.9rem; }
    .ttl-result-item strong { color:#e2e8f0; font-size:1.05rem; }
    .ttl-result-note, .ttl-rules-placeholder { margin:16px 0 0; padding:14px; color:#cbd5e1; background:#0f172a; border-right:3px solid #475569; border-radius:8px; line-height:1.9; }
    .ttl-result-section { margin-top:22px; padding-top:18px; border-top:1px solid #263449; }
    .ttl-news-alert { margin:0 0 14px; padding:12px 14px; color:#fee2e2; background:rgba(127,29,29,.45); border:1px solid #ef4444; border-radius:9px; }
    .ttl-rules-placeholder p { margin:0 0 8px; }
    .ttl-rules-placeholder p:last-child { margin-bottom:0; }
    @media(max-width:800px) { .ttl-chart-toolbar { display:flex; flex-wrap:wrap; } .ttl-timeframes { order:3; width:100%; } .ttl-drawing-controls { margin-inline-start:auto; } .ttl-result-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    @media(max-width:640px) { .ttl-page{padding:0 10px}.ttl-card{padding:15px}#ttl-chart{height:360px}.ttl-result-grid{gap:8px} }
    @media(prefers-reduced-motion:reduce) { .ttl-tab-button.has-alert { animation:none; } }
</style>
@endpush

@section('content')
<main class="ttl-page" dir="rtl">
    <section class="ttl-card ttl-main-card">
        <div class="ttl-chart-toolbar">
            <div class="ttl-tabs" role="tablist" aria-label="بخش‌های استراتژی">
                <button id="ttl-tab-chart" class="ttl-tab-button" type="button" role="tab" aria-selected="true" aria-controls="ttl-panel-chart" tabindex="0" aria-label="چارت و نتیجه" title="چارت و نتیجه">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 20h18M5 16l4-5 3 2 7-8"/><path d="M17 5h2v2"/></svg>
                </button>
                <button id="ttl-tab-news" class="ttl-tab-button" type="button" role="tab" aria-selected="false" aria-controls="ttl-panel-news" tabindex="-1" aria-label="اخبار" title="اخبار">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 9h8M8 13h3M15 13h1M8 16h3M15 16h1"/></svg>
                    <span id="ttl-news-alert-mark" class="ttl-alert-mark" aria-hidden="true" hidden>!</span>
                </button>
                <button id="ttl-tab-rules" class="ttl-tab-button" type="button" role="tab" aria-selected="false" aria-controls="ttl-panel-rules" tabindex="-1" aria-label="قوانین معامله" title="قوانین معامله">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 6h12M8 12h12M8 18h12"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/></svg>
                </button>
            </div>
            <div id="ttl-chart-controls" class="ttl-chart-controls">
                <select id="ttl-market" class="ttl-market" aria-label="بازار">
                    @foreach($markets as $market)
                        <option value="{{ $market }}" {{ $market === 'ETHUSDT' ? 'selected' : '' }}>{{ $market }}</option>
                    @endforeach
                </select>
                <div id="ttl-timeframes" class="ttl-timeframes" role="group" aria-label="بازه زمانی نمودار"></div>
                <div class="ttl-drawing-controls" role="group" aria-label="ابزارهای رسم">
                    <button id="ttl-draw-line" type="button" title="رسم ترندلاین" aria-label="رسم ترندلاین" aria-pressed="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19 10 13 14 15 21 6"/><circle cx="4" cy="19" r="1.5"/><circle cx="10" cy="13" r="1.5"/><circle cx="14" cy="15" r="1.5"/><circle cx="21" cy="6" r="1.5"/></svg>
                    </button>
                    <button id="ttl-draw-zone" type="button" title="رسم محدودهٔ معامله" aria-label="رسم محدودهٔ معامله" aria-pressed="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="14" rx="1" stroke-dasharray="3 2"/><path d="M8 9h8v6H8z"/></svg>
                    </button>
                </div>
            </div>
        </div>

        <section id="ttl-panel-chart" role="tabpanel" aria-labelledby="ttl-tab-chart">
            <span id="ttl-status" class="ttl-status" role="status" aria-live="polite"></span>
            <div class="ttl-chart-wrap" id="ttl-chart-wrap">
                <div id="ttl-chart"></div>
                <canvas id="ttl-drawing-layer" aria-label="لایهٔ رسم ترندلاین و محدودهٔ معامله"></canvas>
                <div id="ttl-empty" class="ttl-empty" role="img" aria-label="داده‌ای برای نمودار موجود نیست" hidden><svg viewBox="0 0 48 48" aria-hidden="true"><rect x="6" y="9" width="36" height="30" rx="4"/><path d="M6 16h36M14 25h5M29 25h5M16 33h16M10 6l28 36"/></svg></div>
            </div>
            <div id="ttl-lines-list" class="ttl-lines-list" aria-live="polite"></div>

            <section class="ttl-result-section" aria-label="نتیجهٔ معامله">
                <div class="ttl-result-grid" aria-live="polite">
                    <div class="ttl-result-item"><span>جهت معامله</span><strong id="ttl-result-side">در انتظار تعریف قواعد</strong></div>
                    <div class="ttl-result-item"><span>نقطهٔ ورود</span><strong id="ttl-result-entry">—</strong></div>
                    <div class="ttl-result-item"><span>حد سود (TP)</span><strong id="ttl-result-tp">—</strong></div>
                    <div class="ttl-result-item"><span>حد ضرر (SL)</span><strong id="ttl-result-sl">—</strong></div>
                </div>
                <p id="ttl-result-note" class="ttl-result-note">پس از تعریف قواعد استراتژی، جهت بای یا سل و مقادیر ورود، حد سود و حد ضرر در این بخش نمایش داده می‌شوند.</p>
            </section>
        </section>

        <section id="ttl-panel-news" role="tabpanel" aria-labelledby="ttl-tab-news" hidden>
            <p id="ttl-news-alert-message" class="ttl-news-alert" role="alert" hidden></p>
            <div class="ttl-news-table-wrap">
                <table class="ttl-news-table">
                    <thead><tr><th>زمان (تهران)</th><th>رویداد</th><th>اهمیت</th><th>پیش‌بینی</th><th>قبلی</th></tr></thead>
                    <tbody id="ttl-news-rows"><tr><td colspan="5">در حال دریافت…</td></tr></tbody>
                </table>
            </div>
        </section>

        <section id="ttl-panel-rules" role="tabpanel" aria-labelledby="ttl-tab-rules" hidden>
            <h2>قوانین معامله</h2>
            <div id="ttl-rules-content" class="ttl-rules-placeholder" aria-live="polite">
                <p>قوانین معامله هنوز ثبت نشده‌اند.</p>
                <p>این بخش برای نمایش مرحله‌به‌مرحلهٔ قواعد کندلی و شرایط تأیید سیگنال در نظر گرفته شده است.</p>
                <p>پس از تعریف قواعد، متن هر قانون در یک خط جداگانه نمایش داده می‌شود.</p>
            </div>
        </section>
    </section>
</main>
@endsection

@push('scripts')
<script src="https://unpkg.com/lightweight-charts@4.1.1/dist/lightweight-charts.standalone.production.js"></script>
<script src="{{ asset('js/candle-timeline.js') }}"></script>
<script>
(function () {
    const el = document.getElementById('ttl-chart');
    const canvas = document.getElementById('ttl-drawing-layer');
    const wrapper = document.getElementById('ttl-chart-wrap');
    const ctx = canvas.getContext('2d');
    const status = document.getElementById('ttl-status');
    const empty = document.getElementById('ttl-empty');
    const timeframeBox = document.getElementById('ttl-timeframes');
    const marketField = document.getElementById('ttl-market');
    const chartControls = document.getElementById('ttl-chart-controls');
    const linesList = document.getElementById('ttl-lines-list');
    const drawButton = document.getElementById('ttl-draw-line');
    const zoneButton = document.getElementById('ttl-draw-zone');
    const tabButtons = {
        chart: document.getElementById('ttl-tab-chart'),
        news: document.getElementById('ttl-tab-news'),
        rules: document.getElementById('ttl-tab-rules')
    };
    const tabPanels = {
        chart: document.getElementById('ttl-panel-chart'),
        news: document.getElementById('ttl-panel-news'),
        rules: document.getElementById('ttl-panel-rules')
    };
    const deleteUrlTemplate = @json(route('strategies.three-trend-lines.lines.destroy', ['trendLine' => '__ID__']));
    const updateUrlTemplate = @json(route('strategies.three-trend-lines.lines.update', ['trendLine' => '__ID__']));
    if (!window.LightweightCharts) { status.textContent = 'کتابخانه نمودار بارگذاری نشد.'; return; }

    const chart = LightweightCharts.createChart(el, {
        width: el.clientWidth, height: el.clientHeight,
        layout: { background: { type: 'solid', color: '#0f172a' }, textColor: '#cbd5e1' },
        grid: { vertLines: { color: '#1e293b' }, horzLines: { color: '#1e293b' } },
        rightPriceScale: { borderColor: '#334155', scaleMargins: { top: 0.1, bottom: 0.1 } },
        timeScale: { borderColor: '#334155', timeVisible: true, secondsVisible: false, barSpacing: 6, rightOffset: 8, shiftVisibleRangeOnNewBar: false },
        localization: { locale: 'en-US' }
    });
    const series = chart.addCandlestickSeries({ upColor:'#22c55e', downColor:'#ef4444', borderUpColor:'#22c55e', borderDownColor:'#ef4444', wickUpColor:'#22c55e', wickDownColor:'#ef4444' });

    function activateTab(name) {
        chartControls.hidden = name !== 'chart';
        Object.keys(tabButtons).forEach(key => {
            const selected = key === name;
            tabButtons[key].setAttribute('aria-selected', selected ? 'true' : 'false');
            tabButtons[key].tabIndex = selected ? 0 : -1;
            tabPanels[key].hidden = !selected;
        });
        if (name === 'chart') {
            window.requestAnimationFrame(() => {
                if (!el.clientWidth) return;
                chart.applyOptions({ width: el.clientWidth, height: el.clientHeight });
                resizeCanvas();
            });
        }
    }
    Object.entries(tabButtons).forEach(([name, button]) => button.addEventListener('click', () => activateTab(name)));

    let timeframe = '5m';
    let requestId = 0;
    let renderedTimeframe = null;
    let renderedCandles = [];
    let loadingHistory = false;
    let hasMoreHistory = false;
    let polling = false;
    let linesLoaded = false;
    let activeTool = null;
    let pendingAnchor = null;
    let hoverAnchor = null;
    let shapes = [];
    let selectedShapeId = null;
    let dragState = null;
    let candleTimes = [];
    const lineColors = ['#f59e0b', '#38bdf8', '#f472b6', '#a78bfa', '#34d399'];

    function timeframeDuration() {
        const match = /^(\d+)([mhdw])$/.exec(timeframe);
        return match ? Number(match[1]) * {m:60, h:3600, d:86400, w:604800}[match[2]] : 60;
    }

    function chartTimeline(candles) {
        return window.candleTimeline(candles, timeframe);
    }

    function setActiveTool(tool) {
        activeTool = tool;
        pendingAnchor = null;
        hoverAnchor = null;
        selectedShapeId = null;
        drawButton.classList.toggle('active', tool === 'trendline');
        zoneButton.classList.toggle('active', tool === 'trade_zone');
        drawButton.setAttribute('aria-pressed', tool === 'trendline' ? 'true' : 'false');
        zoneButton.setAttribute('aria-pressed', tool === 'trade_zone' ? 'true' : 'false');
        syncCanvasInput();
        status.textContent = tool ? 'دو نقطه روی نمودار انتخاب کنید.' : '';
        drawShapes();
    }

    function syncCanvasInput() {
        const editingShape = !activeTool && selectedShapeId !== null;
        canvas.classList.toggle('interactive', editingShape);
        canvas.style.cursor = editingShape ? 'move' : 'default';
        el.style.cursor = activeTool ? 'crosshair' : '';
    }

    function coordinateForTime(time) {
        const target = Number(time);
        if (!Number.isFinite(target) || !candleTimes.length) return null;

        const scale = chart.timeScale();
        let low = 0, high = candleTimes.length;
        while (low < high) {
            const middle = Math.floor((low + high) / 2);
            if (candleTimes[middle] < target) low = middle + 1;
            else high = middle;
        }

        if (low < candleTimes.length && candleTimes[low] === target) {
            return scale.timeToCoordinate(candleTimes[low]);
        }
        if (candleTimes.length === 1) return scale.logicalToCoordinate((target - candleTimes[0]) / timeframeDuration());

        const leftIndex = low === 0 ? 0 : Math.min(low - 1, candleTimes.length - 2);
        const rightIndex = leftIndex + 1;
        const leftTime = candleTimes[leftIndex], rightTime = candleTimes[rightIndex];
        const leftX = scale.timeToCoordinate(leftTime), rightX = scale.timeToCoordinate(rightTime);
        if (![leftX, rightX].every(Number.isFinite) || rightTime === leftTime) return null;

        return leftX + ((target - leftTime) / (rightTime - leftTime)) * (rightX - leftX);
    }

    function orderedAnchors(shape) {
        const first = { time: Number(shape.start_time), price: Number(shape.start_price) };
        const second = { time: Number(shape.end_time), price: Number(shape.end_price) };
        return first.time <= second.time
            ? { startTime: first.time, startPrice: first.price, endTime: second.time, endPrice: second.price }
            : { startTime: second.time, startPrice: second.price, endTime: first.time, endPrice: first.price };
    }

    function priceOnTrendLine(anchors, time) {
        if (anchors.endTime === anchors.startTime) return anchors.startPrice;
        return anchors.startPrice + ((anchors.endPrice - anchors.startPrice) / (anchors.endTime - anchors.startTime)) * (Number(time) - anchors.startTime);
    }

    function pointAt(time, price) {
        const x = coordinateForTime(time), y = series.priceToCoordinate(price);
        if (x === null || x === undefined || y === null || y === undefined) return null;
        return { x, y };
    }

    function shapeGeometry(shape) {
        if (!candleTimes.length) return null;
        const anchors = orderedAnchors(shape);
        const { startTime, startPrice, endTime, endPrice } = anchors;
        if (!Number.isFinite(startTime) || !Number.isFinite(endTime)) return null;
        if (startTime >= endTime) return null;
        const start = pointAt(startTime, startPrice);
        const end = pointAt(endTime, endPrice);
        return start && end ? { start, end } : null;
    }

    function pointFor(shape, end) {
        const anchor = end
            ? { time: Number(shape.end_time), price: Number(shape.end_price) }
            : { time: Number(shape.start_time), price: Number(shape.start_price) };
        if (!Number.isFinite(anchor.time) || !Number.isFinite(anchor.price)) return null;
        return pointAt(anchor.time, anchor.price);
    }

    function resizeCanvas() {
        const bounds = wrapper.getBoundingClientRect();
        const ratio = window.devicePixelRatio || 1;
        canvas.width = Math.max(1, Math.round(bounds.width * ratio));
        canvas.height = Math.max(1, Math.round(bounds.height * ratio));
        canvas.style.width = bounds.width + 'px';
        canvas.style.height = bounds.height + 'px';
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        drawShapes();
    }

    function drawAnchor(point, color, radius) {
        ctx.beginPath(); ctx.arc(point.x, point.y, radius, 0, Math.PI * 2);
        ctx.fillStyle = '#0f172a'; ctx.fill(); ctx.lineWidth = 2; ctx.strokeStyle = color; ctx.stroke();
    }

    function drawShapes() {
        if (!ctx) return;
        const ratio = window.devicePixelRatio || 1;
        ctx.save(); ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);

        shapes.forEach((shape, index) => {
            const geometry = shapeGeometry(shape);
            if (!geometry) return;
            const { start, end } = geometry;
            const color = lineColors[index % lineColors.length];
            if (shape.shape_type === 'trade_zone') {
                const left = Math.min(start.x, end.x), top = Math.min(start.y, end.y);
                const width = Math.abs(end.x - start.x), height = Math.abs(end.y - start.y);
                ctx.fillStyle = shape.id === selectedShapeId ? 'rgba(34, 197, 94, 0.20)' : 'rgba(34, 197, 94, 0.12)';
                ctx.strokeStyle = '#22c55e'; ctx.lineWidth = shape.id === selectedShapeId ? 3 : 2.5;
                ctx.fillRect(left, top, width, height); ctx.strokeRect(left, top, width, height);
                if (shape.id === selectedShapeId) {
                    const firstAnchor = pointFor(shape, false), secondAnchor = pointFor(shape, true);
                    if (firstAnchor && secondAnchor) {
                        drawAnchor(firstAnchor, '#22c55e', 5); drawAnchor(secondAnchor, '#22c55e', 5);
                        drawAnchor({ x: firstAnchor.x, y: secondAnchor.y }, '#22c55e', 5);
                        drawAnchor({ x: secondAnchor.x, y: firstAnchor.y }, '#22c55e', 5);
                    }
                }
            } else {
                ctx.beginPath(); ctx.moveTo(start.x, start.y); ctx.lineTo(end.x, end.y);
                ctx.strokeStyle = color; ctx.lineWidth = shape.id === selectedShapeId ? 4 : 3; ctx.stroke();
                if (shape.id === selectedShapeId) {
                    const firstAnchor = pointFor(shape, false), secondAnchor = pointFor(shape, true);
                    if (firstAnchor) drawAnchor(firstAnchor, color, 6);
                    if (secondAnchor) drawAnchor(secondAnchor, color, 6);
                }
            }
        });

        if (pendingAnchor && hoverAnchor) {
            const startX = coordinateForTime(pendingAnchor.time);
            const startY = series.priceToCoordinate(pendingAnchor.price);
            const endX = coordinateForTime(hoverAnchor.time);
            const endY = series.priceToCoordinate(hoverAnchor.price);
            if ([startX, startY, endX, endY].every(Number.isFinite)) {
                if (activeTool === 'trade_zone') {
                    ctx.fillStyle = 'rgba(34, 197, 94, 0.12)';
                    ctx.fillRect(Math.min(startX, endX), Math.min(startY, endY), Math.abs(endX - startX), Math.abs(endY - startY));
                    ctx.strokeStyle = '#22c55e';
                    ctx.setLineDash([6, 4]); ctx.lineWidth = 2.5;
                    ctx.strokeRect(Math.min(startX, endX), Math.min(startY, endY), Math.abs(endX - startX), Math.abs(endY - startY));
                    ctx.setLineDash([]);
                } else {
                    ctx.beginPath(); ctx.moveTo(startX, startY); ctx.lineTo(endX, endY);
                    ctx.strokeStyle = lineColors[shapes.length % lineColors.length];
                    ctx.setLineDash([6, 4]); ctx.lineWidth = 3; ctx.stroke(); ctx.setLineDash([]);
                }
            }
        }
        ctx.restore();
    }

    function renderShapes(newShapes) {
        shapes = newShapes;
        if (!shapes.some(shape => Number(shape.id) === Number(selectedShapeId))) selectedShapeId = null;
        linesList.replaceChildren();
        shapes.forEach((shape, index) => {
            const color = shape.shape_type === 'trade_zone' ? '#22c55e' : lineColors[index % lineColors.length];
            const item = document.createElement('div'); item.className = 'ttl-line-item';
            const mark = document.createElement('span'); mark.className = 'ttl-line-color'; mark.style.backgroundColor = color;
            const label = document.createElement('span'); label.textContent = (shape.shape_type === 'trade_zone' ? 'محدودهٔ معامله ' : 'ترندلاین ') + (index + 1);
            const select = document.createElement('button'); select.type = 'button'; select.className = 'ttl-line-select';
            select.append(mark, label);
            item.addEventListener('click', () => {
                setActiveTool(null);
                selectedShapeId = Number(shape.id);
                syncCanvasInput(); drawShapes();
            });
            const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'ttl-line-remove';
            remove.setAttribute('aria-label', 'حذف ' + label.textContent); remove.title = 'حذف ' + label.textContent;
            remove.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/></svg>';
            remove.addEventListener('click', async function (event) {
                event.stopPropagation();
                try {
                    const response = await fetch(deleteUrlTemplate.replace('__ID__', encodeURIComponent(String(shape.id))), {
                        method: 'DELETE', headers: { 'Accept':'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) }
                    });
                    if (!response.ok) throw new Error('delete failed');
                    renderShapes(shapes.filter(item => Number(item.id) !== Number(shape.id)));
                } catch (_) { await loadTrendLines(true); }
            });
            item.append(select, remove); linesList.appendChild(item);
        });
        syncCanvasInput(); drawShapes();
    }

    async function loadTrendLines(silent = false) {
        const symbol = marketField.value;
        if (!symbol) return;
        try {
            const response = await fetch(@json(route('strategies.three-trend-lines.lines.index')) + '?symbol=' + encodeURIComponent(symbol), { headers:{Accept:'application/json'}, cache:'no-store' });
            if (!response.ok) throw new Error('load failed');
            const result = await response.json();
            if (!result.success) throw new Error('load failed');
            if (marketField.value !== symbol) return;
            renderShapes(Array.isArray(result.lines) ? result.lines : []);
            linesLoaded = true;
        } catch (_) {
            if (!silent) status.textContent = 'دریافت ترندلاین‌های ذخیره‌شده ممکن نشد.';
        }
    }

    async function saveShape(first, second, shapeType) {
        const response = await fetch(@json(route('strategies.three-trend-lines.lines.store')), {
            method: 'POST',
            headers: { 'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: JSON.stringify({
                symbol: marketField.value,
                shape_type: shapeType,
                start_time: first.time, start_price: first.price,
                end_time: second.time, end_price: second.price
            })
        });
        if (!response.ok) throw new Error('save failed');
        const result = await response.json();
        selectedShapeId = Number(result.id);
        await loadTrendLines();
    }

    function valueAtPointer(event) {
        const rect = canvas.getBoundingClientRect();
        const x = event.clientX - rect.left, y = event.clientY - rect.top;
        const rawPrice = series.coordinateToPrice(y);
        const time = timeAtX(x);
        if (time === null || !Number.isFinite(rawPrice)) return null;
        return { x, y, time, price: rawPrice };
    }

    function distance(point, other) {
        return Math.hypot(point.x - other.x, point.y - other.y);
    }

    function lineDistance(point, start, end) {
        const dx = end.x - start.x, dy = end.y - start.y;
        const lengthSquared = dx * dx + dy * dy;
        if (!lengthSquared) return distance(point, start);
        const ratio = Math.max(0, Math.min(1, ((point.x - start.x) * dx + (point.y - start.y) * dy) / lengthSquared));
        return distance(point, { x: start.x + ratio * dx, y: start.y + ratio * dy });
    }

    function pointInsideShape(shape, point) {
        const geometry = shapeGeometry(shape);
        if (!geometry) return false;
        const { start, end } = geometry;
        if (shape.shape_type === 'trade_zone') {
            const left = Math.min(start.x, end.x), right = Math.max(start.x, end.x);
            const top = Math.min(start.y, end.y), bottom = Math.max(start.y, end.y);
            return point.x >= left && point.x <= right && point.y >= top && point.y <= bottom;
        }
        return lineDistance(point, start, end) <= 12;
    }

    function shapeAt(point) {
        for (let index = shapes.length - 1; index >= 0; index--) {
            const shape = shapes[index];
            if (pointInsideShape(shape, point)) return shape;
        }
        return null;
    }

    function timeAtLogical(logical) {
        if (!Number.isFinite(logical) || !candleTimes.length) return null;
        if (candleTimes.length === 1) return Math.round(candleTimes[0] + logical * timeframeDuration());

        const leftIndex = Math.max(0, Math.min(Math.floor(logical), candleTimes.length - 2));
        const progress = logical - leftIndex;
        const leftTime = candleTimes[leftIndex];
        const rightTime = candleTimes[leftIndex + 1];
        return Math.round(leftTime + (rightTime - leftTime) * progress);
    }

    function timeAtX(x) {
        const logical = chart.timeScale().coordinateToLogical(x);
        return timeAtLogical(logical);
    }

    function pointFromChartCoordinates(x, y) {
        if (!Number.isFinite(x) || !Number.isFinite(y)) return null;
        const timeScale = chart.timeScale();
        if (x < 0 || x > timeScale.width() || y < 0 || y >= el.clientHeight - timeScale.height()) return null;
        const price = series.coordinateToPrice(y);
        const time = timeAtX(x);
        if (!Number.isFinite(price) || time === null) return null;
        return { x, y, time, price };
    }

    function pointFromChartParam(param) {
        if (!param || !param.point) return null;
        return pointFromChartCoordinates(param.point.x, param.point.y);
    }

    function handleDrawingChartClick(param) {
        const point = pointFromChartParam(param);
        if (!point) {
            status.textContent = 'روی بخش کندل‌های نمودار کلیک کنید.';
            return;
        }

        if (!pendingAnchor) {
            pendingAnchor = { time: point.time, price: point.price };
            hoverAnchor = pendingAnchor;
            status.textContent = 'نقطهٔ اول ثبت شد؛ نقطهٔ دوم را انتخاب کنید.';
            drawShapes();
            return;
        }

        if (pendingAnchor.time === point.time || (activeTool === 'trade_zone' && Math.abs(pendingAnchor.price - point.price) < 0.00000001)) {
            status.textContent = 'برای نقطهٔ دوم، زمان یا قیمت متفاوتی انتخاب کنید.';
            return;
        }

        const first = pendingAnchor, shapeType = activeTool;
        setActiveTool(null);
        status.textContent = 'در حال ذخیرهٔ رسم…';
        saveShape(first, { time: point.time, price: point.price }, shapeType)
            .then(() => { status.textContent = ''; })
            .catch(() => { status.textContent = 'ذخیرهٔ رسم انجام نشد.'; });
    }

    async function persistShape(shape) {
        const response = await fetch(updateUrlTemplate.replace('__ID__', encodeURIComponent(String(shape.id))), {
            method: 'PUT',
            headers: { 'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: JSON.stringify({
                shape_type: shape.shape_type,
                start_time: shape.start_time, start_price: shape.start_price,
                end_time: shape.end_time, end_price: shape.end_price
            })
        });
        if (!response.ok) throw new Error('update failed');
        await loadTrendLines(true);
    }

    function handleCanvasPointerDown(event) {
        const point = valueAtPointer(event);
        if (!point) return;

        const shape = shapes.find(item => Number(item.id) === Number(selectedShapeId));
        if (!shape) return;
        const start = pointFor(shape, false), end = pointFor(shape, true);
        if (!start || !end) return;
        let mode = null;
        if (distance(point, start) <= 12) mode = 'start';
        else if (distance(point, end) <= 12) mode = 'end';
        else if (shape.shape_type === 'trade_zone' && distance(point, { x: start.x, y: end.y }) <= 12) mode = 'start-time-end-price';
        else if (shape.shape_type === 'trade_zone' && distance(point, { x: end.x, y: start.y }) <= 12) mode = 'end-time-start-price';
        else if (pointInsideShape(shape, point)) mode = 'move';
        if (!mode) {
            selectedShapeId = null; syncCanvasInput(); drawShapes(); return;
        }
        event.preventDefault();
        canvas.setPointerCapture(event.pointerId);
        dragState = {
            id: Number(shape.id), mode,
            origin: { time: point.time, price: point.price },
            initial: { start_time: Number(shape.start_time), start_price: Number(shape.start_price), end_time: Number(shape.end_time), end_price: Number(shape.end_price) }
        };
    }

    function handleCanvasPointerMove(event) {
        if (!dragState) return;
        const point = valueAtPointer(event);
        const shape = shapes.find(item => Number(item.id) === dragState.id);
        if (!point || !shape) return;
        const initial = dragState.initial;
        if (dragState.mode === 'move') {
            const deltaTime = Math.round(point.time - dragState.origin.time);
            const requestedDeltaPrice = point.price - dragState.origin.price;
            const deltaPrice = Math.max(requestedDeltaPrice, 0.00000001 - Math.min(initial.start_price, initial.end_price));
            shape.start_time = initial.start_time + deltaTime;
            shape.end_time = initial.end_time + deltaTime;
            shape.start_price = initial.start_price + deltaPrice;
            shape.end_price = initial.end_price + deltaPrice;
        } else if (dragState.mode === 'start') {
            shape.start_time = point.time; shape.start_price = Math.max(0.00000001, point.price);
        } else if (dragState.mode === 'start-time-end-price') {
            shape.start_time = point.time; shape.end_price = Math.max(0.00000001, point.price);
        } else if (dragState.mode === 'end-time-start-price') {
            shape.end_time = point.time; shape.start_price = Math.max(0.00000001, point.price);
        } else {
            shape.end_time = point.time; shape.end_price = Math.max(0.00000001, point.price);
        }
        drawShapes();
    }

    async function handleCanvasPointerUp() {
        if (!dragState) return;
        const state = dragState;
        const shape = shapes.find(item => Number(item.id) === state.id);
        dragState = null;
        if (!shape) return;
        const invalidWidth = Number(shape.start_time) === Number(shape.end_time);
        const invalidHeight = shape.shape_type === 'trade_zone' && Math.abs(Number(shape.start_price) - Number(shape.end_price)) < 0.00000001;
        if (invalidWidth || invalidHeight) {
            Object.assign(shape, state.initial);
            drawShapes();
            return;
        }
        try { await persistShape(shape); }
        catch (_) { await loadTrendLines(true); }
    }

    function drawButtons(timeframes) {
        timeframeBox.replaceChildren();
        timeframes.forEach(function (tf) {
            const button = document.createElement('button');
            button.type = 'button'; button.textContent = tf; button.classList.toggle('active', tf === timeframe);
            button.setAttribute('aria-pressed', tf === timeframe ? 'true' : 'false');
            button.addEventListener('click', function () { if (timeframe !== tf) { timeframe = tf; setActiveTool(null); refresh(); } });
            timeframeBox.appendChild(button);
        });
    }
    async function refresh() {
        const id = ++requestId;
        const symbol = marketField.value;
        if (!symbol) { empty.hidden = false; return; }
        try {
            const response = await fetch(@json(route('strategies.three-trend-lines.chart-data')) + '?' + new URLSearchParams({timeframe, symbol}), { headers:{Accept:'application/json'}, cache:'no-store' });
            if (!response.ok) throw new Error('request failed');
            const result = await response.json();
            if (id !== requestId) return;
            const data = result.data || {};
            if (data.timeframe) timeframe = data.timeframe;
            drawButtons(data.timeframes || []);
            let candles = (data.candles || []).map(c => ({ time:Number(c.time), open:Number(c.open), high:Number(c.high), low:Number(c.low), close:Number(c.close) })).filter(c => Number.isFinite(c.time) && Number.isFinite(c.open) && Number.isFinite(c.high) && Number.isFinite(c.low) && Number.isFinite(c.close));
            if (!candles.length) {
                candleTimes = [];
                series.setData([]); renderedTimeframe = null; renderedCandles = []; empty.hidden = false; status.textContent = '';
                if (!linesLoaded) await loadTrendLines(true);
                return;
            }
            empty.hidden = true;
            const seriesKey = (data.exchange || '') + '|' + symbol + '|' + timeframe;
            if (renderedTimeframe === seriesKey) {
                const merged = new Map(renderedCandles.map(candle => [candle.time, candle]));
                candles.forEach(candle => merged.set(candle.time, candle));
                candles = Array.from(merged.values()).sort((left, right) => left.time - right.time);
            } else {
                hasMoreHistory = !!data.has_more;
            }
            const timeline = chartTimeline(candles);
            candleTimes = timeline.map(candle => candle.time);
            const latest = candles[candles.length - 1];
            const previous = new Map(renderedCandles.map(candle => [candle.time, candle]));
            const historyChanged = candles.slice(0, -1).some(candle => {
                const old = previous.get(candle.time);
                return !old || ['open', 'high', 'low', 'close'].some(field => old[field] !== candle[field]);
            });
            if (renderedTimeframe !== seriesKey) {
                series.priceScale().applyOptions({autoScale: true});
                series.setData(timeline);
                chart.timeScale().applyOptions({ barSpacing: 6, rightOffset: 0 });
                chart.timeScale().setVisibleLogicalRange({ from: Math.max(0, timeline.length - 140), to: timeline.length + 8 });
                renderedTimeframe = seriesKey;
                drawShapes();
            } else if (historyChanged) {
                const range = chart.timeScale().getVisibleLogicalRange();
                series.setData(timeline);
                if (range) chart.timeScale().setVisibleLogicalRange(range);
                drawShapes();
            } else {
                const range = chart.timeScale().getVisibleLogicalRange();
                const previousLast = renderedCandles[renderedCandles.length - 1];
                const additions = timeline.filter(candle => candle.time > (previousLast?.time ?? 0));
                if (additions.length > 1) series.setData(timeline);
                else series.update(latest);
                if (range) chart.timeScale().setVisibleLogicalRange(range);
                drawShapes();
            }
            renderedCandles = candles;
            if (!linesLoaded) await loadTrendLines();
            if (activeTool) {
                status.textContent = pendingAnchor
                    ? 'نقطهٔ اول ثبت شد؛ برای نقطهٔ دوم روی زمان دیگری از نمودار کلیک کنید.'
                    : 'دو نقطه روی نمودار انتخاب کنید.';
            } else {
                status.textContent = '';
            }
        } catch (_) { if (id === requestId) status.textContent = 'دریافت داده‌های نمودار با خطا روبه‌رو شد.'; }
    }
    async function loadOlderCandles() {
        if (loadingHistory || !hasMoreHistory || !renderedCandles.length || !renderedTimeframe) return;
        loadingHistory = true;
        const seriesKey = renderedTimeframe, frame = timeframe, symbol = marketField.value;
        const params = new URLSearchParams({timeframe: frame, symbol, before: String(renderedCandles[0].time)});
        try {
            const response = await fetch(@json(route('strategies.three-trend-lines.chart-data')) + '?' + params.toString(), {headers: {Accept:'application/json'}, cache:'no-store'});
            if (!response.ok) throw new Error('history failed');
            const result = await response.json();
            if (renderedTimeframe !== seriesKey || timeframe !== frame) return;
            const older = (result.data?.candles || []).map(c => ({time:Number(c.time), open:Number(c.open), high:Number(c.high), low:Number(c.low), close:Number(c.close)}));
            const merged = new Map(older.map(candle => [candle.time, candle]));
            renderedCandles.forEach(candle => merged.set(candle.time, candle));
            const range = chart.timeScale().getVisibleLogicalRange();
            const previousFirst = renderedCandles[0].time;
            renderedCandles = Array.from(merged.values()).sort((left, right) => left.time - right.time);
            const timeline = chartTimeline(renderedCandles);
            const added = timeline.findIndex(candle => candle.time === previousFirst);
            candleTimes = timeline.map(candle => candle.time);
            hasMoreHistory = !!result.data?.has_more;
            series.setData(timeline);
            if (range && added >= 0) chart.timeScale().setVisibleLogicalRange({from: range.from + added, to: range.to + added});
            drawShapes();
        } catch (_) { status.textContent = 'دریافت تاریخچه نمودار با خطا روبه‌رو شد.'; }
        finally { loadingHistory = false; }
    }
    drawButton.addEventListener('click', () => setActiveTool(activeTool === 'trendline' ? null : 'trendline'));
    marketField.addEventListener('change', () => {
        requestId++;
        renderedTimeframe = null; renderedCandles = []; candleTimes = []; linesLoaded = false;
        selectedShapeId = null; setActiveTool(null); renderShapes([]); series.setData([]);
        refresh();
    });
    zoneButton.addEventListener('click', () => setActiveTool(activeTool === 'trade_zone' ? null : 'trade_zone'));
    canvas.addEventListener('pointerdown', handleCanvasPointerDown);
    canvas.addEventListener('pointermove', handleCanvasPointerMove);
    canvas.addEventListener('pointerup', handleCanvasPointerUp);
    canvas.addEventListener('pointercancel', handleCanvasPointerUp);
    el.addEventListener('click', function (event) {
        const bounds = el.getBoundingClientRect();
        const point = pointFromChartCoordinates(event.clientX - bounds.left, event.clientY - bounds.top);
        if (activeTool) {
            handleDrawingChartClick({ point });
            return;
        }
        if (selectedShapeId !== null || !point) return;
        const hit = shapeAt(point);
        if (hit) {
            selectedShapeId = Number(hit.id);
            syncCanvasInput(); drawShapes();
        }
    }, true);
    chart.timeScale().subscribeVisibleLogicalRangeChange(range => {
        drawShapes();
        if (range && range.from < 50) loadOlderCandles();
    });
    chart.subscribeCrosshairMove(function (param) {
        if (activeTool && pendingAnchor) hoverAnchor = pointFromChartParam(param);
        drawShapes();
    });
    if (typeof ResizeObserver !== 'undefined') new ResizeObserver(entries => {
        if (entries[0] && entries[0].contentRect.width > 0) {
            chart.applyOptions({width:entries[0].contentRect.width});
            resizeCanvas();
        }
    }).observe(wrapper);
    window.addEventListener('resize', () => {
        if (!el.clientWidth) return;
        chart.applyOptions({width:el.clientWidth}); resizeCanvas();
    });
    resizeCanvas();
    refresh(); window.setInterval(() => {
        if (!document.hidden && !polling) {
            polling = true;
            refresh().finally(() => { polling = false; });
        }
    }, 3000);

    const newsRows = document.getElementById('ttl-news-rows');
    const newsTab = tabButtons.news;
    const newsAlertMark = document.getElementById('ttl-news-alert-mark');
    const newsAlertMessage = document.getElementById('ttl-news-alert-message');
    let newsEvents = [];

    function updateNewsAlert() {
        const now = Date.now();
        const nextHourEvents = newsEvents.filter(event => {
            let timestamp = Number(event.timestamp);
            if (timestamp > 1000000000000) timestamp = Math.floor(timestamp / 1000);
            const impact = String(event.impact || '').trim().toLowerCase();
            const eventTime = timestamp * 1000;
            return Number.isFinite(timestamp)
                && eventTime >= now
                && eventTime <= now + 60 * 60 * 1000
                && ['medium', 'moderate', 'high'].includes(impact);
        });

        const hasAlert = nextHourEvents.length > 0;
        newsTab.classList.toggle('has-alert', hasAlert);
        newsAlertMark.hidden = !hasAlert;
        newsAlertMark.textContent = hasAlert ? String(nextHourEvents.length) : '!';
        newsTab.setAttribute('aria-label', hasAlert
            ? `هشدار: ${nextHourEvents.length} خبر با اهمیت متوسط یا بالا در ساعت آینده`
            : 'اخبار');
        newsTab.title = hasAlert ? 'خبر بااهمیت در یک ساعت آینده' : '';
        newsAlertMessage.hidden = !hasAlert;

        if (hasAlert) {
            const firstEvent = nextHourEvents[0];
            const time = firstEvent.time ? `، ساعت ${firstEvent.time}` : '';
            newsAlertMessage.textContent = `${nextHourEvents.length} خبر USD با اهمیت متوسط یا بالا در یک ساعت آینده${time}: ${firstEvent.event || 'رویداد اقتصادی'}`;
        } else {
            newsAlertMessage.textContent = '';
        }
    }

    async function loadUsdNews() {
        try {
            const response = await fetch(@json(route('strategies.three-trend-lines.news')), { headers:{Accept:'application/json'}, cache:'no-store' });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'news unavailable');
            const events = Array.isArray(result.events) ? result.events : [];
            newsEvents = events;
            updateNewsAlert();
            newsRows.replaceChildren();
            if (!events.length) {
                const row = document.createElement('tr'); const cell = document.createElement('td');
                cell.colSpan = 5; cell.textContent = 'برای ۲۴ ساعت آینده خبر USD ثبت نشده است.'; row.appendChild(cell); newsRows.appendChild(row);
            } else {
                events.forEach(event => {
                    const row = document.createElement('tr');
                    [event.time, event.event, event.impact || '—', event.estimate || '—', event.previous || '—'].forEach(value => {
                        const cell = document.createElement('td'); cell.textContent = value; row.appendChild(cell);
                    });
                    newsRows.appendChild(row);
                });
            }
        } catch (_) {
            newsEvents = [];
            updateNewsAlert();
            newsRows.replaceChildren();
            const row = document.createElement('tr'); const cell = document.createElement('td');
            cell.colSpan = 5; cell.textContent = 'در حال حاضر داده‌ای برای نمایش در دسترس نیست.'; row.appendChild(cell); newsRows.appendChild(row);
        }
    }
    loadUsdNews();
    window.setInterval(updateNewsAlert, 30000);
})();
</script>
@endpush
