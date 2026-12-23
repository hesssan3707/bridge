@extends('layouts.app')

@section('title', 'چارت')

@push('styles')
<style>
    body:has(.ttl-page) { overflow:hidden; }
    body > main:has(.ttl-page) { width:100%; max-width:none; margin:0; }
    .ttl-page { position:fixed; inset:60px 0 0; max-width:none; width:100%; box-sizing:border-box; margin:0; padding:0; color:#e2e8f0; }
    .ttl-card { box-sizing:border-box; background:#111827; border:1px solid #263449; padding:8px; margin:0; }
    .ttl-main-card { display:flex; flex-direction:column; width:100%; height:100%; min-height:0; }
    .ttl-tabs { display:flex; gap:8px; padding:0; }
    .ttl-tab-button { position:relative; display:grid; place-items:center; flex:0 0 38px; width:38px; height:38px; padding:0; color:#cbd5e1; background:#0f172a; border:1px solid #334155; border-radius:9px; cursor:pointer; }
    .ttl-tab-button svg { width:19px; height:19px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-tab-button[aria-selected="true"] { color:#fff; background:#1e293b; border-color:#334155; }
    .ttl-tab-button.has-alert { color:#fff7cc; border-color:#fbbf24; background:#92400e; box-shadow:0 0 12px rgba(251,191,36,.5); }
    .ttl-tab-button.is-urgent { color:#fff; border-color:#f87171; background:#b91c1c; animation:ttl-news-pulse 1.2s ease-in-out infinite; }
    .ttl-alert-mark { position:absolute; top:-6px; right:-6px; display:inline-grid; place-items:center; min-width:19px; height:19px; padding:0 4px; color:#fff; background:#dc2626; border:2px solid #111827; border-radius:999px; font-size:.7rem; font-weight:800; }
    .ttl-alert-mark[hidden], .ttl-news-alert[hidden] { display:none; }
    @keyframes ttl-news-pulse { 0%, 100% { transform:scale(1); box-shadow:0 0 0 0 rgba(239,68,68,.65); } 25% { transform:scale(1.1); box-shadow:0 0 0 6px rgba(239,68,68,.25); } 40% { transform:scale(1); } 55% { transform:scale(1.08); box-shadow:0 0 0 9px rgba(239,68,68,0); } }
    .ttl-chart-toolbar { display:grid; grid-template-columns:auto auto auto minmax(0,1fr) auto; align-items:center; gap:12px; flex:none; margin-bottom:8px; }
    .ttl-chart-controls { display:contents; }
    .ttl-chart-controls[hidden] { display:none; }
    .ttl-status { position:fixed; z-index:30; top:115px; left:50%; transform:translateX(-50%); max-width:min(90vw, 650px); padding:8px 12px; color:#e2e8f0; background:rgba(51,65,85,.88); border:1px solid rgba(148,163,184,.35); border-radius:8px; font-size:.9rem; pointer-events:none; }
    .ttl-status:empty { display:none; }
    .ttl-spinner { display:inline-block; width:14px; height:14px; box-sizing:border-box; border:2px solid #64748b; border-top-color:#fbbf24; border-radius:50%; animation:ttl-spin .8s linear infinite; vertical-align:middle; }
    .ttl-spinner[hidden], .ttl-drawing-loading[hidden] { display:none; }
    .ttl-drawing-loading { position:absolute; z-index:26; top:50%; left:50%; transform:translate(-50%,-50%); padding:10px 14px; color:#e2e8f0; background:#0f172a; border:1px solid #475569; border-radius:8px; pointer-events:none; }
    @keyframes ttl-spin { to { transform:rotate(360deg); } }
    .ttl-timeframes { display:flex; justify-content:center; gap:6px; flex-wrap:wrap; }
    .ttl-timeframe-select, .ttl-result-toggle { display:none; }
    .ttl-market { background:#1e293b; color:#cbd5e1; border:1px solid #334155; border-radius:7px; padding:6px 10px; }
    .ttl-timeframes button { background:#1e293b; color:#cbd5e1; border:1px solid #334155; border-radius:7px; padding:6px 10px; cursor:pointer; }
    .ttl-timeframes button.active { background:#2563eb; color:white; border-color:#3b82f6; }
    .ttl-drawing-controls { display:flex; justify-self:end; gap:8px; align-items:center; flex-wrap:wrap; }
    .ttl-drawing-controls button { width:38px; height:38px; display:grid; place-items:center; background:#1e293b; color:#cbd5e1; border:1px solid #334155; border-radius:9px; cursor:pointer; }
    .ttl-drawing-controls button svg { width:19px; height:19px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-drawing-controls button.active { background:#b45309; border-color:#f59e0b; color:white; }
    #ttl-panel-chart:not([hidden]) { position:relative; display:flex; flex:1; flex-direction:column; min-height:0; }
    .ttl-chart-wrap { position:relative; width:100%; flex:1; min-height:0; }
    #ttl-chart { width:100%; height:100%; }
    #ttl-chart.is-panning, #ttl-chart.is-panning * { cursor:grabbing !important; }
    #ttl-drawing-layer { position:absolute; z-index:2; inset:0; width:100%; height:100%; pointer-events:none; touch-action:none; }
    #ttl-drawing-layer.interactive { pointer-events:auto; cursor:move; }
    .ttl-chart-wrap.is-contact-hover #ttl-chart, .ttl-chart-wrap.is-contact-hover #ttl-chart *, .ttl-chart-wrap.is-contact-hover #ttl-drawing-layer.interactive { cursor:pointer !important; }
    .ttl-handle-layer { position:absolute; inset:0; z-index:50; pointer-events:none; }
    .ttl-contact-loading-layer { position:absolute; inset:0; z-index:49; pointer-events:none; }
    .ttl-contact-loading { position:absolute; transform:translate(-50%,-50%); display:grid; place-items:center; }
    .ttl-contact-loading .ttl-spinner { width:100%; height:100%; border-color:rgba(226,232,240,.3); border-top-color:#fff; box-shadow:0 0 8px #fff; }
    .ttl-shape-handle { position:absolute; width:24px; height:24px; padding:0; border:0; background:transparent; transform:translate(-50%,-50%); pointer-events:auto; touch-action:none; cursor:move; }
    .ttl-shape-handle::after { content:''; display:block; box-sizing:border-box; width:12px; height:12px; margin:auto; border:2px solid var(--handle-color); border-radius:50%; background:#0f172a; }
    .ttl-lines-list { position:absolute; z-index:20; left:8px; top:8px; display:flex; flex-direction:column; gap:6px; max-height:40%; max-width:min(300px, 45vw); overflow:auto; }
    .ttl-line-item { display:flex; align-items:center; gap:8px; background:#0f172a; border:1px solid #334155; border-radius:8px; padding:6px 8px; color:#cbd5e1; cursor:pointer; }
    .ttl-line-select { display:flex; align-items:center; gap:8px; padding:0; color:inherit; background:none; border:0; cursor:pointer; }
    .ttl-line-remove { display:grid; place-items:center; width:28px; height:28px; padding:0; background:#1e293b; color:#cbd5e1; border:1px solid #334155; border-radius:7px; cursor:pointer; }
    .ttl-line-remove svg { width:16px; height:16px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-line-color { width:10px; height:10px; border-radius:50%; }
    .ttl-line-item.is-selected { border-color:#60a5fa; background:#1e3a5f; }
    .ttl-line-item.is-selected .ttl-line-color { box-shadow:0 0 0 3px #e2e8f0, 0 0 10px #60a5fa; }
    .ttl-candle-info { position:absolute; z-index:4; top:8px; right:calc(var(--ttl-price-width, 70px) + 8px); display:flex; flex-wrap:wrap; gap:8px; padding:6px 10px; color:#e2e8f0; background:rgba(15,23,42,.9); border-radius:8px; direction:ltr; font-size:.85rem; pointer-events:none; }
    .ttl-candle-info[hidden] { display:none; }
    .ttl-candle-pair { display:inline-flex; gap:5px; margin-right:8px; }
    .ttl-number { color:#fb923c; }
    .ttl-axis-countdown, .ttl-axis-cursor { position:absolute; z-index:5; right:0; box-sizing:border-box; min-width:var(--ttl-price-width, 70px); text-align:center; direction:ltr; font-size:19.8px; line-height:1.2; }
    .ttl-axis-countdown { color:#fff; cursor:zoom-in; transform-origin:right center; transition:transform .15s ease; }
    .ttl-axis-countdown:hover { transform:scale(1.2); z-index:6; }
    .ttl-axis-price { padding:2px 5px; }
    .ttl-axis-timer { color:#fde68a; background:#334155; padding:2px 5px; }
    .ttl-axis-cursor { transform:translateY(-50%); color:#fff; background:#7c3aed; padding:2px 5px; pointer-events:none; }
    .ttl-axis-countdown[hidden], .ttl-axis-cursor[hidden] { display:none; }
    .ttl-crosshair { position:absolute; z-index:3; pointer-events:none; background:rgba(148,163,184,.75); }
    .ttl-crosshair[hidden] { display:none; }
    .ttl-crosshair-x { top:0; bottom:var(--ttl-time-height, 0px); width:1px; }
    .ttl-crosshair-y { left:0; right:var(--ttl-price-width, 0px); height:1px; }
    .ttl-news-table-wrap { overflow-x:auto; }
    .ttl-news-table { width:100%; border-collapse:collapse; min-width:620px; }
    .ttl-news-table th, .ttl-news-table td { padding:11px 12px; border-bottom:1px solid #263449; text-align:right; }
    .ttl-news-table tr.is-near { background:rgba(180,83,9,.3); box-shadow:inset -3px 0 #fbbf24; }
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
    .ttl-result-note:empty { display:none; }
    .ttl-result-section { position:fixed; z-index:20; right:calc(var(--ttl-price-width, 70px) + 16px); bottom:calc(var(--ttl-time-height, 0px) + 18px); box-sizing:border-box; max-width:min(360px, calc(100vw - var(--ttl-price-width, 70px) - 24px)); max-height:45vh; overflow:auto; padding:12px 14px; border:1px solid #475569; border-radius:12px; background:rgba(15,23,42,.96); box-shadow:0 8px 28px #0008; }
    .ttl-result-header { position:relative; display:flex; align-items:center; justify-content:space-between; gap:20px; }
    #ttl-result-info { position:relative; }
    #ttl-analysis-loading { position:absolute; inset:-3px; width:auto; height:auto; border-color:transparent; border-top-color:#fbbf24; border-right-color:#fbbf24; }
    .ttl-result-signal { direction:ltr; font-size:1.5rem; font-weight:700; }
    .ttl-result-signal[data-side="buy"] { color:#4ade80; } .ttl-result-signal[data-side="sell"] { color:#f87171; }
    .ttl-result-info, .ttl-dialog-close { color:#cbd5e1; background:#1e293b; border:1px solid #475569; border-radius:8px; cursor:pointer; padding:5px 10px; }
    .ttl-orders-icon { width:20px; height:20px; fill:none; stroke:currentColor; stroke-width:1.8; vertical-align:middle; }
    .ttl-orders-group { margin-top:14px; padding:12px; border:1px solid #475569; border-radius:9px; background:#1e293b; }
    .ttl-orders-group.pending { background:#29220f; border-color:#a16207; }
    .ttl-orders-group h3 { margin:0 0 8px; font-size:1rem; }
    .ttl-orders-row { margin:8px 0; line-height:1.8; }
    #ttl-orders-dialog { width:min(820px, calc(100vw - 32px)); max-width:calc(100vw - 32px); padding:22px; }
    .ttl-orders-summary { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; padding:14px 0; border-bottom:1px solid #334155; }
    .ttl-orders-switch { display:inline-flex; align-items:center; gap:10px; cursor:pointer; }
    .ttl-orders-switch input { position:absolute; width:1px; height:1px; opacity:0; }
    .ttl-switch-track { position:relative; width:46px; height:26px; flex:none; border-radius:999px; background:#475569; box-shadow:inset 0 0 0 1px #64748b; transition:background .2s, box-shadow .2s; }
    .ttl-switch-track::after { content:''; position:absolute; top:3px; left:3px; width:20px; height:20px; border-radius:50%; background:#f8fafc; box-shadow:0 2px 5px #0006; transition:transform .2s; }
    .ttl-orders-switch input:checked + .ttl-switch-track { background:#16a34a; box-shadow:inset 0 0 0 1px #4ade80; }
    .ttl-orders-switch input:checked + .ttl-switch-track::after { transform:translateX(20px); }
    .ttl-orders-switch input:focus-visible + .ttl-switch-track { outline:2px solid #93c5fd; outline-offset:3px; }
    .ttl-orders-switch:has(input:disabled) { opacity:.55; cursor:not-allowed; }
    #ttl-orders-open { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-width:76px; }
    .ttl-exchange-icon { display:inline-flex; align-items:center; justify-content:center; width:21px; height:21px; color:#94a3b8; background:#334155; border-radius:50%; }
    .ttl-exchange-icon svg { width:14px; height:14px; fill:none; stroke:currentColor; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-exchange-icon.connected { color:#fdba74; background:#7c2d12; }
    #ttl-orders-open.active { color:#fdba74; border-color:#fb923c; box-shadow:0 0 0 1px #fb923c; }
    .ttl-exchange-confirm { display:flex; flex-wrap:wrap; align-items:center; gap:10px; margin-top:12px; color:#e2e8f0; }
    .ttl-exchange-confirm[hidden], .ttl-exchange-loading[hidden] { display:none; }
    .ttl-exchange-confirm button { padding:5px 12px; color:#e2e8f0; background:#334155; border:1px solid #64748b; border-radius:7px; cursor:pointer; }
    .ttl-exchange-confirm button:first-of-type { color:#fff; background:#c2410c; border-color:#fb923c; }
    .ttl-exchange-loading { display:inline-flex; align-items:center; gap:8px; color:#cbd5e1; }
    .ttl-exchange-loading .ttl-spinner { width:14px; height:14px; }
    #ttl-orders-error { color:#fca5a5; }
    .ttl-simulation-control, .ttl-simulation-marker { color:#fde68a; background:#713f12; border:1px solid #fbbf24; border-radius:8px; cursor:grab; touch-action:none; }
    .ttl-simulation-control { padding:5px 10px; }
    .ttl-simulation-marker { position:absolute; z-index:25; transform:translate(-50%, -50%); padding:5px 8px; }
    .ttl-simulation-marker[hidden] { display:none; }
    .ttl-compact-levels { min-height:1.7em; font-size:.85rem; line-height:1.7; margin-top:6px; }
    .ttl-level-row { display:flex; flex-wrap:wrap; gap:5px; margin-top:6px; }
    .ttl-level-group { padding:3px 7px; border-radius:6px; background:#1e293b; }
    .ttl-entry-reached { color:#fff; background:#b45309; border-radius:4px; padding:1px 3px; }
    .ttl-zone-form { display:grid; gap:12px; direction:rtl; padding-block:18px; }
    .ttl-zone-form input { box-sizing:border-box; width:100%; padding:7px; color:#f8fafc; background:#0f172a; border:1px solid #64748b; border-radius:6px; direction:ltr; }
    .ttl-zone-entry { display:grid; grid-template-columns:1fr 1fr auto; gap:8px; align-items:end; }
    .ttl-zone-entry label, .ttl-zone-risk { display:grid; gap:4px; }
    .ttl-zone-entry input[type=range] { padding:0; accent-color:#fbbf24; }
    .ttl-zone-icon { display:inline-flex; align-items:center; justify-content:center; width:34px; height:34px; }
    .ttl-zone-icon svg, .ttl-entry-done svg { width:18px; height:18px; fill:none; stroke:currentColor; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-zone-actions { display:flex; gap:8px; flex-wrap:wrap; }
    #ttl-zone-dialog > header { justify-content:flex-end; }
    #ttl-zone-dialog > .ttl-zone-actions { position:sticky; bottom:0; z-index:2; justify-content:flex-start; padding:10px 0 0; background:#111827; }
    #ttl-zone-chart-edit { display:inline-flex; align-items:center; justify-content:center; width:42px; height:42px; padding:9px; color:#111827; background:#fb923c; border-color:#fdba74; }
    #ttl-zone-chart-edit:disabled { opacity:.5; cursor:not-allowed; }
    #ttl-zone-chart-edit svg { width:100%; height:100%; fill:none; stroke:currentColor; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-zone-error { color:#fca5a5; }
    .ttl-entry-drag { position:absolute; z-index:55; transform:translate(-50%,-50%); pointer-events:auto; touch-action:none; cursor:ns-resize; color:#111827; background:#fbbf24; border:1px solid #fef3c7; border-radius:7px; padding:5px 9px; }
    .ttl-entry-done { position:absolute; z-index:55; transform:translate(-100%, 0); pointer-events:auto; display:grid; place-items:center; width:34px; height:34px; padding:2px; background:#15803d; color:#fff; }
    .ttl-entry-done svg { width:100%; height:100%; stroke-width:3; }
    .ttl-dialog { width:min(600px, calc(100vw - 40px)); max-height:80vh; box-sizing:border-box; color:#e2e8f0; background:#111827; border:1px solid #475569; border-radius:14px; }
    #ttl-panel-news, #ttl-panel-rules { width:min(900px, calc(100vw - 32px)); max-width:calc(100vw - 32px); max-height:85vh; font-size:.85rem; }
    #ttl-panel-news h2, #ttl-panel-rules h2 { font-size:1.1rem; }
    .ttl-dialog::backdrop { background:rgba(0,0,0,.65); }
    .ttl-dialog header { position:sticky; top:0; z-index:1; display:flex; direction:rtl; justify-content:space-between; align-items:center; background:#111827; }
    .ttl-news-alert { margin:0 0 14px; padding:12px 14px; color:#fee2e2; background:rgba(127,29,29,.45); border:1px solid #ef4444; border-radius:9px; }
    .ttl-rules-placeholder p { margin:0 0 8px; }
    .ttl-rules-placeholder p:last-child { margin-bottom:0; }
    .ttl-rules-placeholder { background:transparent; border:0; padding:0; }
    .ttl-rule-group, .ttl-analysis-group { margin:12px 0; padding:14px; background:#172338; border:1px solid #334966; border-radius:10px; }
    .ttl-rule-group h3, .ttl-analysis-group h3 { margin:0 0 10px; color:#93c5fd; font-size:1rem; }
    .ttl-rule-group p { padding:7px 0; border-bottom:1px solid #29384b; }
    .ttl-rule-group p:last-child { border:0; }
    .ttl-score-positive { border-right:3px solid #22c55e; background:#102c24; }
    .ttl-score-negative { border-right:3px solid #ef4444; background:#321e27; }
    .ttl-score-positive h3 { color:#86efac; } .ttl-score-negative h3 { color:#fca5a5; }
    @media(max-width:800px) { .ttl-chart-toolbar { display:flex; flex-wrap:wrap; } .ttl-timeframes { order:3; width:100%; } .ttl-drawing-controls { margin-inline-start:auto; } .ttl-result-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    @media(max-width:768px) {
        .ttl-page { inset:0 0 60px; }
        .ttl-chart-toolbar { display:grid; grid-template-columns:repeat(6,minmax(0,1fr)); gap:6px; }
        .ttl-tabs { grid-column:1 / 4; grid-row:1; }
        .ttl-drawing-controls { grid-column:4 / 7; grid-row:1; justify-content:flex-end; margin:0; gap:6px; flex-wrap:nowrap; }
        .ttl-chart-controls > .ttl-market { grid-column:span 2; grid-row:2; }
        .ttl-market { min-width:0; width:100%; padding:6px 4px; font-size:.75rem; }
        .ttl-timeframes { display:none; }
        .ttl-timeframe-select { display:block; }
        .ttl-line-item:not(.is-candidate) { display:none; }
        .ttl-result-section { position:absolute; left:0; right:var(--ttl-price-width, 70px); bottom:calc(var(--ttl-time-height, 0px) + 8px); display:flex; align-items:center; gap:5px; max-width:none; max-height:30vh; padding:6px; font-size:.7rem; }
        .ttl-result-section[hidden] { display:none; }
        .ttl-result-header { flex:1; min-width:0; gap:5px; }
        .ttl-result-signal { font-size:1rem; }
        .ttl-result-info, .ttl-simulation-control { padding:3px 5px; }
        #ttl-orders-open { min-width:0; gap:3px; }
        .ttl-orders-icon { width:16px; height:16px; }
        .ttl-exchange-icon { width:16px; height:16px; }
        .ttl-compact-levels { display:none; }
        .ttl-level-row { gap:3px; margin-top:3px; }
        .ttl-level-group { padding:2px 4px; }
        .ttl-result-toggle { display:grid; place-items:center; width:28px; height:28px; padding:0; color:#cbd5e1; background:#1e293b; border:1px solid #475569; border-radius:7px; cursor:pointer; }
        .ttl-result-toggle svg { width:16px; height:16px; fill:none; stroke:currentColor; stroke-width:2; }
        .ttl-result-section.is-collapsed .ttl-result-header, .ttl-result-section.is-collapsed .ttl-compact-levels { display:none; }
        .ttl-result-section.is-collapsed { left:auto; }
        .ttl-result-section.is-collapsed .ttl-result-toggle svg { transform:rotate(180deg); }
    }
    @media(max-width:640px) { .ttl-card{padding:6px} }
    @media(prefers-reduced-motion:reduce) { .ttl-tab-button.is-urgent { animation:none; } }
</style>
@endpush

@section('content')
<main class="ttl-page" dir="rtl">
    <section class="ttl-card ttl-main-card">
        <div class="ttl-chart-toolbar">
            <div class="ttl-tabs" role="group" aria-label="بخش‌های استراتژی">
                <button id="ttl-tab-news" class="ttl-tab-button" type="button" aria-haspopup="dialog" aria-controls="ttl-panel-news" aria-label="اخبار" title="اخبار">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 9h8M8 13h3M15 13h1M8 16h3M15 16h1"/></svg>
                    <span id="ttl-news-alert-mark" class="ttl-alert-mark" aria-hidden="true" hidden>!</span>
                </button>
                <button id="ttl-tab-rules" class="ttl-tab-button" type="button" aria-haspopup="dialog" aria-controls="ttl-panel-rules" aria-label="قوانین معامله" title="قوانین معامله">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 6h12M8 12h12M8 18h12"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/></svg>
                </button>
            </div>
            <div id="ttl-chart-controls" class="ttl-chart-controls">
                <select id="ttl-market" class="ttl-market" aria-label="بازار">
                    @foreach($markets as $market)
                        <option value="{{ $market }}" {{ $market === 'ETHUSDT' ? 'selected' : '' }}>{{ $market }}</option>
                    @endforeach
                </select>
                <select id="ttl-strategy" class="ttl-market" aria-label="استراتژی فعال">
                    @foreach($chartStrategies as $strategyNumber)
                        <option value="{{ $strategyNumber }}">استراتژی {{ $strategyNumber }}</option>
                    @endforeach
                </select>
                <div id="ttl-timeframes" class="ttl-timeframes" role="group" aria-label="بازه زمانی نمودار"></div>
                <select id="ttl-timeframe-select" class="ttl-market ttl-timeframe-select" aria-label="بازه زمانی نمودار"></select>
                <div class="ttl-drawing-controls" role="group" aria-label="ابزارهای رسم">
                    <button id="ttl-draw-line" type="button" title="رسم ترندلاین" aria-label="رسم ترندلاین" aria-pressed="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19 10 13 14 15 21 6"/><circle cx="4" cy="19" r="1.5"/><circle cx="10" cy="13" r="1.5"/><circle cx="14" cy="15" r="1.5"/><circle cx="21" cy="6" r="1.5"/></svg>
                    </button>
                    <button id="ttl-draw-dashed-line" type="button" title="رسم خط‌چین ساده" aria-label="رسم خط‌چین ساده" aria-pressed="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19 20 5" stroke-dasharray="3 3"/><circle cx="4" cy="19" r="1.5"/><circle cx="20" cy="5" r="1.5"/></svg>
                    </button>
                    <button id="ttl-draw-zone" type="button" title="رسم محدودهٔ معامله" aria-label="رسم محدودهٔ معامله" aria-pressed="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="14" rx="1" stroke-dasharray="3 2"/><path d="M8 9h8v6H8z"/></svg>
                    </button>
                </div>
            </div>
        </div>

        <section id="ttl-panel-chart" aria-label="چارت و نتیجه">
            <span id="ttl-status" class="ttl-status" role="status" aria-live="polite"></span>
            <div class="ttl-chart-wrap" id="ttl-chart-wrap">
                <div id="ttl-drawing-loading" class="ttl-drawing-loading" role="status" hidden><span class="ttl-spinner"></span> در حال ثبت محدوده…</div>
                <div id="ttl-chart"></div>
                <canvas id="ttl-drawing-layer" aria-label="لایهٔ رسم ترندلاین و محدودهٔ معامله"></canvas>
                <button id="ttl-simulation-marker" class="ttl-simulation-marker" type="button" title="جابجایی قیمت فرضی" aria-label="جابجایی قیمت فرضی" hidden>✥</button>
                <div id="ttl-crosshair-x" class="ttl-crosshair ttl-crosshair-x" hidden></div>
                <div id="ttl-crosshair-y" class="ttl-crosshair ttl-crosshair-y" hidden></div>
                <div id="ttl-empty" class="ttl-empty" role="img" aria-label="داده‌ای برای نمودار موجود نیست" hidden><svg viewBox="0 0 48 48" aria-hidden="true"><rect x="6" y="9" width="36" height="30" rx="4"/><path d="M6 16h36M14 25h5M29 25h5M16 33h16M10 6l28 36"/></svg></div>
                <div id="ttl-candle-info" class="ttl-candle-info" aria-live="polite" hidden></div>
                <div id="ttl-axis-countdown" class="ttl-axis-countdown" hidden><div class="ttl-axis-price"></div><div class="ttl-axis-timer"></div></div>
                <div id="ttl-axis-cursor" class="ttl-axis-cursor" hidden></div>
            </div>
            <div id="ttl-lines-list" class="ttl-lines-list" aria-live="polite"></div>
            <div id="ttl-contact-loading-layer" class="ttl-contact-loading-layer" aria-live="polite"></div>
            <div id="ttl-handle-layer" class="ttl-handle-layer"></div>

            <section id="ttl-result-section" class="ttl-result-section" aria-label="نتیجهٔ معامله">
                <button id="ttl-result-toggle" class="ttl-result-toggle" type="button" aria-expanded="true" aria-controls="ttl-result-header ttl-compact-levels" aria-label="جمع کردن نتیجه استراتژی" title="جمع کردن نتیجه استراتژی"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>
                <div id="ttl-result-header" class="ttl-result-header"><strong id="ttl-result-side" class="ttl-result-signal" aria-live="polite">—</strong><button id="ttl-simulation-control" class="ttl-simulation-control" type="button" aria-label="کشیدن قیمت فرضی روی چارت" title="برای بررسی قیمت فرضی روی چارت بکشید">✥</button><button id="ttl-orders-open" class="ttl-result-info" type="button" aria-label="نمایش سفارش‌ها، اتصال صرافی قطع" title="سفارش‌ها · اتصال صرافی قطع"><svg class="ttl-orders-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 4h12v16H8zM4 7h2M4 12h2M4 17h2M11 8h6M11 12h6M11 16h4"/></svg><span id="ttl-exchange-status-icon" class="ttl-exchange-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 13a4 4 0 0 0 5.7 0l2.8-2.8a4 4 0 0 0-5.7-5.7L11 6.3M14 11a4 4 0 0 0-5.7 0L5.5 13.8a4 4 0 0 0 5.7 5.7l1.8-1.8M4 4l16 16"/></svg></span></button><button id="ttl-result-info" class="ttl-result-info" type="button" aria-label="جزئیات تحلیل" title="جزئیات تحلیل">ⓘ<span id="ttl-analysis-loading" class="ttl-spinner" role="status" aria-label="در حال محاسبه تحلیل" hidden></span></button></div>
                <div id="ttl-compact-levels" class="ttl-compact-levels" aria-live="polite"></div>
            </section>
            <dialog id="ttl-result-dialog" class="ttl-dialog" aria-labelledby="ttl-dialog-title">
                <header><h2 id="ttl-dialog-title">جزئیات تحلیل</h2><button id="ttl-dialog-close" class="ttl-dialog-close" type="button" aria-label="بستن">✕</button></header>
                <p id="ttl-result-note" class="ttl-result-note"></p>
                <div id="ttl-strategy-results" class="ttl-result-note" aria-live="polite"></div>
            </dialog>
            <dialog id="ttl-zone-dialog" class="ttl-dialog" aria-label="تنظیمات محدوده">
                <header><button id="ttl-zone-close" class="ttl-dialog-close" type="button" aria-label="بستن">✕</button></header>
                <div class="ttl-zone-form">
                    <input id="ttl-zone-risk" type="number" min="0.1" max="30" step="0.1" placeholder="ریسک محدوده (درصد)" aria-label="ریسک محدوده (درصد)">
                    <div id="ttl-zone-entries"></div>
                    <div><button id="ttl-zone-add" class="ttl-dialog-close ttl-zone-icon" type="button" aria-label="افزودن نقطه ورود" title="افزودن نقطه ورود"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></button></div>
                    <p id="ttl-zone-total"></p>
                    <p id="ttl-zone-error" class="ttl-zone-error" role="alert" hidden></p>
                    <div id="ttl-zone-recovery" hidden><button id="ttl-zone-retry" class="ttl-dialog-close" type="button">تلاش دوباره</button> <button id="ttl-zone-restore" class="ttl-dialog-close" type="button">بازگردانی تنظیمات ذخیره‌شده</button></div>
                </div>
                <div class="ttl-zone-actions"><button id="ttl-zone-chart-edit" class="ttl-dialog-close" type="button" title="ویرایش ورودها روی نمودار" aria-label="ویرایش ورودها روی نمودار"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4l11-11-4-4L4 16v4ZM13.5 6.5l4 4M15 5l1.5-1.5a2.1 2.1 0 0 1 3 3L18 8"/></svg></button></div>
            </dialog>
            <dialog id="ttl-orders-dialog" class="ttl-dialog" aria-labelledby="ttl-orders-title">
                <header><h2 id="ttl-orders-title">سفارش‌ها</h2><button id="ttl-orders-close" class="ttl-dialog-close" type="button" aria-label="بستن">✕</button></header>
                <div class="ttl-orders-summary"><label class="ttl-orders-switch"><input id="ttl-exchange-switch" type="checkbox" role="switch" disabled><span class="ttl-switch-track" aria-hidden="true"></span><span id="ttl-exchange-label">اتصال صرافی</span></label><strong id="ttl-exchange-balance">موجودی: —</strong></div>
                <div class="ttl-orders-summary"><label class="ttl-orders-switch"><input id="ttl-orders-enabled" type="checkbox" role="switch"><span class="ttl-switch-track" aria-hidden="true"></span><span>فعال‌سازی سفارش‌ها</span></label><button id="ttl-session-start" class="ttl-dialog-close" type="button">شروع سشن جدید</button></div>
                <div id="ttl-exchange-confirm" class="ttl-exchange-confirm" hidden><span>اتصال چارت به صرافی فعال شود؟</span><button id="ttl-exchange-confirm-yes" type="button">تأیید</button><button id="ttl-exchange-confirm-no" type="button">انصراف</button></div>
                <p id="ttl-exchange-loading" class="ttl-exchange-loading" role="status" aria-live="polite" hidden><span class="ttl-spinner" aria-hidden="true"></span><span>در حال بررسی اتصال…</span></p>
                <p id="ttl-orders-error" role="status" hidden></p>
                <section class="ttl-orders-group"><h3>حساب شبیه‌سازی داخلی</h3><strong id="ttl-simulated-balance">موجودی: —</strong><div id="ttl-simulated-orders"></div><small>سفارش‌ها با کندل‌های بسته‌شده و قاعده محافظه‌کارانه بررسی می‌شوند.</small></section>
                <section class="ttl-orders-group"><h3>تاریخچه سشن‌ها</h3><div id="ttl-session-history"></div></section>
                <section class="ttl-orders-group"><h3>معاملات باز</h3><div id="ttl-orders-reached"></div></section>
                <section class="ttl-orders-group pending"><h3>سفارش‌های در انتظار</h3><div id="ttl-orders-pending"></div></section>
            </dialog>
        </section>

        <dialog id="ttl-panel-news" class="ttl-dialog" aria-labelledby="ttl-news-title">
            <header><h2 id="ttl-news-title">اخبار</h2><button id="ttl-news-close" class="ttl-dialog-close" type="button" aria-label="بستن">✕</button></header>
            <p id="ttl-news-alert-message" class="ttl-news-alert" role="alert" hidden></p>
            <p id="ttl-news-status" role="status" hidden></p>
            <div class="ttl-news-table-wrap">
                <table class="ttl-news-table">
                    <thead><tr><th>زمان (تهران)</th><th>رویداد</th><th>اهمیت</th><th>پیش‌بینی</th><th>قبلی</th></tr></thead>
                    <tbody id="ttl-news-rows"><tr><td colspan="5">در حال دریافت…</td></tr></tbody>
                </table>
            </div>
        </dialog>

        <dialog id="ttl-panel-rules" class="ttl-dialog" aria-labelledby="ttl-rules-title">
            <header><h2 id="ttl-rules-title">قوانین معامله</h2><button id="ttl-rules-close" class="ttl-dialog-close" type="button" aria-label="بستن">✕</button></header>
            <div id="ttl-rules-content" class="ttl-rules-placeholder" aria-live="polite">
                <p>قوانین این استراتژی هنوز ثبت نشده‌اند.</p>
            </div>
        </dialog>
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
    const timeframeSelect = document.getElementById('ttl-timeframe-select');
    const marketField = document.getElementById('ttl-market');
    const linesList = document.getElementById('ttl-lines-list');
    const drawButton = document.getElementById('ttl-draw-line');
    const dashedLineButton = document.getElementById('ttl-draw-dashed-line');
    const zoneButton = document.getElementById('ttl-draw-zone');
    const tabButtons = {
        news: document.getElementById('ttl-tab-news'),
        rules: document.getElementById('ttl-tab-rules')
    };
    const newsDialog = document.getElementById('ttl-panel-news');
    const rulesDialog = document.getElementById('ttl-panel-rules');
    const deleteUrlTemplate = @json(route('chart.lines.destroy', ['trendLine' => '__ID__']));
    const updateUrlTemplate = @json(route('chart.lines.update', ['trendLine' => '__ID__']));
    const contactUrlTemplate = @json(route('chart.lines.contact', ['trendLine' => '__ID__']));
    if (!window.LightweightCharts) { status.textContent = 'کتابخانه نمودار بارگذاری نشد.'; return; }

    const chart = LightweightCharts.createChart(el, {
        width: el.clientWidth, height: el.clientHeight,
        layout: { background: { type: 'solid', color: '#0f172a' }, textColor: '#cbd5e1' },
        grid: { vertLines: { color: '#1e293b' }, horzLines: { color: '#1e293b' } },
        crosshair: { mode: LightweightCharts.CrosshairMode.Normal, vertLine:{visible:false}, horzLine:{visible:false, labelVisible:false} },
        rightPriceScale: { borderColor: '#334155', scaleMargins: { top: 0.1, bottom: 0.1 } },
        timeScale: { borderColor: '#334155', timeVisible: true, secondsVisible: false, barSpacing: 6, rightOffset: 8, shiftVisibleRangeOnNewBar: false },
        localization: { locale: 'en-US' }
    });
    const series = chart.addCandlestickSeries({ upColor:'#26a69a', downColor:'#ef5350', borderUpColor:'#26a69a', borderDownColor:'#ef5350', wickUpColor:'#26a69a', wickDownColor:'#ef5350', lastValueVisible:false });

    tabButtons.news.addEventListener('click', () => newsDialog.showModal());
    tabButtons.rules.addEventListener('click', () => rulesDialog.showModal());
    document.getElementById('ttl-news-close').addEventListener('click', () => newsDialog.close());
    document.getElementById('ttl-rules-close').addEventListener('click', () => rulesDialog.close());

    let timeframe = '5m';
    try { timeframe = localStorage.getItem('chart.timeframe') || timeframe; } catch (_) {}
    const candleInfo = document.getElementById('ttl-candle-info');
    const strategyField = document.getElementById('ttl-strategy');
    const strategyOptions = @json($chartStrategyOptions);
    const activeStrategyOptions = () => strategyOptions[strategyField.value] || {};
    const usesGoldenZones = () => !!activeStrategyOptions().golden_zones;
    const strategyRules = {1: [
        'اگر محدوده معامله فعال کاملاً پایین ناحیه سبز سه خط یا کاملاً بالای ناحیه قرمز باشد، تا پیش از اولین برخورد قیمت به آن یک بار ۳ امتیاز ریسک کسر می‌شود. برخورد سایه کندل هم حساب می‌شود.',
        'اگر کندل از بالا وارد محدوده شود، محدوده خرید است؛ اگر از پایین وارد شود، محدوده فروش است. برخورد سایه هم کافی است.',
        'بررسی از زمان رسم محدوده آغاز می‌شود. محدوده به‌طور پیش‌فرض همراه کندل‌های جدید جلو می‌رود؛ می‌توانید انتهای آن را خودتان تعیین کنید.',
        'بعد از ورود قیمت، محدوده فعال ۵ امتیاز پایه دارد. اگر ارتفاع آن حداکثر ۰٫۲٪ قیمت لبه پایین باشد، یک ورود با حجم کامل در وسط آن در نظر گرفته می‌شود. در محدوده‌های بلندتر، ارتفاع با میانگین کندل‌ها از ۱۰ کندل پیش از رسم تا اولین ورود مقایسه می‌شود: بیش از ۱۰ برابر میانگین یعنی دو ورود پیش‌فرض ۵۰٪؛ در غیر این صورت سه ورود ۲۵٪، ۵۰٪ و ۲۵٪ در ابتدا، وسط و انتهای محدوده در نظر گرفته می‌شود.',
        'هر محدوده به حد ضرر و حد سود نیاز دارد و می‌توانید هر دو را جابه‌جا کنید. فاصله اولیه هرکدام از لبه مربوط برابر ارتفاع محدوده است. برخوردهای گذشته از زمان شروع محدوده هم بررسی می‌شوند.',
        'نتیجه برای نخستین محدوده معتبر در مسیر قیمت نمایش داده می‌شود؛ پس از عبور از آن، محدوده بعدی بررسی می‌شود. اگر محدوده خرید و فروش پیش رو باشند، نزدیک‌تر انتخاب می‌شود.',
        'بعد از ورود، هر بار که قیمت یک‌پنجم فاصله لبه ورود تا حد سود را طی کند، یک امتیاز کم می‌شود. رسیدن به حد سود یا صفر شدن امتیاز، محدوده را منقضی می‌کند.',
        'رسیدن سایه یا بدنه کندل به حد ضرر هم محدوده را منقضی می‌کند. محدوده منقضی تا گذشت زمانی برابر عرض آن قفل می‌ماند؛ بخش بین حد ضرر و حد سود هاشور می‌خورد و رسم محدوده جدید در آن مجاز نیست.',
        'اگر محدوده‌های معتبر کاملاً یا تا حدی هم‌پوشانی داشته باشند، امتیاز همه آن‌ها حساب می‌شود و امتیاز محدوده‌ای که ارتفاع کمتری دارد ۵۰٪ افزایش می‌یابد. امتیاز خرید و فروش از هم کم می‌شوند؛ ورودهای هر محدوده مستقل‌اند.',
        'از ۳۰ دقیقه قبل تا ۳۰ دقیقه بعد از خبر، خبر مهم ۳ امتیاز و خبر متوسط ۱ امتیاز کم می‌کند. برای خبرهای هم‌زمان فقط بیشترین اثر و برای زمان‌های متفاوت مجموع اثرها حساب می‌شود.',
        'پس از برخورد به حد ضرر، تا زمانی برابر دو برابر عرض محدوده، ۲ امتیاز ریسک کسر می‌شود. اگر چند اثر هم‌زمان باشند، این کسر فقط یک بار اعمال می‌شود.',
        'برای دو محدوده جدا و هم‌جهت در مسیر قیمت، اگر محدوده بعدی بلندتر باشد اولی ۲ امتیاز از دست می‌دهد و دومی ۲ امتیاز می‌گیرد؛ اگر کوتاه‌تر باشد این تغییر برای هرکدام یک امتیاز است. مسیر خرید به پایین و مسیر فروش به بالاست.',
        'نسبت سود به ضرر با ورود فرضی در وسط محدوده و احتساب کارمزد صرافی فعال محاسبه می‌شود. نسبت بیشتر از یک‌سوم یک امتیاز اضافه، برابر یک‌سوم امتیاز صفر و کمتر از آن دست‌کم ۳ امتیاز منفی دارد؛ با کاهش نسبت تا آستانه یک‌پنجاهم، کسر امتیاز تا ۵۰ افزایش می‌یابد.',
        'امتیازهای خرید و فروش با عوامل ریسک ترکیب می‌شوند. اگر قدرت نهایی به صفر یا کمتر برسد، سیگنال ورود نمایش داده نمی‌شود.'
        ,'هر محدوده را می‌توان تا لبه زمانی اولیه هنگام رسم یا آخرین کندل، هرکدام عقب‌تر باشد، جابه‌جا کرد؛ محدودیت‌های محدوده قفل‌شده و معامله فعال همچنان برقرارند.'
        ,'حجم هر ورود از موجودی، ریسک، فاصله تا حد ضرر و کارمزد محاسبه می‌شود. پیش از پرشدن، تغییر حد ضرر حجم را بازحساب می‌کند؛ پس از پرشدن بخشی از معامله، حجم ثابت می‌ماند و افزایش ریسک بیش از مقدار ثبت‌شده مجاز نیست.'
        ,'خاموش‌کردن سفارش‌ها ورودهای در انتظار را لغو و پردازش خودکار موقعیت‌های فعال را متوقف می‌کند؛ پس از روشن‌کردن، کندل‌های دوره توقف بررسی می‌شوند.'
        ,'ریسک مؤثر هر محدوده با امتیاز همان محدوده تنظیم می‌شود: امتیاز ۱ تا ۵ به همان نسبت از ریسک انتخاب‌شده استفاده می‌کند؛ بالاتر از ۵، هر امتیاز یک واحد درصد به ریسک اضافه می‌کند. مجموع ریسک هم‌جهت حداکثر ۳۰٪ است و امتیاز صفر ورودهای در انتظار را غیرفعال می‌کند.'
    ]};
    function renderStrategyRules() {
        const number = strategyField.value;
        document.getElementById('ttl-rules-title').textContent = `قوانین معامله استراتژی ${number}`;
        const content = document.getElementById('ttl-rules-content');
        content.replaceChildren();
        const rules = strategyRules[number] || [];
        if (!rules.length) { content.textContent = 'قوانین این استراتژی هنوز ثبت نشده‌اند.'; return; }
        const groups = [
            ['قوانین سه ترندلاین', [
                'برای تشکیل محدوده به سه خط روند معتبر و هم‌جهت نیاز است. خط‌های صعودی برای فروش و خط‌های نزولی برای خرید جداگانه بررسی می‌شوند؛ خط‌چین و خط افقی در این بخش حساب نمی‌شوند.',
                'در خط نزولی سقف کندل‌ها و در خط صعودی کف آن‌ها بررسی می‌شود. کندل با سقف بالاتر یا کف پایین‌تر در فاصله حداکثر ۵٪ طول خط جایگزین نامزد فعلی می‌شود؛ کندل‌های با فاصله بیشتر از ۵٪ و کمتر از ۱۰٪ نامزد جدید نمی‌شوند.',
                'فاصله مجاز تماس، ۷٪ ارتفاع حرکت بین نامزد و سقف یا کف مقابل آن است و در دو طرف نقطه نامزد اعمال می‌شود. تماس مستقل بعدی باید دست‌کم ۱۰٪ طول مؤثر خط از نامزد قبلی فاصله داشته باشد؛ فاصله دقیقاً ۱۰٪ نیز پذیرفته است.',
                'کندل‌های ۱۰٪ طول خط پیش از تماس اول هم بررسی می‌شوند. اگر سقف آن‌ها در خط نزولی از سقف تماس اول به‌علاوه فاصله مجاز بالاتر باشد، یا کف آن‌ها در خط صعودی از کف تماس اول منهای فاصله مجاز پایین‌تر باشد، تماس اول نامعتبر است.',
                'هر خط باید دست‌کم دو تماس معتبر و هیچ تماس نامعتبر واقعیِ نادیده‌گرفته‌نشده نداشته باشد. اگر کندلی کامل در سمت نامجاز باشد، تنها وقتی خط نامعتبر می‌شود که حتی سایه نزدیک آن نیز از تلرانس ۷٪ ارتفاع حرکت آخرین نامزد عبور کند. دایره قرمز تماس نامعتبر و آبی کمرنگ تماس نادیده‌گرفته‌شده است. نامزد نامعتبر بدون برخورد واقعی نمایش داده می‌شود اما خط را نامعتبر نمی‌کند.',
                'ترتیب شروع خطوط از نخستین تماس معتبر سنجیده می‌شود و شیب آن‌ها باید به‌ترتیب بیشتر شود. امتداد رو به عقب خط دوم و سوم باید خط قبلی را در بخش ۱۰٪ تا ۹۰٪ طول مؤثر آن قطع کند.',
                'محدوده بین خط دوم و سوم بدون انتظار برای شکست خط سوم تشکیل می‌شود. وقتی قیمت در محدوده فعال باشد، ۳ امتیاز پایه می‌گیرد؛ اگر محدوده کاملاً داخل محدوده مخالف باشد، ۲ امتیاز دیگر هم می‌گیرد.',
                'اگر قیمت به ۲۰٪ نزدیک خط دوم برسد، محدوده منقضی و به رنگ خاکستری و هاشور نمایش داده می‌شود.',
                'با بسته‌شدن کندل تازه، اعتبار هر خط در همان تایم‌فریم دوباره بررسی می‌شود. نامعتبر شدن خط دوم یا سوم شکست آن خط است و محدوده سه‌خطی دیگر معتبر نیست؛ خط رسم‌شده برای بررسی و ویرایش باقی می‌ماند.',
                'خطوط معتبر در تایم‌فریم تا ۱۵ دقیقه به‌ترتیب ۳۰، ۲۵ و ۲۰ کندل و در تایم‌فریم بالاتر ۲۰، ۱۵ و ۱۰ کندل جلوتر امتداد می‌یابند. خطی که از قبل بلندتر باشد کوتاه نمی‌شود.'
            ]],
            ['قوانین محدوده معامله', rules.slice(1, 9).concat(rules.slice(10, 13))],
            ['قوانین مشترک', [rules[0], rules[9], rules[13], 'قیمت فرضی از طریق نشانگر چارت بررسی می‌شود و برخوردهای شبیه‌سازی‌شده از زمان شروع محدوده لحاظ می‌شوند.']]
        ];
        groups.forEach(([title, entries]) => {
            const section = document.createElement('section'); section.className = 'ttl-rule-group';
            const heading = document.createElement('h3'); heading.textContent = title; section.appendChild(heading);
            entries.forEach(text => { const paragraph = document.createElement('p'); paragraph.textContent = text; section.appendChild(paragraph); });
            content.appendChild(section);
        });
    }
    renderStrategyRules();
    const axisCountdown = document.getElementById('ttl-axis-countdown');
    const axisCursor = document.getElementById('ttl-axis-cursor');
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
    const shapeSaves = new Map();
    const shapeDeletes = new Set();
    let selectedShapeId = null;
    let candidateShapeIds = new Set();
    let dragState = null;
    let candleTimes = [];
    let analysisRequestId = 0;
    let pendingTimeframeValidation = null;
    let analysisRunning = null;
    let analysisPending = false;
    let analysisFailed = false;
    let analysisDebouncePromise = null;
    let analysisDebounceTimer = null;
    let analysisDebounceResolve = null;
    let simulationPoint = null;
    let simulationDrag = null;
    let simulationTouchedZoneIds = new Set();
    let suppressSimulationClick = false;
    const simulationControl = document.getElementById('ttl-simulation-control');
    const simulationMarker = document.getElementById('ttl-simulation-marker');
    let linesRequestId = 0;
    let analysisZones = new Map();
    let trendLineZones = [];
    let trendLineExtensions = {};
    let trendLineContacts = [];
    let contactHitTargets = [];
    const pendingContactChanges = new Set();
    const contactKey = (contact, symbol = marketField.value, frame = timeframe, strategy = strategyField.value) => `${symbol}:${frame}:${strategy}:${contact.id}:${contact.time}`;
    let zoneDialogShapeId = null;
    let entryEditingZoneId = null;
    let entryPointer = null;
    const zoneDrafts = new Map();
    const savedZoneSettings = new Map();
    const zonePendingSaves = new Map();
    const zoneGeometryEntries = new Map();
    let ordersEnabled = @json(app(\App\Services\ThreeTrendLines\ChartTradingSessions::class)->enabled(auth()->id()));
    let simulatedOrdersByZone = new Map();
    let zoneSettingsContext = null;
    const defaultZoneRisk = @json(\App\Models\UserAccountSetting::getDefaultRisk(auth()->id(), (bool) (auth()->user()->getCurrentExchange()?->is_demo_active ?? false)));
    let analysisCandleTime = null;
    const lineColors = ['#f59e0b', '#38bdf8', '#f472b6', '#a78bfa', '#34d399'];
    const resultDialog = document.getElementById('ttl-result-dialog');
    const zoneDialog = document.getElementById('ttl-zone-dialog');
    const zoneRiskInput = document.getElementById('ttl-zone-risk');
    const zoneEntries = document.getElementById('ttl-zone-entries');
    const zoneError = document.getElementById('ttl-zone-error');
    document.getElementById('ttl-zone-close').addEventListener('click', () => zoneDialog.close());
    zoneDialog.addEventListener('close', () => drawShapes());
    function zoneDraft(shape) {
        const id = Number(shape.id);
        if (!zoneDrafts.has(id)) {
            const zone = analysisZones.get(id);
            const entries = (zone?.entries || []).map(entry => ({price:Number(entry.price), volume:Number(entry.volume) * 25}));
            if (!entries.length) entries.push({price:(Number(shape.start_price) + Number(shape.end_price)) / 2, volume:100});
            zoneDrafts.set(id, {risk:defaultZoneRisk == null ? '' : Math.min(30, Number(defaultZoneRisk)), entries, autoEntries:true});
        }
        return zoneDrafts.get(id);
    }
    function repairAutomaticZoneDraft(shape) {
        const id = Number(shape.id), draft = zoneDraft(shape), zone = analysisZones.get(id);
        if (savedZoneSettings.has(id) || !draft.autoEntries) return;
        const lower = Math.min(Number(shape.start_price), Number(shape.end_price)), upper = Math.max(Number(shape.start_price), Number(shape.end_price));
        const invalid = !draft.entries.length || draft.entries.some(entry => !Number.isFinite(Number(entry.price)) || Number(entry.price) < lower || Number(entry.price) > upper || !Number.isFinite(Number(entry.volume)) || Number(entry.volume) <= 0) || draft.entries.reduce((sum, entry) => sum + Number(entry.volume), 0) > 100.00000001;
        if (!invalid) return;
        const buy = (zone?.direction || zone?.preview_direction) !== 'sell', height = upper - lower;
        if (zone?.entry_mode === 'three') draft.entries = [{price:buy ? upper : lower, volume:25}, {price:(lower + upper) / 2, volume:50}, {price:buy ? lower : upper, volume:25}];
        else if (zone?.entry_mode === 'manual') draft.entries = [{price:lower + height * (buy ? 2 : 1) / 3, volume:50}, {price:lower + height * (buy ? 1 : 2) / 3, volume:50}];
        else draft.entries = [{price:(lower + upper) / 2, volume:100}];
    }
    function zoneDraftMaxRisk(shape) {
        const zone = analysisZones.get(Number(shape.id));
        const direction = zone?.direction || zone?.preview_direction;
        let used = 0;
        if (direction) zoneDrafts.forEach((draft, id) => {
            const other = analysisZones.get(id);
            if (id !== Number(shape.id) && other && !other.expired && (other.direction || other.preview_direction) === direction && Number.isFinite(Number(draft.risk))) used += Number(draft.risk);
        });
        return Math.max(0, Math.min(30 - used, defaultZoneRisk == null ? 30 : Number(defaultZoneRisk)));
    }
    function zoneDraftValid(shape, showError = true) {
        const draft = zoneDraft(shape), lower = Math.min(Number(shape.start_price), Number(shape.end_price)), upper = Math.max(Number(shape.start_price), Number(shape.end_price));
        const tolerance = Math.max(0.00000001, Math.max(Math.abs(lower), Math.abs(upper)) * 0.0000000001);
        draft.entries.forEach(entry => {
            const price = Number(entry.price);
            if (Number.isFinite(price) && price >= lower - tolerance && price <= upper + tolerance) entry.price = Math.max(lower, Math.min(upper, price));
        });
        const risk = Number(draft.risk), maxRisk = zoneDraftMaxRisk(shape);
        const total = draft.entries.reduce((sum, entry) => sum + Number(entry.volume), 0);
        let message = '';
        if (draft.risk === '' || !Number.isFinite(risk) || risk < 0.1 || risk > maxRisk) message = `ریسک باید بین ۰٫۱ و ${maxRisk} درصد باشد.`;
        else if (!draft.entries.length) message = 'حداقل یک نقطه ورود لازم است.';
        else if (!analysisZones.get(Number(shape.id))?.max_entries || draft.entries.length > analysisZones.get(Number(shape.id)).max_entries) message = 'تعداد ورودها از حد مجاز ارتفاع محدوده بیشتر است یا تحلیل هنوز آماده نیست.';
        else if (draft.entries.some(entry => !Number.isFinite(Number(entry.price)) || Number(entry.price) < lower || Number(entry.price) > upper || !Number.isFinite(Number(entry.volume)) || Number(entry.volume) <= 0 || Number(entry.volume) > 100)) message = 'قیمت هر ورود باید داخل محدوده و حجم آن بیشتر از صفر باشد.';
        else if (total > 100.00000001) message = 'مجموع حجم ورودها نباید از ۱۰۰٪ بیشتر شود.';
        if (showError) { zoneError.textContent = message; zoneError.hidden = !message; }
        return !message;
    }
    function adjustEntryVolume(entries, index, requested) {
        const entry = entries[index];
        const others = entries.filter((_, otherIndex) => otherIndex !== index);
        const total = entries.reduce((sum, item) => sum + Number(item.volume), 0);
        const available = Math.max(0, 100 - total);
        const transferable = others.reduce((sum, item) => sum + Math.max(0, Number(item.volume) - 0.01), 0);
        const next = Math.min(100, Math.max(0.01, requested), Number(entry.volume) + available + transferable);
        let excess = Math.max(0, next - Number(entry.volume) - available);
        let remaining = others.filter(item => Number(item.volume) > 0.01);
        while (excess > 0.00000001 && remaining.length) {
            const share = excess / remaining.length;
            remaining.forEach(item => {
                const reduction = Math.min(share, Number(item.volume) - 0.01);
                item.volume = Number(item.volume) - reduction;
                excess -= reduction;
            });
            remaining = remaining.filter(item => Number(item.volume) > 0.01000001);
        }
        entry.volume = next;
    }
    function updateVolumeControls(draft) {
        zoneEntries.querySelectorAll('[data-volume-index]').forEach(input => {
            const volume = draft.entries[Number(input.dataset.volumeIndex)].volume;
            input.value = volume;
            input.parentElement.querySelector('output').textContent = `${Number(volume.toFixed(2))}٪`;
        });
        document.getElementById('ttl-zone-total').textContent = `مجموع حجم: ${Number(draft.entries.reduce((sum, item) => sum + Number(item.volume), 0).toFixed(2))}٪`;
    }
    function renderZoneDraft(shape) {
        const draft = zoneDraft(shape);
        zoneRiskInput.value = draft.risk;
        zoneRiskInput.max = zoneDraftMaxRisk(shape);
        zoneEntries.replaceChildren();
        draft.entries.forEach((entry, index) => {
            const row = document.createElement('div'); row.className = 'ttl-zone-entry';
            const priceLabel = document.createElement('label');
            const price = document.createElement('input'); price.type = 'number'; price.step = 'any'; price.value = Number(entry.price).toFixed(2);
            price.setAttribute('aria-label', `قیمت ورود ${index + 1}`);
            price.min = Math.min(Number(shape.start_price), Number(shape.end_price)); price.max = Math.max(Number(shape.start_price), Number(shape.end_price));
            price.disabled = draft.risk === '';
            price.addEventListener('input', () => { draft.autoEntries = false; entry.price = price.value === '' ? NaN : Number(price.value); scheduleZoneSave(shape); });
            priceLabel.appendChild(price);
            const volumeLabel = document.createElement('label');
            const volumeValue = document.createElement('output');
            const volume = document.createElement('input'); volume.type = 'range'; volume.min = '0.01'; volume.max = '100'; volume.step = '0.01'; volume.value = entry.volume; volume.dataset.volumeIndex = index;
            volume.setAttribute('aria-label', `حجم ورود ${index + 1} (درصد)`);
            volume.disabled = draft.risk === '';
            volume.addEventListener('input', () => { draft.autoEntries = false; adjustEntryVolume(draft.entries, index, Number(volume.value)); updateVolumeControls(draft); scheduleZoneSave(shape); });
            volumeLabel.append(volumeValue, volume);
            const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'ttl-dialog-close ttl-zone-icon'; remove.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/></svg>'; remove.setAttribute('aria-label', `حذف نقطه ورود ${index + 1}`); remove.disabled = draft.entries.length === 1 || draft.risk === '';
            remove.addEventListener('click', () => { draft.autoEntries = false; draft.entries.splice(index, 1); renderZoneDraft(shape); scheduleZoneSave(shape); });
            row.append(priceLabel, volumeLabel, remove); zoneEntries.appendChild(row);
        });
        updateVolumeControls(draft);
        document.getElementById('ttl-zone-chart-edit').disabled = draft.risk === '';
        document.getElementById('ttl-zone-add').disabled = draft.risk === '' || !analysisZones.get(Number(shape.id))?.max_entries || draft.entries.length >= analysisZones.get(Number(shape.id)).max_entries;
        zoneDraftValid(shape);
    }
    function openZoneDialog(shape) {
        if (!shape || shape.shape_type !== 'trade_zone' || shapeDeletes.has(Number(shape.id)) || !zoneCanBeConfigured(shape)) return;
        zoneDialogShapeId = Number(shape.id);
        renderZoneDraft(shape);
        document.getElementById('ttl-zone-recovery').hidden = !zonePendingSaves.get(Number(shape.id))?.dirty;
        if (!zoneDialog.open) zoneDialog.showModal();
    }
    zoneRiskInput.addEventListener('input', () => {
        const shape = shapes.find(item => Number(item.id) === zoneDialogShapeId);
        if (!shape) return;
        repairAutomaticZoneDraft(shape);
        zoneDraft(shape).risk = zoneRiskInput.value;
        renderZoneDraft(shape);
        const disabled = zoneRiskInput.value === '';
        zoneEntries.querySelectorAll('input').forEach(input => { input.disabled = disabled; });
        zoneEntries.querySelectorAll('button').forEach(button => { button.disabled = disabled || zoneDraft(shape).entries.length === 1; });
        document.getElementById('ttl-zone-chart-edit').disabled = disabled;
        document.getElementById('ttl-zone-add').disabled = disabled || !analysisZones.get(Number(shape.id))?.max_entries || zoneDraft(shape).entries.length >= analysisZones.get(Number(shape.id)).max_entries;
        scheduleZoneSave(shape);
    });
    document.getElementById('ttl-zone-add').addEventListener('click', () => {
        const shape = shapes.find(item => Number(item.id) === zoneDialogShapeId);
        if (!shape) return;
        const draft = zoneDraft(shape);
        const maximum = analysisZones.get(Number(shape.id))?.max_entries;
        if (!maximum || draft.entries.length >= maximum) return;
        draft.autoEntries = false;
        draft.entries.push({price:(Number(shape.start_price) + Number(shape.end_price)) / 2, volume:0});
        adjustEntryVolume(draft.entries, draft.entries.length - 1, 0.1);
        if (draft.entries.at(-1).volume < 0.01) { draft.entries.pop(); zoneError.textContent = 'حجم کافی برای افزودن نقطه ورود وجود ندارد.'; zoneError.hidden = false; return; }
        renderZoneDraft(shape);
        scheduleZoneSave(shape);
    });
    function zoneCanBeConfigured(shape) {
        const zone = analysisZones.get(Number(shape.id));
        return ordersEnabled && (!zone || (!zone.expired && !zone.stopped)) && !shapeSaves.has(Number(shape.id)) && dragState?.id !== Number(shape.id);
    }
    function scheduleZoneSave(shape) {
        const id = Number(shape.id);
        const pending = zonePendingSaves.get(id) || {timer:null, running:null, revision:0};
        zonePendingSaves.set(id, pending);
        clearTimeout(pending.timer);
        pending.revision++;
        pending.dirty = true;
        if (!zoneDraftValid(shape, zoneDialog.open && zoneDialogShapeId === id)) {
            pending.payload = null;
            if (zoneDialog.open && zoneDialogShapeId === id) document.getElementById('ttl-zone-recovery').hidden = false;
            status.textContent = 'تنظیمات نامعتبر ذخیره نشده‌اند.';
            return;
        }
        pending.payload = {...structuredClone(zoneDraft(shape)), strategy:strategyField.value, timeframe};
        pending.context = `${marketField.value}:${strategyField.value}`;
        pending.deadline = Date.now() + 3000;
        pending.timer = setTimeout(() => savePendingZone(shape, pending), 3000);
        status.textContent = 'تنظیمات محدوده در انتظار ذخیره است.';
        drawShapes();
    }
    async function savePendingZone(shape, pending) {
        if (pending.running) await pending.running;
        if (Date.now() < pending.deadline) return;
        if (!pending.payload || shapeDeletes.has(Number(shape.id))) return;
        const payload = pending.payload, revision = pending.revision, context = pending.context;
        pending.payload = null;
        pending.running = (async () => {
            try {
                const response = await fetch(@json(route('chart.zones.settings.save', ['trendLine' => '__ID__'])).replace('__ID__', encodeURIComponent(String(shape.id))), {
                    method:'PUT', headers:{'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
                    body:JSON.stringify(payload)
                });
                if (!response.ok) {
                    const detail = await response.json().catch(() => ({}));
                    const messages = {
                        'Invalid zone bounds or risk.': 'ریسک انتخاب‌شده از سقف مجاز یا ریسک باقی‌مانده بیشتر است، یا محدوده معتبر نیست.',
                        'Invalid entry price or volume.': 'قیمت یا حجم یکی از نقاط ورود معتبر نیست.',
                        'Entry volume cannot exceed 100 percent.': 'مجموع حجم ورودها نباید بیشتر از ۱۰۰٪ باشد.',
                        'Too many entries for this zone height.': 'تعداد نقاط ورود برای ارتفاع فعلی محدوده بیش از حد مجاز است.',
                        'An active simulated order prevents editing these settings.': 'به دلیل فعال شدن بخشی از سفارش، ویرایش تنظیمات این محدوده مجاز نیست.',
                        'Orders are disabled.': 'سفارش‌ها غیرفعال هستند.',
                        'This expired zone is locked.': 'این محدوده تمام شده و ویرایش آن مجاز نیست.',
                        'Zone analysis is unavailable.': 'تحلیل محدوده در دسترس نیست؛ چارت را دوباره بارگذاری کنید.',
                        'Simulated order reconciliation is unavailable.': 'بازیابی کندل‌های سفارش فعال ممکن نبود؛ پس از دسترسی به داده‌های بازار دوباره تلاش کنید.',
                        'Zone direction is unavailable.': 'جهت محدوده هنوز مشخص نیست.'
                    };
                    throw new Error(messages[detail.message] || (response.status === 422 ? 'اطلاعات ارسالی معتبر نیست؛ ریسک و نقاط ورود را بررسی کنید.' : `ذخیره تنظیمات ناموفق بود (خطای ${response.status}).`));
                }
                const result = await response.json();
                if (pending.revision === revision) { pending.dirty = false; pending.failed = false; document.getElementById('ttl-zone-recovery').hidden = true; }
                if (zoneSettingsContext === context) {
                    savedZoneSettings.set(Number(shape.id), structuredClone(result.settings));
                    if (pending.revision === revision) status.textContent = 'تنظیمات محدوده ذخیره شد.';
                    refreshAnalysis();
                }
            } catch (error) {
                if (pending.revision === revision) {
                    pending.failed = true;
                    status.textContent = error.message;
                    if (zoneDialog.open && zoneDialogShapeId === Number(shape.id)) { zoneError.textContent = error.message; zoneError.hidden = false; document.getElementById('ttl-zone-recovery').hidden = false; }
                }
            }
        })();
        await pending.running;
        pending.running = null;
    }
    document.getElementById('ttl-zone-retry').addEventListener('click', () => {
        const shape = shapes.find(item => Number(item.id) === zoneDialogShapeId);
        if (!shape) return;
        document.getElementById('ttl-zone-recovery').hidden = true;
        scheduleZoneSave(shape);
    });
    document.getElementById('ttl-zone-restore').addEventListener('click', () => {
        const id = zoneDialogShapeId, pending = zonePendingSaves.get(id);
        if (pending?.running) return;
        if (pending) clearTimeout(pending.timer);
        zonePendingSaves.delete(id);
        if (savedZoneSettings.has(id)) zoneDrafts.set(id, structuredClone(savedZoneSettings.get(id)));
        else zoneDrafts.delete(id);
        document.getElementById('ttl-zone-recovery').hidden = true;
        const shape = shapes.find(item => Number(item.id) === id);
        if (shape) renderZoneDraft(shape);
        drawShapes();
    });
    window.addEventListener('beforeunload', event => {
        if (![...zonePendingSaves.values()].some(pending => pending.dirty || pending.running)) return;
        event.preventDefault();
        event.returnValue = '';
    });
    document.getElementById('ttl-zone-chart-edit').addEventListener('click', () => {
        const shape = shapes.find(item => Number(item.id) === zoneDialogShapeId);
        if (!shape || zoneDraft(shape).risk === '' || !Number.isFinite(Number(zoneDraft(shape).risk)) || Number(zoneDraft(shape).risk) < 0.1 || Number(zoneDraft(shape).risk) > zoneDraftMaxRisk(shape)) return;
        entryEditingZoneId = Number(shape.id);
        selectedShapeId = null;
        zoneDialog.close(); syncCanvasInput(); drawShapes();
    });
    const resultSection = document.getElementById('ttl-result-section');
    const resultToggle = document.getElementById('ttl-result-toggle');
    resultToggle.addEventListener('click', () => {
        const collapsed = resultSection.classList.toggle('is-collapsed');
        const label = collapsed ? 'باز کردن نتیجه استراتژی' : 'جمع کردن نتیجه استراتژی';
        resultToggle.setAttribute('aria-expanded', String(!collapsed));
        resultToggle.setAttribute('aria-label', label);
        resultToggle.title = label;
    });
    function updateStrategyPresentation() {
        resultSection.hidden = !activeStrategyOptions().show_result;
        if (resultSection.hidden && resultDialog.open) resultDialog.close();
    }
    updateStrategyPresentation();
    document.getElementById('ttl-result-info').addEventListener('click', () => { resultDialog.showModal(); refreshAnalysis(true); });
    document.getElementById('ttl-dialog-close').addEventListener('click', () => resultDialog.close());
    const ordersDialog = document.getElementById('ttl-orders-dialog');
    const exchangeSwitch = document.getElementById('ttl-exchange-switch');
    const exchangeIcon = document.getElementById('ttl-exchange-status-icon');
    const ordersButton = document.getElementById('ttl-orders-open');
    const exchangeConfirm = document.getElementById('ttl-exchange-confirm');
    const exchangeLoading = document.getElementById('ttl-exchange-loading');
    const ordersEnabledSwitch = document.getElementById('ttl-orders-enabled');
    ordersEnabledSwitch.checked = ordersEnabled;
    let exchangeState = null;
    let exchangeBusy = false;
    const openOrders = () => { ordersDialog.showModal(); refreshExchange(); refreshSimulatedOrders(); refreshSessionHistory(); };
    ordersButton.addEventListener('click', openOrders);
    document.getElementById('ttl-orders-close').addEventListener('click', () => ordersDialog.close());
    ordersDialog.addEventListener('close', () => { exchangeConfirm.hidden = true; });
    ordersEnabledSwitch.addEventListener('change', async () => {
        const enabled = ordersEnabledSwitch.checked;
        if ([...zonePendingSaves.values()].some(item => item.dirty || item.running)) {
            ordersEnabledSwitch.checked = ordersEnabled;
            showExchangeError('ابتدا تغییرات ذخیره‌نشدهٔ محدوده‌ها را رفع کنید.');
            return;
        }
        ordersEnabledSwitch.disabled = true;
        try {
            const response = await fetch(@json(route('chart.simulated-orders.enabled')), {method:'PUT', headers:{'Content-Type':'application/json', Accept:'application/json', 'X-CSRF-TOKEN': @json(csrf_token())}, body:JSON.stringify({enabled})});
            if (!response.ok) throw new Error('تغییر وضعیت سفارش‌ها ذخیره نشد.');
            ordersEnabled = enabled;
            if (!enabled && entryEditingZoneId !== null) { entryEditingZoneId = null; entryPointer = null; syncCanvasInput(); }
            renderShapes(shapes); drawShapes(); refreshAnalysis(); showExchangeError('');
        } catch (error) { ordersEnabledSwitch.checked = ordersEnabled; showExchangeError(error.message); }
        finally { ordersEnabledSwitch.disabled = false; }
    });
    document.getElementById('ttl-session-start').addEventListener('click', async event => {
        if (shapeSaves.size || dragState || [...zonePendingSaves.values()].some(item => item.dirty || item.running)) { showExchangeError('ابتدا تغییرات در حال ویرایش یا ذخیره را تکمیل کنید.'); return; }
        if (!window.confirm('تمام شکل‌ها و سفارش‌های داخلی همه بازارها به تاریخچه منتقل شوند و سشن جدید با موجودی ۱۰۰۰ دلار شروع شود؟')) return;
        event.currentTarget.disabled = true;
        try {
            const response = await fetch(@json(route('chart.simulated-session.start')), {method:'POST', headers:{Accept:'application/json', 'X-CSRF-TOKEN': @json(csrf_token())}});
            if (!response.ok) throw new Error('شروع سشن جدید انجام نشد.');
            window.location.reload();
        } catch (error) { showExchangeError(error.message); event.currentTarget.disabled = false; }
    });
    async function refreshSessionHistory() {
        const container = document.getElementById('ttl-session-history');
        try {
            const response = await fetch(@json(route('chart.simulated-session.history')), {headers:{Accept:'application/json'}, cache:'no-store'});
            if (!response.ok) throw new Error();
            const data = await response.json();
            container.replaceChildren();
            data.sessions.forEach(session => {
                const row = document.createElement('div');
                row.textContent = `${session.created_at} · موجودی ${session.balance} دلار · ${session.trades} معامله · ${session.wins} سودده · ${session.losses} ضررده`;
                container.appendChild(row);
            });
            if (!data.sessions.length) container.textContent = 'هنوز سشنی ثبت نشده است.';
        } catch (_) { container.textContent = 'دریافت تاریخچه ناموفق بود.'; }
    }
    exchangeSwitch.addEventListener('change', () => {
        const connected = exchangeSwitch.checked;
        if (connected) {
            exchangeSwitch.checked = false;
            exchangeConfirm.hidden = false;
            showExchangeError('');
            return;
        }
        exchangeSwitch.checked = true;
        updateExchange(false);
    });
    document.getElementById('ttl-exchange-confirm-no').addEventListener('click', () => { exchangeConfirm.hidden = true; });
    document.getElementById('ttl-exchange-confirm-yes').addEventListener('click', () => {
        exchangeConfirm.hidden = true;
        updateExchange(true);
    });

    async function updateExchange(connected) {
        if (exchangeBusy) return;
        exchangeBusy = true;
        exchangeSwitch.disabled = true;
        exchangeLoading.hidden = false;
        showExchangeError('');
        try {
            const response = await fetch(@json(route('chart.exchange.update')), {method:'POST', headers:{'Content-Type':'application/json', Accept:'application/json', 'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content}, body:JSON.stringify({connected})});
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || data.error || 'خطا در اتصال به صرافی');
            applyExchange(data);
        } catch (error) {
            exchangeSwitch.checked = !!exchangeState?.connected;
            showExchangeError(error.message);
        } finally {
            exchangeBusy = false;
            exchangeLoading.hidden = true;
            exchangeSwitch.disabled = !exchangeState?.available;
        }
    }

    function showExchangeError(message) {
        const error = document.getElementById('ttl-orders-error');
        error.hidden = !message;
        error.textContent = message || '';
    }

    function applyExchange(data) {
        exchangeState = data;
        exchangeSwitch.checked = !!data.connected;
        exchangeSwitch.disabled = exchangeBusy || !data.available;
        document.getElementById('ttl-exchange-label').textContent = data.available ? 'اتصال صرافی' : 'صرافی فعال ندارید';
        exchangeIcon.classList.toggle('connected', !!data.connected && !data.error);
        const connectionLabel = data.error ? 'خطا در اتصال صرافی' : (data.connected ? 'اتصال صرافی وصل' : 'اتصال صرافی قطع');
        ordersButton.title = `سفارش‌ها · ${connectionLabel}`;
        ordersButton.setAttribute('aria-label', `نمایش سفارش‌ها، ${connectionLabel}`);
        exchangeIcon.querySelector('path').setAttribute('d', data.connected && !data.error ? 'M10 13a4 4 0 0 0 5.7 0l2.8-2.8a4 4 0 0 0-5.7-5.7L11 6.3M14 11a4 4 0 0 0-5.7 0L5.5 13.8a4 4 0 0 0 5.7 5.7l1.8-1.8' : 'M10 13a4 4 0 0 0 5.7 0l2.8-2.8a4 4 0 0 0-5.7-5.7L11 6.3M14 11a4 4 0 0 0-5.7 0L5.5 13.8a4 4 0 0 0 5.7 5.7l1.8-1.8M4 4l16 16');
        document.getElementById('ttl-exchange-balance').textContent = `موجودی: ${data.balance == null ? '—' : Number(data.balance).toLocaleString('en-US', {maximumFractionDigits:2}) + ' USDT'}`;
        document.getElementById('ttl-orders-open').classList.toggle('active', !!(data.orders?.length || data.positions?.length));
        showExchangeError(data.error);
        renderOrdersPreview();
    }

    async function refreshExchange() {
        if (exchangeBusy) return;
        try {
            const response = await fetch(@json(route('chart.exchange.show')), {headers:{Accept:'application/json'}, cache:'no-store'});
            const data = await response.json();
            if (exchangeBusy) return;
            if (!response.ok && !data.connected) throw new Error(data.message || 'خطا در دریافت اطلاعات صرافی');
            applyExchange(data);
        } catch (error) { showExchangeError(error.message); }
    }
    refreshExchange();
    document.querySelectorAll('dialog.ttl-dialog').forEach(dialog => {
        let pressedOutside = false;
        const outside = event => {
            const bounds = dialog.getBoundingClientRect();
            return event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom;
        };
        dialog.addEventListener('pointerdown', event => { pressedOutside = event.target === dialog && outside(event); });
        dialog.addEventListener('click', event => {
            if (pressedOutside && event.target === dialog && outside(event)) dialog.close();
            pressedOutside = false;
        });
    });
    const formatPrice = value => Number(value).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2, useGrouping:false});
    function entryLabel(zoneId, entry) {
        const order = simulatedOrdersByZone.get(Number(zoneId));
        const match = order?.state?.entries?.find(item => Math.abs(Number(item.price) - Number(entry.price)) < 0.00000001);
        const scaledQuantity = Number(match?.quantity) * 100;
        const quantity = match?.score_disabled ? 'غیرفعال' : (match ? (Math.floor(scaledQuantity + 2 * Number.EPSILON * Math.max(1, Math.abs(scaledQuantity))) / 100).toFixed(2) : '—');
        return `${Number(Number(entry.volume).toFixed(2))}٪ · ${quantity} · ${formatPrice(entry.price)}`;
    }

    function addNumber(parent, value, reached = false) {
        const number = document.createElement('span');
        number.className = reached ? 'ttl-number ttl-entry-reached' : 'ttl-number';
        number.textContent = value;
        parent.appendChild(number);
    }

    function addEntries(parent, entries, withVolume = false) {
        entries.forEach((entry, index) => {
            if (index) parent.append(' - ');
            addNumber(parent, formatPrice(entry.price), entry.reached);
            if (withVolume) { parent.append(' (حجم '); addNumber(parent, entry.volume * 25); parent.append('٪)'); }
        });
    }

    function renderOrdersPreview() {
        const reached = document.getElementById('ttl-orders-reached');
        const pending = document.getElementById('ttl-orders-pending');
        reached.replaceChildren();
        pending.replaceChildren();
        if (!exchangeState?.connected) {
            simulatedOrdersByZone.forEach(order => (order.state.entries || []).forEach(entry => {
                const container = entry.status === 'filled' ? reached : entry.status === 'pending' && !entry.score_disabled ? pending : null;
                if (!container) return;
                const row = document.createElement('div'); row.className = 'ttl-orders-row';
                row.textContent = `${order.symbol} · ${order.side === 'buy' ? 'خرید' : 'فروش'} · حجم ${Number(entry.quantity).toLocaleString('en-US', {maximumFractionDigits:8})} · قیمت ${formatPrice(entry.price)}`;
                container.appendChild(row);
            }));
            [reached, pending].forEach(container => { if (!container.childElementCount) container.textContent = 'موردی وجود ندارد.'; });
            return;
        }
        (exchangeState?.positions || []).forEach(position => {
            const row = document.createElement('div');
            row.className = 'ttl-orders-row';
            const side = String(position.side || position.positionSide || '').toLowerCase();
            const quantity = Math.abs(Number(position.size ?? position.positionAmt ?? position.positionSize ?? position.availableAmt ?? 0));
            const entry = position.avgPrice ?? position.entryPrice ?? position.avg_entry_price ?? '—';
            row.textContent = `${position.symbol || '—'} · ${side === 'buy' || side === 'long' || (!side && Number(position.positionAmt) > 0) ? 'خرید' : 'فروش'} · حجم ${quantity} · ورود ${entry}`;
            reached.appendChild(row);
        });
        (exchangeState?.orders || []).forEach(order => {
            const row = document.createElement('div');
            row.className = 'ttl-orders-row';
            const side = String(order.side || '').toLowerCase();
            row.textContent = `${order.symbol || '—'} · ${side === 'buy' ? 'خرید' : side === 'sell' ? 'فروش' : '—'} · حجم ${order.qty ?? order.origQty ?? order.quantity ?? '—'} · قیمت ${order.price ?? order.triggerPrice ?? '—'}`;
            pending.appendChild(row);
        });
        [reached, pending].forEach(container => { if (!container.childElementCount) container.textContent = exchangeState?.error ? 'دریافت اطلاعات ناموفق بود.' : 'موردی وجود ندارد.'; });
    }

    async function refreshSimulatedOrders() {
        const balance = document.getElementById('ttl-simulated-balance');
        const list = document.getElementById('ttl-simulated-orders');
        try {
            const response = await fetch(@json(route('chart.simulated-orders')), {headers:{Accept:'application/json'}, cache:'no-store'});
            if (!response.ok) throw new Error('load failed');
            const data = await response.json();
            simulatedOrdersByZone = new Map(data.orders.map(order => [Number(order.trend_line_id), order]));
            renderOrdersPreview();
            ordersEnabled = !!data.orders_enabled;
            ordersEnabledSwitch.checked = ordersEnabled;
            renderShapes(shapes); drawShapes();
            balance.textContent = `موجودی: ${Number(data.balance).toLocaleString('en-US', {maximumFractionDigits:2})} USDT`;
            list.replaceChildren();
            data.orders.forEach(order => {
                const row = document.createElement('div'); row.className = 'ttl-orders-row';
                const entries = order.state.entries || [];
                row.textContent = `${order.symbol} · ${order.side === 'buy' ? 'خرید' : 'فروش'} · ریسک ${order.risk_percent}٪ · ${entries.filter(entry => entry.status === 'filled').length} ورود فعال · ${entries.filter(entry => entry.status === 'pending').length} ورود در انتظار`;
                list.appendChild(row);
            });
            if (!list.childElementCount) list.textContent = 'سفارش داخلی بازیابی‌شده‌ای وجود ندارد.';
        } catch (_) {
            balance.textContent = 'دریافت حساب داخلی ناموفق بود.';
            list.replaceChildren();
        }
    }

    let simulatedSyncRunning = false;
    let simulatedSyncAt = 0;
    async function synchronizeSimulatedOrders() {
        if (simulatedSyncRunning || Date.now() - simulatedSyncAt < 10000 || !marketField.value || !timeframe || dragState || entryEditingZoneId !== null || shapeSaves.size || [...zonePendingSaves.values()].some(item => item.dirty || item.running)) return;
        simulatedSyncRunning = true;
        simulatedSyncAt = Date.now();
        try {
            const response = await fetch(@json(route('chart.simulated-orders.synchronize')), {
                method:'POST', headers:{Accept:'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
                body:JSON.stringify({symbol:marketField.value, timeframe, strategy:Number(strategyField.value)})
            });
            if (!response.ok) throw new Error('به‌روزرسانی سفارش‌های داخلی ناموفق بود.');
            const data = await response.json();
            simulatedOrdersByZone = new Map(data.orders.map(order => [Number(order.trend_line_id), order]));
            renderOrdersPreview();
            drawShapes();
            if (data.warnings?.length) status.textContent = 'برخی سفارش‌های داخلی بررسی نشدند؛ داده کندل یا محدودیت ریسک را بررسی کنید.';
            if (ordersDialog.open) refreshSimulatedOrders();
        } catch (error) { status.textContent = error.message; }
        finally { simulatedSyncRunning = false; }
    }

    strategyField.addEventListener('change', () => {
        clearSimulation(false);
        renderStrategyRules();
        updateStrategyPresentation();
        analysisRequestId++;
        linesRequestId++;
        analysisZones.clear();
        analysisCandleTime = null;
        linesLoaded = false;
        dragState = null;
        selectedShapeId = null;
        trendLineZones = [];
        trendLineExtensions = {};
        trendLineContacts = [];
        setActiveTool(null);
        renderShapes([]);
        document.getElementById('ttl-result-side').textContent = 'در حال بررسی';
        document.getElementById('ttl-compact-levels').textContent = '';
        loadTrendLines();
        refreshAnalysis();
    });

    function refreshAnalysis(periodic = false) {
        if (analysisRunning) {
            if (!periodic) {
                analysisPending = true;
                analysisRequestId++;
            }
            return analysisRunning;
        }
        if (!periodic) {
            if (!analysisDebouncePromise) {
                analysisDebouncePromise = new Promise(resolve => {
                    analysisDebounceResolve = resolve;
                });
            }
            clearTimeout(analysisDebounceTimer);
            analysisDebounceTimer = setTimeout(() => {
                const resolve = analysisDebounceResolve;
                analysisDebouncePromise = null;
                analysisDebounceResolve = null;
                analysisDebounceTimer = null;
                resolve(runAnalysis());
            }, 1000);
            return analysisDebouncePromise;
        }
        return analysisDebouncePromise || runAnalysis();
    }

    function runAnalysis() {
        document.getElementById('ttl-analysis-loading').hidden = false;
        analysisFailed = false;
        analysisRunning = (async () => {
            do {
                analysisPending = false;
                await performAnalysis();
                if (analysisPending) await new Promise(resolve => setTimeout(resolve, 1000));
            } while (analysisPending);
        })().finally(() => {
            analysisRunning = null;
            document.getElementById('ttl-analysis-loading').hidden = true;
        });
        return analysisRunning;
    }

    async function performAnalysis() {
        const id = ++analysisRequestId;
        const symbol = marketField.value, frame = timeframe, strategyNumber = strategyField.value;
        const revalidation = pendingTimeframeValidation;
        if (!symbol) return;
        const note = document.getElementById('ttl-result-note');
        const list = document.getElementById('ttl-strategy-results');
        try {
            const params = new URLSearchParams({symbol, timeframe: frame, strategy: strategyNumber});
            if (revalidation && revalidation.symbol === symbol && revalidation.frame === frame && revalidation.strategy === strategyNumber) params.set('revalidate_lines', '1');
            if (simulationPoint) {
                params.set('simulation_price', String(simulationPoint.price));
                simulationTouchedZoneIds.forEach(id => params.append('simulation_touched_zone_ids[]', String(id)));
            }
            const response = await fetch(@json(route('chart.analysis')) + '?' + params, {headers:{Accept:'application/json'}, cache:'no-store'});
            if (!response.ok) throw new Error('analysis failed');
            const result = await response.json();
            if (id !== analysisRequestId || symbol !== marketField.value || frame !== timeframe || strategyNumber !== strategyField.value) return;
            if (pendingTimeframeValidation === revalidation) pendingTimeframeValidation = null;
            const data = result.data;
            if (data.deleted_trend_line_ids?.length) {
                const deleted = new Set(data.deleted_trend_line_ids.map(Number));
                shapes = shapes.filter(shape => !deleted.has(Number(shape.id)));
            }
            analysisZones = new Map((usesGoldenZones() ? data.strategies.flatMap(strategy => strategy.zones || []) : []).map(zone => [Number(zone.id), zone]));
            if (ordersDialog.open) renderOrdersPreview();
            trendLineZones = data.strategies.flatMap(strategy => strategy.trend_line_zones || []);
            trendLineExtensions = data.strategies[0]?.trend_line_extensions || {};
            trendLineContacts = data.strategies[0]?.trend_line_contacts || [];
            analysisCandleTime = data.strategies.find(strategy => strategy.latest_candle_time != null)?.latest_candle_time ?? null;
            if (analysisZones.get(Number(selectedShapeId))?.expired) {
                const dragged = shapes.find(shape => Number(shape.id) === dragState?.id);
                if (dragged) Object.assign(dragged, dragState.initial);
                dragState = null; selectedShapeId = null;
            }
            renderShapes(shapes);
            if (!activeStrategyOptions().show_result) return;
            const labels = {buy:'خرید', sell:'فروش'};
            const signal = document.getElementById('ttl-result-side');
            const strength = data.overall.strength ?? Math.abs(data.overall.scores.buy - data.overall.scores.sell);
            signal.textContent = data.overall.signal ? `${data.overall.signal === 'buy' ? '↑' : '↓'} ` : '—';
            if (data.overall.signal) {
                const number = document.createElement('span');
                number.className = 'ttl-number';
                number.textContent = Number(strength.toFixed(2));
                signal.appendChild(number);
            }
            signal.dataset.side = data.overall.signal || '';
            signal.setAttribute('aria-label', data.overall.signal ? `${labels[data.overall.signal]} با قدرت ${strength}` : 'بدون سیگنال');
            const levels = document.getElementById('ttl-compact-levels');
            levels.replaceChildren();
            const matchingZones = Array.from(analysisZones.values()).filter(zone => data.overall.signal && !zone.expired && zone.score > 0 && zone.entries?.length);
            matchingZones.forEach(zone => {
                const row = document.createElement('div');
                row.className = 'ttl-level-row';
                const entries = document.createElement('span');
                entries.className = 'ttl-level-group';
                entries.append(`ورود ${labels[zone.direction || zone.preview_direction] || ''}: `);
                addEntries(entries, zone.entries);
                const stop = document.createElement('span');
                stop.className = 'ttl-level-group';
                stop.append('SL: ');
                if (zone.stop_loss !== null) addNumber(stop, formatPrice(zone.stop_loss)); else stop.append('—');
                const target = document.createElement('span');
                target.className = 'ttl-level-group';
                target.append('TP: ');
                if (zone.take_profit !== null) addNumber(target, formatPrice(zone.take_profit)); else target.append('—');
                row.append(entries, stop, target);
                levels.appendChild(row);
            });
            note.replaceChildren();
            if (simulationPoint) note.append(`قیمت فرضی: ${formatPrice(simulationPoint.price)} - `);
            const hasScores = data.overall.scores.buy > 0 || data.overall.scores.sell > 0 || data.strategies.some(strategy => strategy.risk?.components?.length);
            if (hasScores) [['امتیاز خرید', data.overall.scores.buy], ['امتیاز فروش', data.overall.scores.sell], ['امتیاز ریسک', data.overall.risk ?? 0], ['قدرت نهایی', Number(strength.toFixed(4))]].filter(([label, value]) => value !== 0 || label === 'قدرت نهایی').forEach(([label, value], index) => {
                if (index) note.append(' - ');
                note.append(`${label}: `); addNumber(note, value);
            });
            if (data.overall.signal) note.append(' به نفع ' + labels[data.overall.signal]);
            list.replaceChildren();
            data.strategies.forEach(strategy => {
                if (!(strategy.scores?.buy > 0 || strategy.scores?.sell > 0 || strategy.risk?.components?.length || strategy.trend_line_quality?.length || strategy.trend_line_diagnostics)) return;
                const row = document.createElement('p');
                row.append('استراتژی '); addNumber(row, strategy.number);
                row.append(`: ${labels[strategy.signal] || 'بدون سیگنال'} - امتیاز فعلی: `); addNumber(row, strategy.weight ?? 0);
                if (strategy.max_weight) { row.append(' از '); addNumber(row, strategy.max_weight); }
                if (strategy.message) row.append(' — ' + strategy.message);
                list.appendChild(row);
                const positive = document.createElement('section');
                positive.className = 'ttl-analysis-group ttl-score-positive';
                const negative = document.createElement('section');
                negative.className = 'ttl-analysis-group ttl-score-negative';
                const positiveTitle = document.createElement('h3'); positiveTitle.textContent = 'منابع امتیاز مثبت'; positive.appendChild(positiveTitle);
                const negativeTitle = document.createElement('h3'); negativeTitle.textContent = 'عوامل امتیاز منفی'; negative.appendChild(negativeTitle);
                (strategy.zones || []).filter(zone => zone.score > 0).forEach(zone => {
                    const detail = document.createElement('p');
                    const index = shapes.findIndex(shape => Number(shape.id) === Number(zone.id));
                    detail.append(`محدوده معامله ${index >= 0 ? index + 1 : zone.id} - ${labels[zone.direction] || ''}: `); addNumber(detail, zone.score);
                    if (zone.overlap_bonus) detail.append(` - ضریب هم‌پوشانی ${Number((zone.overlap_bonus * 100).toFixed(2))}٪`);
                    positive.appendChild(detail);
                });
                (strategy.trend_line_zones || []).filter(zone => zone.score > 0).forEach(zone => {
                    const detail = document.createElement('p');
                    detail.append(`سه ترند لاین - ${labels[zone.direction]}: `); addNumber(detail, zone.score);
                    if (zone.overlap_bonus) { detail.append(' - شامل امتیاز هم‌پوشانی: '); addNumber(detail, zone.overlap_bonus); }
                    positive.appendChild(detail);
                });
                (strategy.risk?.components || []).filter(component => component.score !== 0).forEach(component => {
                    const detail = document.createElement('p');
                    detail.append(`${component.label}: `); addNumber(detail, component.score);
                    if (component.ratio != null) { detail.append(' - نسبت سود به ضرر پس از کارمزد: '); addNumber(detail, Number(component.ratio.toFixed(3))); }
                    if (component.entry != null) { detail.append(' - ورود فرضی وسط محدوده: '); addNumber(detail, formatPrice(component.entry)); }
                    (component.score > 0 ? positive : negative).appendChild(detail);
                });
                if (positive.childElementCount > 1) list.appendChild(positive);
                if (negative.childElementCount > 1) list.appendChild(negative);
                const qualitySection = document.createElement('section');
                qualitySection.className = 'ttl-analysis-group';
                (strategy.trend_line_quality || []).forEach(line => {
                    const detail = document.createElement('p');
                    const index = shapes.findIndex(shape => Number(shape.id) === Number(line.id));
                    detail.append('اعتبار ترند لاین '); addNumber(detail, index >= 0 ? index + 1 : line.id);
                    detail.append(line.valid ? ' - معتبر' : ' - نامعتبر');
                    detail.append('؛ اتصال معتبر: '); addNumber(detail, line.contacts ?? 0);
                    const invalid = (line.contact_points || []).filter(point => point.valid === false && !point.ignored && point.actual_contact !== false).length;
                    const noContact = (line.contact_points || []).filter(point => point.valid === false && !point.ignored && point.actual_contact === false).length;
                    const ignored = (line.contact_points || []).filter(point => point.valid === false && point.ignored).length;
                    if (invalid) detail.append(`؛ اتصال نامعتبر: ${invalid}`);
                    if (noContact) detail.append(`؛ نامزد نامعتبر بدون برخورد واقعی: ${noContact}`);
                    if (ignored) detail.append(`؛ اتصال نادیده‌گرفته‌شده: ${ignored}`);
                    if (line.stopped_at) detail.append('؛ کل کندل از محدوده مجاز خط عبور کرده است');
                    if (line.broken) detail.append('؛ شکست خط پس از اعتبار قبلی');
                    if (!line.valid && !line.stopped_at && !invalid && (line.contacts ?? 0) < 2) detail.append('؛ دست‌کم دو اتصال معتبر لازم است');
                    qualitySection.appendChild(detail);
                });
                if (strategy.trend_line_diagnostics) {
                    const diagnostics = strategy.trend_line_diagnostics;
                    const panel = document.createElement('details');
                    panel.open = true;
                    const title = document.createElement('summary');
                    title.textContent = 'دلیل تشکیل شدن یا نشدن محدوده سه خط';
                    panel.appendChild(title);
                    const description = document.createElement('p');
                    description.textContent = `تایم‌فریم ${frame} - تعداد کندل‌های بسته در تحلیل: ${diagnostics.closed_candles}. شماره‌ها مطابق فهرست شکل‌ها هستند.`;
                    panel.appendChild(description);
                    const check = (parent, passed, text) => {
                        const row = document.createElement('p');
                        row.textContent = `${passed ? '✓' : '✕'} ${text}`;
                        row.style.color = passed ? '#86efac' : '#fca5a5';
                        parent.appendChild(row);
                    };
                    Object.entries(diagnostics.directions).forEach(([direction, data]) => {
                        const heading = document.createElement('p');
                        const states = {none: 'محدوده‌ای تشکیل نشده', active: 'محدوده معتبر است', expired: 'محدوده منقضی شده است'};
                        heading.textContent = `${direction === 'sell' ? 'خطوط صعودی / فروش' : 'خطوط نزولی / خرید'}: ${data.line_count} خط - ${states[data.zone]}`;
                        panel.appendChild(heading);
                        check(panel, data.line_count >= 3, 'حداقل سه خط هم‌جهت');
                        if (diagnostics.closed_candles < 2) {
                            check(panel, false, 'حداقل دو کندل بسته برای بررسی لازم است');
                        }
                        data.combinations.forEach((combination, combinationIndex) => {
                            const group = document.createElement('div');
                            const lineNames = combination.lines.map(line => {
                                const index = shapes.findIndex(shape => Number(shape.id) === Number(line.id));
                                return index >= 0 ? index + 1 : `شناسه ${line.id}`;
                            });
                            const groupTitle = document.createElement('p');
                            groupTitle.textContent = `ترکیب ${combinationIndex + 1}: خطوط اول، دوم، سوم = ${lineNames.join('، ')}`;
                            group.appendChild(groupTitle);
                            combination.lines.forEach((line, index) => {
                                check(group, line.contacts >= 2, `خط ${lineNames[index]}: حداقل دو ناحیه تماس مجزا (فعلی: ${line.contacts})`);
                                check(group, !line.has_invalid_contacts && !line.stopped_at, `خط ${lineNames[index]}: بدون اتصال نامعتبر و کندل عبوری`);
                                if (!line.started) check(group, false, `خط ${lineNames[index]}: زمان شروع باید پیش از کندل قبلی باشد`);
                            });
                            check(group, combination.slope_order, 'ترتیب افزایش شیب خطوط اول تا سوم');
                            check(group, combination.start_order, 'ترتیب شروع خطوط اول، دوم و سوم');
                            check(group, combination.price_order, 'ترتیب موقعیت خطوط در کندل قبلی');
                            check(group, combination.second_intersection, 'تقاطع امتداد خط دوم در بخش ۱۰٪ تا ۹۰٪ خط اول');
                            check(group, combination.third_intersection, 'تقاطع امتداد خط سوم در بخش ۱۰٪ تا ۹۰٪ خط دوم');
                            panel.appendChild(group);
                        });
                        if (data.truncated) {
                            const notice = document.createElement('p');
                            notice.textContent = 'برای جلوگیری از طولانی شدن، فقط ۴۰ ترکیب اول نمایش داده شده‌اند.';
                            panel.appendChild(notice);
                        }
                    });
                    qualitySection.appendChild(panel);
                }
                if (qualitySection.childElementCount) list.appendChild(qualitySection);
                (strategy.zones || []).forEach(zone => {
                    if (!zone.score) return;
                    const detail = document.createElement('p');
                    const state = zone.stopped ? 'منقضی: برخورد به حد ضرر' : (zone.expired ? 'منقضی: امتیاز صفر' : (zone.direction ? labels[zone.direction] : `${labels[zone.preview_direction] || ''}؛ پیش از ورود کندل`));
                    detail.append(`${state} - امتیاز: `); addNumber(detail, zone.score);
                    if (zone.stop_loss !== null) { detail.append(' - حد ضرر: '); addNumber(detail, formatPrice(zone.stop_loss)); }
                    if (zone.take_profit !== null) { detail.append(' - حد سود: '); addNumber(detail, formatPrice(zone.take_profit)); }
                    if (zone.overlap_bonus) { detail.append(' - ضریب هم‌پوشانی: '); addNumber(detail, Number((zone.overlap_bonus * 100).toFixed(2))); detail.append('٪'); }
                    list.appendChild(detail);
                    if (zone.entries?.length && !zone.expired) {
                        const entries = document.createElement('p');
                        entries.append('پله‌های ورود: ');
                        addEntries(entries, zone.entries, true);
                        list.appendChild(entries);
                    }
                });
            });
        } catch (_) {
            if (id !== analysisRequestId) return;
            analysisFailed = true;
            analysisZones.clear();
            analysisCandleTime = null;
            renderShapes(shapes);
            document.getElementById('ttl-result-side').textContent = '—';
            document.getElementById('ttl-result-side').dataset.side = '';
            document.getElementById('ttl-compact-levels').textContent = 'تحلیل در دسترس نیست';
            note.textContent = 'دریافت نتیجه تحلیل ممکن نشد.';
            list.textContent = '';
        }
    }

    function timeframeDuration() {
        const match = /^(\d+)([mhdw])$/.exec(timeframe);
        return match ? Number(match[1]) * {m:60, h:3600, d:86400, w:604800}[match[2]] : 60;
    }

    function chartTimeline(candles) {
        return window.candleTimeline(candles, timeframe);
    }

    function setActiveTool(tool) {
        if (entryEditingZoneId !== null && tool) return;
        activeTool = tool;
        pendingAnchor = null;
        hoverAnchor = null;
        selectedShapeId = null;
        candidateShapeIds.clear();
        drawButton.classList.toggle('active', tool === 'trendline');
        dashedLineButton.classList.toggle('active', tool === 'dashed_line');
        zoneButton.classList.toggle('active', tool === 'trade_zone');
        drawButton.setAttribute('aria-pressed', tool === 'trendline' ? 'true' : 'false');
        dashedLineButton.setAttribute('aria-pressed', tool === 'dashed_line' ? 'true' : 'false');
        zoneButton.setAttribute('aria-pressed', tool === 'trade_zone' ? 'true' : 'false');
        syncCanvasInput();
        status.textContent = tool && tool !== 'dashed_line' ? 'دو نقطه روی نمودار انتخاب کنید.' : '';
        drawShapes();
    }

    document.addEventListener('contextmenu', event => event.preventDefault(), true);
    wrapper.addEventListener('contextmenu', event => {
        event.preventDefault();
        if (entryEditingZoneId !== null) return;
        if (activeTool) {
            setActiveTool(null);
            return;
        }
        if (event.target !== canvas && !el.contains(event.target)) return;
        const point = valueAtPointer(event);
        const shape = point && shapes.filter(item => item.shape_type === 'trade_zone' && pointInsideShape(item, point)).at(-1);
        if (shape) openZoneDialog(shape);
    }, true);
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && entryEditingZoneId !== null) {
            event.preventDefault();
            exitEntryEditing();
            return;
        }
        if (event.key !== 'Escape' || !activeTool || document.querySelector('dialog[open]')) return;
        event.preventDefault();
        setActiveTool(null);
    });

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
        const { startTime, startPrice } = anchors;
        const endTime = shape.shape_type === 'trade_zone' && shape.auto_extend ? Math.max(anchors.endTime, candleTimes[candleTimes.length - 1]) : shape.shape_type === 'trendline' ? Math.max(anchors.endTime, Number(trendLineExtensions[shape.id] || 0)) : anchors.endTime;
        const endPrice = shape.shape_type === 'trendline' ? priceOnTrendLine(anchors, endTime) : anchors.endPrice;
        if (!Number.isFinite(startTime) || !Number.isFinite(endTime)) return null;
        if (startTime >= endTime) return null;
        const start = pointAt(startTime, startPrice);
        const end = pointAt(endTime, endPrice);
        return start && end ? { start, end } : null;
    }

    function pointFor(shape, end) {
        const anchor = end
            ? { time: shape.shape_type === 'trade_zone' && shape.auto_extend && candleTimes.length ? Math.max(Number(shape.end_time), candleTimes[candleTimes.length - 1]) : Number(shape.end_time), price: Number(shape.end_price) }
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

    function zoneColor(zone) {
        if (zone?.expired) return '#cbd5e1';
        if ((zone?.direction || zone?.preview_direction) === 'buy') return '#22c55e';
        if ((zone?.direction || zone?.preview_direction) === 'sell') return '#ef4444';
        return '#94a3b8';
    }

    function zoneLevelDefinitions(shape) {
        const zone = analysisZones.get(Number(shape.id));
        const direction = zone?.direction || zone?.preview_direction;
        if (!usesGoldenZones() || !direction || zone?.expired) return [];
        const lower = Math.min(Number(shape.start_price), Number(shape.end_price));
        const upper = Math.max(Number(shape.start_price), Number(shape.end_price));
        return [
            {key:'stop_loss_price', label:'SL', color:'#f87171', price:shape.stop_loss_price ?? zone?.stop_loss ?? (direction === 'buy' ? Math.max(0.00000001, lower - (upper - lower)) : upper + (upper - lower))},
            {key:'take_profit_price', label:'TP', color:'#38bdf8', price:shape.take_profit_price ?? zone?.take_profit ?? (direction === 'buy' ? upper + (upper - lower) : Math.max(0.00000001, lower - (upper - lower)))}
        ];
    }

    function levelHandles(shape, geometry) {
        const x = (geometry.start.x + geometry.end.x) / 2;
        return zoneLevelDefinitions(shape).map(level => ({...level, x, y:series.priceToCoordinate(Number(level.price))})).filter(level => level.y !== null);
    }

    function renderSelectedHandles() {
        const layer = document.getElementById('ttl-handle-layer');
        if (entryEditingZoneId !== null && entryPointer) return;
        layer.replaceChildren();
        if (entryEditingZoneId !== null) {
            const shape = shapes.find(item => Number(item.id) === entryEditingZoneId);
            const geometry = shape && shapeGeometry(shape);
            if (!shape || !geometry) return;
            const bounds = canvas.getBoundingClientRect(), layerBounds = layer.getBoundingClientRect();
            zoneDraft(shape).entries.forEach((entry, index) => {
                const y = series.priceToCoordinate(Number(entry.price));
                if (!Number.isFinite(y)) return;
                const line = document.createElement('div');
                line.style.cssText = `position:absolute;left:${Math.min(geometry.start.x, geometry.end.x) + bounds.left - layerBounds.left}px;top:${y + bounds.top - layerBounds.top}px;width:${Math.abs(geometry.end.x - geometry.start.x)}px;border-top:2px dashed #fbbf24;pointer-events:none`;
                layer.appendChild(line);
                const handle = document.createElement('button'); handle.type = 'button'; handle.className = 'ttl-entry-drag';
                handle.style.left = `${(geometry.start.x + geometry.end.x) / 2 + bounds.left - layerBounds.left}px`;
                handle.style.top = `${y + bounds.top - layerBounds.top}px`;
                handle.textContent = entryLabel(shape.id, entry);
                handle.addEventListener('pointerdown', event => {
                    event.preventDefault(); event.stopPropagation();
                    handle.setPointerCapture(event.pointerId);
                    entryPointer = {id:event.pointerId, index, handle, line, offset:bounds.top - layerBounds.top};
                });
                layer.appendChild(handle);
            });
            const done = document.createElement('button'); done.type = 'button'; done.className = 'ttl-dialog-close ttl-entry-done'; done.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12.5 9 18.5 21 5.5"/></svg>';
            done.title = 'پایان ویرایش ورودها'; done.setAttribute('aria-label', 'پایان ویرایش ورودها');
            done.style.left = `${Math.min(chart.timeScale().width() - 4, Math.max(geometry.start.x, geometry.end.x) - 4) + bounds.left - layerBounds.left}px`;
            done.style.top = `${Math.max(4, Math.min(geometry.start.y, geometry.end.y) + 4) + bounds.top - layerBounds.top}px`;
            done.addEventListener('click', exitEntryEditing);
            layer.appendChild(done);
            return;
        }
        const index = shapes.findIndex(item => Number(item.id) === Number(selectedShapeId));
        if (index < 0 || activeTool || shapeDeletes.has(Number(selectedShapeId))) return;
        const shape = shapes[index];
        if (usesGoldenZones() && shape.shape_type === 'trade_zone' && (!analysisZones.has(Number(shape.id)) || analysisZones.get(Number(shape.id)).expired)) return;
        const start = pointFor(shape, false), end = pointFor(shape, true), geometry = shapeGeometry(shape);
        if (!start || !end || !geometry) return;
        const color = shape.shape_type === 'trade_zone' ? zoneColor(analysisZones.get(Number(shape.id))) : lineColors[index % lineColors.length];
        const handles = [{...start, mode:'start', color}, {...end, mode:'end', color}];
        if (shape.shape_type === 'trade_zone') {
            handles.push(
                {x:start.x, y:end.y, mode:'start-time-end-price', color},
                {x:end.x, y:start.y, mode:'end-time-start-price', color},
                {x:(start.x + end.x) / 2, y:start.y, mode:'start-price', color},
                {x:(start.x + end.x) / 2, y:end.y, mode:'end-price', color},
                {x:start.x, y:(start.y + end.y) / 2, mode:'start-time', color},
                {x:end.x, y:(start.y + end.y) / 2, mode:'end-time', color},
                ...levelHandles(shape, geometry).map(level => ({...level, mode:level.key}))
            );
        }
        const chartBounds = canvas.getBoundingClientRect(), panelBounds = layer.getBoundingClientRect();
        handles.forEach(handle => {
            if (handle.x < 0 || handle.x > chart.timeScale().width() || handle.y < 0 || handle.y > el.clientHeight - chart.timeScale().height()) return;
            const button = document.createElement('button');
            button.type = 'button'; button.className = 'ttl-shape-handle';
            button.setAttribute('aria-label', handle.label ? `تغییر ${handle.label}` : 'تغییر شکل انتخاب‌شده');
            button.style.left = `${chartBounds.left - panelBounds.left + handle.x}px`;
            button.style.top = `${chartBounds.top - panelBounds.top + handle.y}px`;
            button.style.setProperty('--handle-color', handle.color);
            button.addEventListener('pointerdown', event => { event.stopPropagation(); handleCanvasPointerDown(event, handle.mode); });
            layer.appendChild(button);
        });
    }
    function exitEntryEditing() {
        const shape = shapes.find(item => Number(item.id) === entryEditingZoneId);
        const invalid = shape && !zoneDraftValid(shape, false);
        entryEditingZoneId = null;
        entryPointer = null;
        selectedShapeId = null;
        syncCanvasInput();
        drawShapes();
        if (invalid) { status.textContent = 'مقادیر ورود را در تنظیمات محدوده اصلاح کنید.'; openZoneDialog(shape); }
    }
    window.addEventListener('pointermove', event => {
        if (!entryPointer || entryPointer.id !== event.pointerId || entryEditingZoneId === null) return;
        const shape = shapes.find(item => Number(item.id) === entryEditingZoneId);
        if (!shape) return;
        const rect = canvas.getBoundingClientRect();
        const price = series.coordinateToPrice(event.clientY - rect.top);
        if (!Number.isFinite(price)) return;
        const lower = Math.min(Number(shape.start_price), Number(shape.end_price));
        const upper = Math.max(Number(shape.start_price), Number(shape.end_price));
        zoneDraft(shape).autoEntries = false;
        zoneDraft(shape).entries[entryPointer.index].price = Math.min(upper, Math.max(lower, price));
        const y = series.priceToCoordinate(zoneDraft(shape).entries[entryPointer.index].price);
        entryPointer.handle.style.top = `${y + entryPointer.offset}px`;
        entryPointer.line.style.top = `${y + entryPointer.offset}px`;
        const entry = zoneDraft(shape).entries[entryPointer.index];
        entryPointer.handle.textContent = entryLabel(shape.id, entry);
        event.preventDefault();
    }, {passive:false});
    ['pointerup', 'pointercancel'].forEach(type => window.addEventListener(type, event => { if (entryPointer?.id === event.pointerId) { entryPointer = null; const shape = shapes.find(item => Number(item.id) === entryEditingZoneId); if (shape) scheduleZoneSave(shape); drawShapes(); } }));

    function drawShapes() {
        if (!ctx) return;
        renderSelectedHandles();
        if (simulationPoint && !simulationDrag) {
            const x = coordinateForTime(simulationPoint.time), y = series.priceToCoordinate(simulationPoint.price);
            simulationMarker.hidden = !Number.isFinite(x) || !Number.isFinite(y) || x < 0 || x > chart.timeScale().width() || y < 0 || y > el.clientHeight - chart.timeScale().height();
            if (!simulationMarker.hidden) { simulationMarker.style.left = `${x}px`; simulationMarker.style.top = `${y}px`; }
        }
        linesList.querySelectorAll('.ttl-line-item').forEach(item => {
            const id = Number(item.dataset.shapeId);
            item.classList.toggle('is-selected', selectedShapeId !== null && id === Number(selectedShapeId));
            item.classList.toggle('is-candidate', candidateShapeIds.has(id) || (selectedShapeId !== null && id === Number(selectedShapeId)));
        });
        const ratio = window.devicePixelRatio || 1;
        const plotWidth = chart.timeScale().width();
        const priceWidth = Math.max(0, el.clientWidth - plotWidth);
        const timeHeight = chart.timeScale().height();
        canvas.style.clipPath = `inset(0 ${priceWidth}px ${timeHeight}px 0)`;
        document.querySelector('.ttl-page').style.setProperty('--ttl-price-width', `${priceWidth}px`);
        document.querySelector('.ttl-page').style.setProperty('--ttl-time-height', `${timeHeight}px`);
        updateCountdown();
        ctx.save(); ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);

        function trendLineZonePath(zone) {
            const start = Number(zone.start_time), end = Number(zone.end_time);
            const points = [pointAt(start, zone.upper_start), pointAt(end, zone.upper_end), pointAt(end, zone.lower_end), pointAt(start, zone.lower_start)];
            if (points.some(point => !point)) return false;
            ctx.beginPath(); ctx.moveTo(points[0].x, points[0].y);
            points.slice(1).forEach(point => ctx.lineTo(point.x, point.y));
            ctx.closePath();
            return true;
        }
        trendLineZones.forEach(zone => {
            if (!trendLineZonePath(zone)) return;
            ctx.fillStyle = zone.expired ? 'rgba(203, 213, 225, 0.12)' : zone.direction === 'buy' ? 'rgba(34, 197, 94, 0.22)' : 'rgba(239, 68, 68, 0.22)'; ctx.fill();
            if (zone.expired) {
                ctx.save();
                ctx.clip();
                ctx.strokeStyle = 'rgba(203, 213, 225, 0.16)';
                ctx.lineWidth = 1;
                const height = el.clientHeight - timeHeight;
                for (let offset = -height; offset < plotWidth; offset += 12) {
                    ctx.beginPath(); ctx.moveTo(offset, height); ctx.lineTo(offset + height, 0); ctx.stroke();
                }
                ctx.restore();
            }
        });
        const smallerTrendZone = trendLineZones.find(zone => zone.overlap_bonus > 0);
        const otherTrendZone = smallerTrendZone && trendLineZones.find(zone => zone.direction !== smallerTrendZone.direction);
        if (smallerTrendZone && otherTrendZone) {
            ctx.save();
            if (trendLineZonePath(otherTrendZone)) {
                ctx.clip();
                if (trendLineZonePath(smallerTrendZone)) {
                    ctx.fillStyle = smallerTrendZone.direction === 'buy' ? 'rgba(34, 197, 94, 0.45)' : 'rgba(239, 68, 68, 0.45)';
                    ctx.fill();
                }
            }
            ctx.restore();
        }

        analysisZones.forEach(zone => {
            const bounds = lockedZoneBounds(zone);
            if (!bounds) return;
            const left = coordinateForTime(bounds.start), right = coordinateForTime(bounds.end);
            const top = series.priceToCoordinate(bounds.high), bottom = series.priceToCoordinate(bounds.low);
            if (![left, right, top, bottom].every(Number.isFinite)) return;
            ctx.save();
            ctx.beginPath(); ctx.rect(left, top, right - left, bottom - top); ctx.clip();
            ctx.fillStyle = 'rgba(203, 213, 225, .06)'; ctx.fillRect(left, top, right - left, bottom - top);
            ctx.strokeStyle = 'rgba(203, 213, 225, .32)'; ctx.lineWidth = 1;
            const visibleLeft = Math.max(0, left), visibleRight = Math.min(plotWidth, right);
            const visibleTop = Math.max(0, top), visibleBottom = Math.min(el.clientHeight - timeHeight, bottom);
            for (let offset = visibleLeft - (visibleBottom - visibleTop); offset < visibleRight; offset += 10) {
                ctx.beginPath(); ctx.moveTo(offset, visibleBottom); ctx.lineTo(offset + visibleBottom - visibleTop, visibleTop); ctx.stroke();
            }
            ctx.restore();
        });

        shapes.forEach((shape, index) => {
            const geometry = shapeGeometry(shape);
            if (!geometry) return;
            const { start, end } = geometry;
            const color = lineColors[index % lineColors.length];
            if (shape.shape_type === 'trade_zone') {
                const left = Math.min(start.x, end.x), top = Math.min(start.y, end.y);
                const width = Math.abs(end.x - start.x), height = Math.abs(end.y - start.y);
                const zone = analysisZones.get(Number(shape.id));
                const zoneStroke = zoneColor(zone);
                const fill = zone?.expired ? '203, 213, 225' : (zone?.direction || zone?.preview_direction) === 'buy' ? '34, 197, 94' : (zone?.direction || zone?.preview_direction) === 'sell' ? '239, 68, 68' : '148, 163, 184';
                ctx.fillStyle = `rgba(${fill}, ${shape.id === selectedShapeId ? 0.22 : 0.14})`;
                ctx.strokeStyle = zoneStroke; ctx.lineWidth = shape.id === selectedShapeId ? 3 : 2.5;
                ctx.fillRect(left, top, width, height);
                if (shape.id === selectedShapeId) ctx.strokeRect(left, top, width, height);
                if (shape.id === selectedShapeId) {
                    const firstAnchor = pointFor(shape, false), secondAnchor = pointFor(shape, true);
                    if (firstAnchor && secondAnchor) {
                        drawAnchor(firstAnchor, zoneStroke, 5); drawAnchor(secondAnchor, zoneStroke, 5);
                        drawAnchor({ x: firstAnchor.x, y: secondAnchor.y }, zoneStroke, 5);
                        drawAnchor({ x: secondAnchor.x, y: firstAnchor.y }, zoneStroke, 5);
                        drawAnchor({ x: (firstAnchor.x + secondAnchor.x) / 2, y: firstAnchor.y }, zoneStroke, 5);
                        drawAnchor({ x: (firstAnchor.x + secondAnchor.x) / 2, y: secondAnchor.y }, zoneStroke, 5);
                        drawAnchor({ x: firstAnchor.x, y: (firstAnchor.y + secondAnchor.y) / 2 }, zoneStroke, 5);
                        drawAnchor({ x: secondAnchor.x, y: (firstAnchor.y + secondAnchor.y) / 2 }, zoneStroke, 5);
                    }
                }
                levelHandles(shape, geometry).forEach(level => {
                    ctx.beginPath(); ctx.moveTo(left, level.y); ctx.lineTo(left + width, level.y);
                    ctx.setLineDash([6, 4]); ctx.strokeStyle = level.color; ctx.lineWidth = 2; ctx.stroke(); ctx.setLineDash([]);
                    if (shape.id === selectedShapeId) {
                        drawAnchor(level, level.color, 6);
                        ctx.font = 'bold 12px sans-serif'; ctx.fillStyle = level.color;
                        ctx.fillText(level.label, level.x + 9, level.y - 4);
                    }
                });
            } else {
                ctx.beginPath(); ctx.moveTo(start.x, start.y); ctx.lineTo(end.x, end.y);
                ctx.strokeStyle = color; ctx.lineWidth = shape.id === selectedShapeId ? 4 : 3;
                if (shape.shape_type === 'dashed_line') ctx.setLineDash([8, 6]);
                ctx.stroke(); ctx.setLineDash([]);
                if (shape.id === selectedShapeId) {
                    const firstAnchor = pointFor(shape, false), secondAnchor = pointFor(shape, true);
                    if (firstAnchor) drawAnchor(firstAnchor, color, 6);
                    if (secondAnchor) drawAnchor(secondAnchor, color, 6);
                }
            }
        });

        analysisZones.forEach(zone => {
            if (!ordersEnabled || zone.expired || Number(zone.id) === entryEditingZoneId) return;
            const shape = shapes.find(item => Number(item.id) === Number(zone.id));
            const geometry = shape && shapeGeometry(shape);
            if (!geometry) return;
            const draft = zoneDrafts.get(Number(zone.id));
            const entries = draft?.entries || zoneGeometryEntries.get(Number(zone.id)) || (zone.entries?.length ? zone.entries.map(entry => ({...entry, volume:Number(entry.volume) * 25})) : [{price:(Number(shape.start_price) + Number(shape.end_price)) / 2, volume:100}]);
            entries.forEach(entry => {
                const y = series.priceToCoordinate(entry.price);
                if (!Number.isFinite(y)) return;
                const left = Math.min(geometry.start.x, geometry.end.x), right = Math.max(geometry.start.x, geometry.end.x);
                const top = Math.min(geometry.start.y, geometry.end.y), bottom = Math.max(geometry.start.y, geometry.end.y);
                const text = entryLabel(zone.id, entry);
                ctx.save(); ctx.font = 'bold 12px sans-serif'; ctx.textBaseline = 'middle'; ctx.textAlign = 'center';
                const center = (left + right) / 2, labelWidth = Math.min(right - left, ctx.measureText(text).width + 16);
                const labelY = Math.max(top + 9, Math.min(bottom - 9, y));
                ctx.strokeStyle = '#fbbf24'; ctx.setLineDash([4, 3]); ctx.lineWidth = 1.5;
                ctx.beginPath(); ctx.moveTo(left, y); ctx.lineTo(center - labelWidth / 2, y); ctx.moveTo(center + labelWidth / 2, y); ctx.lineTo(right, y); ctx.stroke(); ctx.setLineDash([]);
                ctx.beginPath(); ctx.rect(left, top, right - left, bottom - top); ctx.clip();
                ctx.fillStyle = '#0f172a'; ctx.fillRect(center - labelWidth / 2, labelY - 9, labelWidth, 18);
                ctx.fillStyle = '#fff'; ctx.fillText(text, center, labelY, Math.max(0, labelWidth - 8));
                ctx.restore();
            });
        });

        const contactGroups = [];
        trendLineContacts.forEach(contact => {
            const point = pointAt(Number(contact.time), Number(contact.price));
            if (!point) return;
            const group = contactGroups.find(item => item.time === Number(contact.time) && Math.abs(item.point.y - point.y) < 5 && !item.contacts.some(existing => Number(existing.id) === Number(contact.id)));
            if (group) group.contacts.push(contact);
            else contactGroups.push({point, time: Number(contact.time), contacts: [contact]});
        });
        contactHitTargets = [];
        const loadingLayer = document.getElementById('ttl-contact-loading-layer');
        loadingLayer.replaceChildren();
        const canvasBounds = canvas.getBoundingClientRect(), loadingBounds = loadingLayer.getBoundingClientRect();
        contactGroups.forEach(group => {
            const radius = 6 + (group.contacts.length - 1) * 4;
            if (group.contacts.some(contact => contact.valid !== false)) {
                ctx.beginPath(); ctx.arc(group.point.x, group.point.y, radius, 0, Math.PI * 2);
                ctx.fillStyle = 'rgba(56, 189, 248, 0.22)'; ctx.fill();
            }
            group.contacts.forEach((contact, index) => {
                if (contact.valid !== false) return;
                ctx.save();
                ctx.beginPath(); ctx.arc(group.point.x, group.point.y, 6 + index * 4, 0, Math.PI * 2);
                ctx.fillStyle = contact.ignored ? 'rgba(125, 211, 252, 0.42)' : 'rgba(255, 24, 42, 0.62)';
                ctx.shadowColor = contact.ignored ? '#7dd3fc' : '#ff102d'; ctx.shadowBlur = 12; ctx.fill();
                ctx.restore();
            });
            group.contacts.forEach((contact, index) => {
                const ringRadius = 6 + index * 4;
                ctx.save();
                ctx.beginPath(); ctx.arc(group.point.x, group.point.y, 6 + index * 4, 0, Math.PI * 2);
                ctx.strokeStyle = contact.valid === false ? (contact.ignored ? '#a5e9ff' : '#ff253d') : 'rgba(56, 189, 248, 0.85)';
                if (contact.valid === false) { ctx.shadowColor = ctx.strokeStyle; ctx.shadowBlur = 8; }
                ctx.lineWidth = 1.5; ctx.stroke(); ctx.restore();
                if (contact.valid === false) {
                    contactHitTargets.push({point: group.point, radius: ringRadius, contact});
                    if (pendingContactChanges.has(contactKey(contact))) {
                        const indicator = document.createElement('span');
                        indicator.className = 'ttl-contact-loading'; indicator.setAttribute('role', 'status'); indicator.setAttribute('aria-label', 'در حال تغییر وضعیت اتصال');
                        indicator.style.left = `${canvasBounds.left - loadingBounds.left + group.point.x}px`;
                        indicator.style.top = `${canvasBounds.top - loadingBounds.top + group.point.y}px`;
                        indicator.style.width = `${ringRadius * 2 + 4}px`; indicator.style.height = indicator.style.width;
                        const spinner = document.createElement('span'); spinner.className = 'ttl-spinner'; indicator.appendChild(spinner);
                        loadingLayer.appendChild(indicator);
                    }
                }
            });
        });

        const activeZones = shapes.filter(shape => {
            const zone = analysisZones.get(Number(shape.id));
            return shape.shape_type === 'trade_zone' && zone?.direction && zone.levels_ready && !zone.expired;
        });
        activeZones.forEach((shape, index) => {
            const first = shapeGeometry(shape), firstZone = analysisZones.get(Number(shape.id));
            if (!first) return;
            activeZones.slice(index + 1).forEach(other => {
                const second = shapeGeometry(other), secondZone = analysisZones.get(Number(other.id));
                if (!second) return;
                const left = Math.max(Math.min(first.start.x, first.end.x), Math.min(second.start.x, second.end.x));
                const right = Math.min(Math.max(first.start.x, first.end.x), Math.max(second.start.x, second.end.x));
                const top = Math.max(Math.min(first.start.y, first.end.y), Math.min(second.start.y, second.end.y));
                const bottom = Math.min(Math.max(first.start.y, first.end.y), Math.max(second.start.y, second.end.y));
                if (right <= left || bottom <= top) return;
                if (firstZone.direction === secondZone.direction) {
                    ctx.fillStyle = firstZone.direction === 'buy' ? 'rgba(34, 197, 94, 0.25)' : 'rgba(239, 68, 68, 0.25)';
                } else {
                    const firstHeight = Math.abs(Number(shape.start_price) - Number(shape.end_price));
                    const secondHeight = Math.abs(Number(other.start_price) - Number(other.end_price));
                    const direction = firstHeight <= secondHeight ? firstZone.direction : secondZone.direction;
                    ctx.fillStyle = direction === 'buy' ? 'rgba(134, 239, 172, 0.55)' : 'rgba(252, 165, 165, 0.55)';
                }
                ctx.fillRect(left, top, right - left, bottom - top);
            });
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
        candidateShapeIds = new Set([...candidateShapeIds].filter(id => shapes.some(shape => Number(shape.id) === id)));
        if (!shapes.some(shape => Number(shape.id) === Number(selectedShapeId))) selectedShapeId = null;
        linesList.replaceChildren();
        shapes.forEach((shape, index) => {
            const zone = shape.shape_type === 'trade_zone' ? analysisZones.get(Number(shape.id)) : null;
            const color = shape.shape_type === 'trade_zone' ? zoneColor(analysisZones.get(Number(shape.id))) : lineColors[index % lineColors.length];
            const item = document.createElement('div'); item.className = 'ttl-line-item';
            item.dataset.shapeId = shape.id;
            const mark = document.createElement('span'); mark.className = 'ttl-line-color'; mark.style.backgroundColor = color;
            if (shape.shape_type === 'trade_zone') mark.dataset.zoneId = shape.id;
            if (shapeSaves.has(Number(shape.id)) || (usesGoldenZones() && shape.shape_type === 'trade_zone' && !zone && !analysisFailed)) {
                mark.className = 'ttl-spinner';
                mark.style.backgroundColor = 'transparent';
                mark.title = shapeSaves.has(Number(shape.id)) ? 'در حال ذخیره تغییرات' : 'در انتظار تحلیل محدوده';
            }
            if (usesGoldenZones() && shape.shape_type === 'trade_zone' && !zone && analysisFailed) mark.title = 'تحلیل محدوده در دسترس نیست';
            const label = document.createElement('span'); label.textContent = (shape.shape_type === 'trade_zone' ? 'محدودهٔ معامله ' : shape.shape_type === 'dashed_line' ? 'خط‌چین ' : 'ترندلاین ') + (index + 1);
            const select = document.createElement('button'); select.type = 'button'; select.className = 'ttl-line-select';
            select.append(mark, label);
            item.addEventListener('click', () => {
                if (usesGoldenZones() && shape.shape_type === 'trade_zone' && (!zone || zone.expired)) return;
                const candidates = new Set(candidateShapeIds);
                setActiveTool(null);
                candidateShapeIds = candidates;
                candidateShapeIds.add(Number(shape.id));
                selectedShapeId = Number(shape.id);
                if (usesGoldenZones() && shape.shape_type === 'trade_zone') status.textContent = 'دستگیره‌های SL و TP را برای تعیین سطح بکشید.';
                syncCanvasInput(); drawShapes();
            });
            const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'ttl-line-remove';
            if (usesGoldenZones() && shape.shape_type === 'trade_zone' && (!zone || (zone.expired && (analysisCandleTime === null || analysisCandleTime < zone.deletable_at)))) {
                remove.disabled = true;
                remove.title = 'حذف محدوده پس از گذشت عرض زمانی آن از زمان انقضا ممکن است';
            }
            remove.setAttribute('aria-label', 'حذف ' + label.textContent); if (!remove.disabled) remove.title = 'حذف ' + label.textContent;
            remove.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/></svg>';
            if (shapeDeletes.has(Number(shape.id))) {
                remove.disabled = true;
                remove.innerHTML = '<span class="ttl-spinner" role="status" aria-label="در حال حذف"></span>';
            }
            remove.addEventListener('click', async function (event) {
                event.stopPropagation();
                const strategy = strategyField.value, symbol = marketField.value, id = Number(shape.id);
                if (shapeDeletes.has(id)) return;
                shapeDeletes.add(id);
                const pending = shapeSaves.get(id);
                if (pending) { clearTimeout(pending.timer); pending.cancelled = true; }
                const pendingZone = zonePendingSaves.get(id);
                if (pendingZone) { clearTimeout(pendingZone.timer); pendingZone.payload = null; }
                linesRequestId++;
                renderShapes(shapes);
                try {
                    if (pending?.running) await pending.running;
                    if (pendingZone?.running) await pendingZone.running;
                    const url = deleteUrlTemplate.replace('__ID__', encodeURIComponent(String(shape.id))) + '?' + new URLSearchParams({timeframe, strategy});
                    let response = await fetch(url, {
                        method: 'DELETE', headers: { 'Accept':'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) }
                    });
                    if (response.status === 409) {
                        const result = await response.json().catch(() => ({}));
                        if (result.confirmation_required) {
                            if (!window.confirm('با حذف محدوده، حجم فعال با قیمت بازار بسته می‌شود. ادامه می‌دهید؟')) throw new Error('حذف لغو شد.');
                            response = await fetch(url + '&close_position=1', {method:'DELETE', headers:{'Accept':'application/json', 'X-CSRF-TOKEN': @json(csrf_token())}});
                        }
                    }
                    if (!response.ok) throw new Error('delete failed');
                    shapeSaves.delete(id);
                    zonePendingSaves.delete(id);
                    zoneDrafts.delete(id);
                    savedZoneSettings.delete(id);
                    if (strategy !== strategyField.value || symbol !== marketField.value) return;
                    renderShapes(shapes.filter(item => Number(item.id) !== Number(shape.id)));
                    if (shape.shape_type !== 'dashed_line') refreshAnalysis();
                } catch (_) {
                    shapeSaves.delete(id);
                    if (strategy === strategyField.value && symbol === marketField.value) {
                        status.textContent = 'حذف شکل انجام نشد.';
                        await loadTrendLines(true);
                    }
                } finally {
                    shapeDeletes.delete(id);
                    if (strategy === strategyField.value && symbol === marketField.value) renderShapes(shapes);
                }
            });
            item.append(select);
            if (shape.shape_type === 'trade_zone') {
                const extend = document.createElement('button');
                extend.type = 'button'; extend.className = 'ttl-line-select';
                extend.disabled = usesGoldenZones() && (!zone || zone.expired);
                extend.textContent = shape.auto_extend ? 'پایان خودکار' : 'پایان دستی';
                extend.title = 'تغییر حالت پایان محدوده';
                extend.addEventListener('click', event => {
                    event.stopPropagation();
                    if (shapeDeletes.has(Number(shape.id))) return;
                    if (shape.auto_extend && candleTimes.length) shape.end_time = Math.max(Number(shape.end_time), candleTimes[candleTimes.length - 1]);
                    shape.auto_extend = !shape.auto_extend;
                    scheduleShapeSave(shape);
                });
                item.appendChild(extend);
                const settings = document.createElement('button');
                settings.type = 'button'; settings.className = 'ttl-line-remove';
                settings.disabled = !zoneCanBeConfigured(shape);
                settings.textContent = '⚙'; settings.title = 'تنظیمات محدوده';
                settings.setAttribute('aria-label', 'تنظیمات ' + label.textContent);
                settings.addEventListener('click', event => { event.stopPropagation(); openZoneDialog(shape); });
                if (ordersEnabled) item.appendChild(settings);
            }
            item.append(remove); linesList.appendChild(item);
        });
        syncCanvasInput(); drawShapes();
    }

    async function loadTrendLines(silent = false) {
        const id = ++linesRequestId, symbol = marketField.value, strategy = strategyField.value, frame = timeframe;
        if (!symbol) return;
        try {
            const response = await fetch(@json(route('chart.lines.index')) + '?' + new URLSearchParams({symbol, strategy, timeframe: frame}), { headers:{Accept:'application/json'}, cache:'no-store' });
            if (!response.ok) throw new Error('load failed');
            const result = await response.json();
            if (!result.success) throw new Error('load failed');
            if (id !== linesRequestId || marketField.value !== symbol || strategyField.value !== strategy || timeframe !== frame) return;
            const settingsContext = `${symbol}:${strategy}`;
            if (zoneSettingsContext !== settingsContext) {
                try {
                    const settingsResponse = await fetch(@json(route('chart.zones.settings')) + '?' + new URLSearchParams({symbol, strategy}), {headers:{Accept:'application/json'}, cache:'no-store'});
                    if (!settingsResponse.ok) throw new Error('zone settings load failed');
                    const settings = await settingsResponse.json();
                    if (id !== linesRequestId || marketField.value !== symbol || strategyField.value !== strategy || timeframe !== frame) return;
                    zoneDrafts.clear();
                    savedZoneSettings.clear();
                    settings.settings.forEach(item => {
                        const saved = {risk:Number(item.risk), entries:item.entries};
                        savedZoneSettings.set(Number(item.id), saved);
                        zoneDrafts.set(Number(item.id), structuredClone(saved));
                    });
                    zoneSettingsContext = settingsContext;
                } catch (_) { status.textContent = 'دریافت تنظیمات محدوده‌ها انجام نشد.'; }
            }
            const localShapes = new Map(shapes.map(shape => [Number(shape.id), shape]));
            renderShapes((Array.isArray(result.lines) ? result.lines : []).map(shape => {
                const pending = shapeSaves.get(Number(shape.id));
                return pending && pending.symbol === symbol && pending.strategy === strategy ? (localShapes.get(Number(shape.id)) || pending.shape) : shape;
            }));
            linesLoaded = true;
        } catch (_) {
            if (id === linesRequestId && !silent) status.textContent = 'دریافت ترندلاین‌های ذخیره‌شده ممکن نشد.';
        }
    }

    async function saveShape(first, second, shapeType) {
        const strategy = strategyField.value, symbol = marketField.value;
        const response = await fetch(@json(route('chart.lines.store')), {
            method: 'POST',
            headers: { 'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: JSON.stringify({
                symbol,
                strategy,
                timeframe,
                shape_type: shapeType,
                start_time: first.time, start_price: first.price,
                end_time: second.time, end_price: second.price
            })
        });
        if (!response.ok) throw new Error(response.status === 409 ? 'در محدوده هاشورخورده امکان رسم محدوده معامله وجود ندارد.' : 'ذخیرهٔ رسم انجام نشد.');
        const result = await response.json();
        if (strategy !== strategyField.value || symbol !== marketField.value) return;
        selectedShapeId = Number(result.id);
        await loadTrendLines();
        if (shapeType !== 'dashed_line') refreshAnalysis();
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

    function shapesAt(point) {
        return shapes.filter(shape => {
            if (usesGoldenZones() && shape.shape_type === 'trade_zone' && (!analysisZones.has(Number(shape.id)) || analysisZones.get(Number(shape.id)).expired)) return false;
            return pointInsideShape(shape, point);
        });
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

        if (activeTool === 'trade_zone' && !candleTimes.length) {
            status.textContent = 'آخرین کندل نمودار در دسترس نیست.';
            return;
        }

        if (!pendingAnchor) {
            pendingAnchor = { time: point.time, price: point.price };
            hoverAnchor = pendingAnchor;
            if (activeTool !== 'dashed_line') status.textContent = 'نقطهٔ اول ثبت شد؛ نقطهٔ دوم را انتخاب کنید.';
            drawShapes();
            return;
        }

        if (pendingAnchor.time === point.time || (activeTool === 'trade_zone' && Math.abs(pendingAnchor.price - point.price) < 0.00000001)) {
            status.textContent = 'برای نقطهٔ دوم، زمان یا قیمت متفاوتی انتخاب کنید.';
            return;
        }

        let first = pendingAnchor;
        const shapeType = activeTool;
        if (shapeType === 'trade_zone') {
            const latest = candleTimes[candleTimes.length - 1];
            if (Math.max(first.time, point.time) <= latest) { status.textContent = 'محدوده باید بخشی بعد از آخرین کندل داشته باشد.'; return; }
            first = {...first, time:Math.max(first.time, latest)};
            point.time = Math.max(point.time, latest);
        }
        if (usesGoldenZones() && shapeType === 'trade_zone' && overlapsLockedZone(first, point)) {
            status.textContent = 'در محدوده هاشورخورده امکان رسم محدوده معامله وجود ندارد.';
            return;
        }
        setActiveTool(null);
        if (shapeType !== 'dashed_line') status.textContent = 'در حال ذخیرهٔ رسم…';
        const drawingLoading = document.getElementById('ttl-drawing-loading');
        const firstX = chart.timeScale().timeToCoordinate(first.time);
        const firstY = series.priceToCoordinate(first.price);
        if (firstX !== null && firstY !== null) {
            drawingLoading.style.left = `${(firstX + point.x) / 2}px`;
            drawingLoading.style.top = `${(firstY + point.y) / 2}px`;
        }
        if (shapeType !== 'dashed_line') drawingLoading.hidden = false;
        saveShape(first, { time: point.time, price: point.price }, shapeType)
            .then(() => { status.textContent = ''; })
            .catch(error => { status.textContent = error.message; })
            .finally(() => { if (shapeType !== 'dashed_line') drawingLoading.hidden = true; });
    }

    function lockedZoneBounds(zone) {
        if (!zone.expired || !zone.direction || (analysisCandleTime !== null && analysisCandleTime >= zone.deletable_at)) return null;
        const height = zone.upper - zone.lower;
        const zero = zone.take_profit ?? (zone.direction === 'buy' ? zone.upper + height : zone.lower - height);
        const stop = zone.stop_loss ?? (zone.direction === 'buy' ? Math.max(0.00000001, zone.lower - height) : zone.upper + height);
        return {start: zone.start_time, end: zone.deletable_at, low: Math.min(stop, zero), high: Math.max(stop, zero)};
    }

    function overlapsLockedZone(first, second) {
        const start = Math.min(first.time, second.time), low = Math.min(first.price, second.price), high = Math.max(first.price, second.price);
        return Array.from(analysisZones.values()).some(zone => {
            const bounds = lockedZoneBounds(zone);
            return bounds && start < bounds.end && high > bounds.low && low < bounds.high;
        });
    }

    async function persistShape(shape, context) {
        const response = await fetch(updateUrlTemplate.replace('__ID__', encodeURIComponent(String(shape.id))), {
            method: 'PUT',
            headers: { 'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: JSON.stringify({
                shape_type: shape.shape_type,
                timeframe: context.timeframe,
                strategy: context.strategy,
                auto_extend: !!shape.auto_extend,
                stop_loss_price: shape.stop_loss_price ?? null,
                take_profit_price: shape.take_profit_price ?? null,
                start_time: shape.start_time, start_price: shape.start_price,
                end_time: shape.end_time, end_price: shape.end_price
            })
        });
        if (!response.ok) {
            const error = await response.json().catch(() => ({}));
            if (error.message === 'The new zone height does not permit this number of entries.') throw new Error('تعداد ورودها برای ارتفاع جدید بیش از حد مجاز است؛ ابتدا تعداد ورودها را کاهش دهید.');
            throw new Error('ذخیره تغییرات شکل انجام نشد.');
        }
        const result = await response.json();
        if (result.zone_settings && context.symbol === marketField.value && context.strategy === strategyField.value) {
            savedZoneSettings.set(Number(shape.id), structuredClone(result.zone_settings));
        }
        return result;
    }

    function scheduleShapeSave(shape) {
        const id = Number(shape.id);
        if (shapeDeletes.has(id)) return;
        let pending = shapeSaves.get(id);
        if (!pending) {
            pending = {symbol: marketField.value, strategy: strategyField.value, running: null, cancelled: false};
            shapeSaves.set(id, pending);
        }
        pending.shape = {...shape};
        pending.timeframe = timeframe;
        pending.version = (pending.version || 0) + 1;
        pending.due = false;
        clearTimeout(pending.timer);
        pending.timer = setTimeout(() => flushShapeSave(id, pending), 3000);
        linesRequestId++;
        renderShapes(shapes);
    }

    async function flushShapeSave(id, pending) {
        pending.timer = null;
        if (pending.cancelled) return;
        if (dragState?.id === id) {
            pending.timer = setTimeout(() => flushShapeSave(id, pending), 3000);
            return;
        }
        if (pending.running) { pending.due = true; return; }
        const version = pending.version, shape = {...pending.shape};
        pending.running = persistShape(shape, pending);
        let failed = false, failureMessage = '';
        let result;
        try { result = await pending.running; } catch (error) { failed = true; failureMessage = error.message; }
        pending.running = null;
        if (pending.cancelled) return;
        if (pending.version !== version || dragState?.id === id) {
            if (pending.due && !pending.timer) flushShapeSave(id, pending);
            return;
        }
        shapeSaves.delete(id);
        if (pending.strategy !== strategyField.value || pending.symbol !== marketField.value) return;
        if (!failed && result?.zone_settings) zoneDrafts.set(id, structuredClone(result.zone_settings));
        if (failed) {
            status.textContent = failureMessage || 'ذخیره تغییرات شکل انجام نشد.';
            const saved = savedZoneSettings.get(id);
            if (saved) zoneDrafts.set(id, structuredClone(saved));
            else zoneDrafts.delete(id);
            zoneGeometryEntries.delete(id);
        }
        await loadTrendLines(true);
        if (!failed && shape.shape_type !== 'dashed_line') {
            await refreshAnalysis();
            if (!shapeSaves.has(id) && dragState?.id !== id) { zoneGeometryEntries.delete(id); drawShapes(); }
        }
    }

    function relativeZoneEntries(entries, initial, shape) {
        const oldLower = Math.min(Number(initial.start_price), Number(initial.end_price));
        const oldUpper = Math.max(Number(initial.start_price), Number(initial.end_price));
        const lower = Math.min(Number(shape.start_price), Number(shape.end_price));
        const upper = Math.max(Number(shape.start_price), Number(shape.end_price));
        if (oldUpper <= oldLower) return entries.map(entry => ({...entry}));
        return entries.map(entry => ({...entry, price:lower + Math.max(0, Math.min(1, (Number(entry.price) - oldLower) / (oldUpper - oldLower))) * (upper - lower)}));
    }

    function relativeZoneLevel(price, initial, shape) {
        const oldLower = Math.min(Number(initial.start_price), Number(initial.end_price));
        const oldUpper = Math.max(Number(initial.start_price), Number(initial.end_price));
        const lower = Math.min(Number(shape.start_price), Number(shape.end_price));
        const upper = Math.max(Number(shape.start_price), Number(shape.end_price));
        if (oldUpper <= oldLower) return Number(price);
        return Math.max(0.00000001, lower + (Number(price) - oldLower) / (oldUpper - oldLower) * (upper - lower));
    }

    function handleCanvasPointerDown(event, forcedMode = null) {
        if (entryEditingZoneId !== null) return;
        if (event.pointerType === 'mouse' && event.button !== 0) return;
        const point = valueAtPointer(event);
        if (!point) return;

        const shape = shapes.find(item => Number(item.id) === Number(selectedShapeId));
        if (!shape) { if (toggleContactAt(point)) { event.preventDefault(); event.stopPropagation(); } return; }
        if (shapeDeletes.has(Number(shape.id))) return;
        if (shape.shape_type === 'trade_zone' && (zonePendingSaves.get(Number(shape.id))?.dirty || zonePendingSaves.get(Number(shape.id))?.running)) {
            status.textContent = 'ابتدا ذخیره تنظیمات محدوده را کامل کنید.';
            return;
        }
        if (usesGoldenZones() && shape.shape_type === 'trade_zone' && (!analysisZones.has(Number(shape.id)) || analysisZones.get(Number(shape.id)).expired)) return;
        const start = pointFor(shape, false), end = pointFor(shape, true);
        if (!start || !end) return;
        let mode = forcedMode;
        const geometry = shapeGeometry(shape);
        const level = shape.shape_type === 'trade_zone' && geometry ? levelHandles(shape, geometry).find(item => lineDistance(point, {x: geometry.start.x, y: item.y}, {x: geometry.end.x, y: item.y}) <= 8) : null;
        if (!mode) {
        if (level) mode = level.key;
        else if (distance(point, start) <= 12) mode = 'start';
        else if (distance(point, end) <= 12) mode = 'end';
        else if (shape.shape_type === 'trade_zone' && distance(point, { x: start.x, y: end.y }) <= 12) mode = 'start-time-end-price';
        else if (shape.shape_type === 'trade_zone' && distance(point, { x: end.x, y: start.y }) <= 12) mode = 'end-time-start-price';
        else if (shape.shape_type === 'trade_zone' && distance(point, { x: (start.x + end.x) / 2, y: start.y }) <= 12) mode = 'start-price';
        else if (shape.shape_type === 'trade_zone' && distance(point, { x: (start.x + end.x) / 2, y: end.y }) <= 12) mode = 'end-price';
        else if (shape.shape_type === 'trade_zone' && distance(point, { x: start.x, y: (start.y + end.y) / 2 }) <= 12) mode = 'start-time';
        else if (shape.shape_type === 'trade_zone' && distance(point, { x: end.x, y: (start.y + end.y) / 2 }) <= 12) mode = 'end-time';
        else if (toggleContactAt(point)) { event.preventDefault(); event.stopPropagation(); return; }
        else if (pointInsideShape(shape, point)) mode = 'move';
        }
        if (!mode) {
            selectedShapeId = null; candidateShapeIds.clear(); syncCanvasInput(); drawShapes(); return;
        }
        if (shape.shape_type === 'trade_zone' && mode === 'move' && simulatedOrdersByZone.get(Number(shape.id))?.state?.entries?.some(entry => entry.status === 'filled')) {
            status.textContent = 'جابجایی محدوده پس از فعال‌شدن ورود مجاز نیست.';
            return;
        }
        if (shape.shape_type === 'trade_zone' && shape.auto_extend && candleTimes.length) {
            shape.end_time = Math.max(Number(shape.end_time), candleTimes[candleTimes.length - 1]);
        }
        event.preventDefault();
        canvas.setPointerCapture(event.pointerId);
        dragState = {
            id: Number(shape.id), mode,
            origin: { time: point.time, price: point.price },
            initial: { start_time: Number(shape.start_time), start_price: Number(shape.start_price), end_time: Number(shape.end_time), end_price: Number(shape.end_price), stop_loss_price: shape.stop_loss_price, take_profit_price: shape.take_profit_price, auto_extend: shape.auto_extend },
            initialLevels: shape.shape_type === 'trade_zone' ? Object.fromEntries(zoneLevelDefinitions(shape).map(level => [level.key, Number(level.price)])) : {},
            initialEntries: shape.shape_type === 'trade_zone' ? structuredClone(zoneDrafts.get(Number(shape.id))?.entries || zoneGeometryEntries.get(Number(shape.id)) || (analysisZones.get(Number(shape.id))?.entries || []).map(entry => ({price:Number(entry.price), volume:Number(entry.volume) * 25}))) : []
        };
    }

    function handleCanvasPointerMove(event) {
        if (!dragState) return;
        const point = valueAtPointer(event);
        const shape = shapes.find(item => Number(item.id) === dragState.id);
        if (!point || !shape) return;
        const initial = dragState.initial;
        if (shape.shape_type === 'trade_zone' && ['end', 'end-time-start-price', 'end-time'].includes(dragState.mode)) shape.auto_extend = false;
        if (dragState.mode === 'stop_loss_price' || dragState.mode === 'take_profit_price') {
            const zone = analysisZones.get(Number(shape.id));
            const direction = zone?.direction || zone?.preview_direction;
            const lower = Math.min(Number(shape.start_price), Number(shape.end_price));
            const upper = Math.max(Number(shape.start_price), Number(shape.end_price));
            const above = (dragState.mode === 'take_profit_price') === (direction === 'buy');
            const epsilon = Math.max((upper - lower) * 0.000001, 0.00000001);
            shape[dragState.mode] = above ? Math.max(upper + epsilon, point.price) : Math.max(0.00000001, Math.min(lower - epsilon, point.price));
        } else if (dragState.mode === 'move') {
            let deltaTime = Math.round(point.time - dragState.origin.time);
            if (shape.shape_type === 'trade_zone' && candleTimes.length) {
                const initialStart = Math.min(initial.start_time, initial.end_time);
                deltaTime = Math.max(deltaTime, Math.min(Number(shape.initial_zone_start_time ?? initialStart), candleTimes[candleTimes.length - 1]) - initialStart);
            }
            const requestedDeltaPrice = point.price - dragState.origin.price;
            const deltaPrice = Math.max(requestedDeltaPrice, 0.00000001 - Math.min(initial.start_price, initial.end_price));
            shape.start_time = initial.start_time + deltaTime;
            shape.end_time = initial.end_time + deltaTime;
            shape.start_price = initial.start_price + deltaPrice;
            shape.end_price = initial.end_price + deltaPrice;
            ['stop_loss_price', 'take_profit_price'].forEach(key => {
                if (dragState.initialLevels[key] != null) shape[key] = deltaPrice === 0 ? initial[key] : Math.max(0.00000001, dragState.initialLevels[key] + deltaPrice);
            });
        } else if (dragState.mode === 'start') {
            shape.start_time = point.time; shape.start_price = Math.max(0.00000001, point.price);
        } else if (dragState.mode === 'start-time-end-price') {
            shape.start_time = point.time; shape.end_price = Math.max(0.00000001, point.price);
        } else if (dragState.mode === 'end-time-start-price') {
            shape.end_time = point.time; shape.start_price = Math.max(0.00000001, point.price);
        } else if (dragState.mode === 'start-price' || dragState.mode === 'end-price') {
            shape[dragState.mode === 'start-price' ? 'start_price' : 'end_price'] = Math.max(0.00000001, point.price);
        } else if (dragState.mode === 'start-time' || dragState.mode === 'end-time') {
            shape[dragState.mode === 'start-time' ? 'start_time' : 'end_time'] = point.time;
        } else {
            shape.end_time = point.time; shape.end_price = Math.max(0.00000001, point.price);
        }
        if (shape.shape_type === 'trade_zone' && candleTimes.length && dragState.mode !== 'move') {
            const earliest = Math.min(Number(shape.initial_zone_start_time ?? Math.min(initial.start_time, initial.end_time)), candleTimes[candleTimes.length - 1]);
            shape.start_time = Math.max(earliest, Number(shape.start_time));
            shape.end_time = Math.max(earliest, Number(shape.end_time));
        }
        if (shape.shape_type === 'trade_zone' && !['stop_loss_price', 'take_profit_price', 'move'].includes(dragState.mode)) {
            const pricesChanged = Number(shape.start_price) !== initial.start_price || Number(shape.end_price) !== initial.end_price;
            ['stop_loss_price', 'take_profit_price'].forEach(key => {
                if (dragState.initialLevels[key] != null) shape[key] = pricesChanged ? relativeZoneLevel(dragState.initialLevels[key], initial, shape) : initial[key];
            });
        }
        if (shape.shape_type === 'trade_zone' && dragState.initialEntries.length) {
            const entries = relativeZoneEntries(dragState.initialEntries, initial, shape);
            const draft = zoneDrafts.get(Number(shape.id));
            if (draft) draft.entries = entries;
            else zoneGeometryEntries.set(Number(shape.id), entries);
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
            const draft = zoneDrafts.get(Number(shape.id));
            if (draft) draft.entries = state.initialEntries;
            else if (state.initialEntries.length) zoneGeometryEntries.set(Number(shape.id), state.initialEntries);
            drawShapes();
            if (shapeSaves.has(Number(shape.id))) scheduleShapeSave(shape);
            return;
        }
        scheduleShapeSave(shape);
    }

    function changeTimeframe(frame) {
        if (timeframe === frame) return;
        clearSimulation(false); timeframe = frame;
        pendingTimeframeValidation = {symbol:marketField.value, frame, strategy:strategyField.value};
        linesLoaded = false;
        trendLineContacts = []; trendLineZones = []; trendLineExtensions = {};
        try { localStorage.setItem('chart.timeframe', frame); } catch (_) {} candleInfo.hidden = true; analysisRequestId++; analysisZones.clear(); setActiveTool(null); refresh();
    }
    timeframeSelect.addEventListener('change', () => changeTimeframe(timeframeSelect.value));
    function drawButtons(timeframes) {
        timeframeBox.replaceChildren();
        timeframeSelect.replaceChildren();
        timeframes.forEach(function (tf) {
            const button = document.createElement('button');
            button.type = 'button'; button.textContent = tf; button.classList.toggle('active', tf === timeframe);
            button.setAttribute('aria-pressed', tf === timeframe ? 'true' : 'false');
            button.addEventListener('click', function () { changeTimeframe(tf); });
            timeframeBox.appendChild(button);
            const option = document.createElement('option'); option.value = tf; option.textContent = tf; option.selected = tf === timeframe;
            timeframeSelect.appendChild(option);
        });
    }
    async function refresh() {
        const id = ++requestId;
        const symbol = marketField.value;
        if (!symbol) { empty.hidden = false; return; }
        try {
            const response = await fetch(@json(route('chart.data')) + '?' + new URLSearchParams({timeframe, symbol}), { headers:{Accept:'application/json'}, cache:'no-store' });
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
            const newSeries = renderedTimeframe !== seriesKey;
            const previous = new Map(renderedCandles.map(candle => [candle.time, candle]));
            const historyChanged = candles.slice(0, -1).some(candle => {
                const old = previous.get(candle.time);
                return !old || ['open', 'high', 'low', 'close'].some(field => old[field] !== candle[field]);
            });
            if (renderedTimeframe !== seriesKey) {
                series.priceScale().applyOptions({autoScale: true});
                series.setData(timeline);
                chart.timeScale().applyOptions({ barSpacing: 6, rightOffset: 0 });
                let visibleBars = 148;
                try {
                    const spacing = Number(localStorage.getItem('chart.zoom.barSpacing'));
                    if (Number.isFinite(spacing) && spacing > 0) visibleBars = Math.max(5, Math.min(10000, chart.timeScale().width() / spacing));
                } catch (_) {}
                const start = timeline.length - 1 - visibleBars * 0.85;
                chart.timeScale().setVisibleLogicalRange({ from: start, to: start + visibleBars });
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
            if (simulationPoint) {
                if (simulationPriceReached(candles, simulationPoint)) clearSimulation(false);
                else {
                    simulationPoint.time = Math.max(simulationPoint.time, latest.time);
                    simulationPoint.reference = {...latest};
                }
            }
            renderedCandles = candles;
            synchronizeSimulatedOrders();
            drawShapes();
            updateCountdown();
            if (newSeries && chart.timeScale().getVisibleLogicalRange()?.from < 0) loadOlderCandles();
            if (!linesLoaded) await loadTrendLines();
            if (newSeries) refreshAnalysis();
            if (activeTool && activeTool !== 'dashed_line') {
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
        let addedHistory = false;
        try {
            const response = await fetch(@json(route('chart.data')) + '?' + params.toString(), {headers: {Accept:'application/json'}, cache:'no-store'});
            if (!response.ok) throw new Error('history failed');
            const result = await response.json();
            if (renderedTimeframe !== seriesKey || timeframe !== frame || marketField.value !== symbol) return;
            const older = (result.data?.candles || []).map(c => ({time:Number(c.time), open:Number(c.open), high:Number(c.high), low:Number(c.low), close:Number(c.close)}));
            const merged = new Map(older.map(candle => [candle.time, candle]));
            renderedCandles.forEach(candle => merged.set(candle.time, candle));
            const range = chart.timeScale().getVisibleLogicalRange();
            const previousFirst = renderedCandles[0].time;
            renderedCandles = Array.from(merged.values()).sort((left, right) => left.time - right.time);
            addedHistory = renderedCandles[0].time < previousFirst;
            const timeline = chartTimeline(renderedCandles);
            const added = timeline.findIndex(candle => candle.time === previousFirst);
            candleTimes = timeline.map(candle => candle.time);
            hasMoreHistory = !!result.data?.has_more && addedHistory;
            series.setData(timeline);
            if (range && added >= 0) chart.timeScale().setVisibleLogicalRange({from: range.from + added, to: range.to + added});
            drawShapes();
        } catch (_) { status.textContent = 'دریافت تاریخچه نمودار با خطا روبه‌رو شد.'; }
        finally {
            loadingHistory = false;
            const seriesChanged = renderedTimeframe !== seriesKey || timeframe !== frame || marketField.value !== symbol;
            if ((addedHistory || seriesChanged) && chart.timeScale().getVisibleLogicalRange()?.from < 0) loadOlderCandles();
        }
    }
    drawButton.addEventListener('click', () => setActiveTool(activeTool === 'trendline' ? null : 'trendline'));
    dashedLineButton.addEventListener('click', () => setActiveTool(activeTool === 'dashed_line' ? null : 'dashed_line'));
    function clearSimulation(refreshResult = true) {
        simulationPoint = null;
        simulationDrag = null;
        simulationTouchedZoneIds.clear();
        simulationMarker.hidden = true;
        simulationControl.textContent = '✥';
        simulationControl.title = 'برای بررسی قیمت فرضی روی چارت بکشید';
        simulationControl.setAttribute('aria-label', 'کشیدن قیمت فرضی روی چارت');
        if (refreshResult) refreshAnalysis();
    }
    function simulationPriceReached(candles, point) {
        const reference = point.reference;
        if (!reference) return false;
        let previousClose = reference.close;
        for (const candle of candles) {
            if (candle.time < reference.time) continue;
            if (candle.time === reference.time) {
                if ((candle.high > reference.high && point.price > reference.high && point.price <= candle.high) ||
                    (candle.low < reference.low && point.price < reference.low && point.price >= candle.low) ||
                    (point.price >= Math.min(previousClose, candle.close) && point.price <= Math.max(previousClose, candle.close) && previousClose !== candle.close)) return true;
            } else if ((point.price >= candle.low && point.price <= candle.high) ||
                (point.price >= Math.min(previousClose, candle.open) && point.price <= Math.max(previousClose, candle.open))) return true;
            previousClose = candle.close;
        }
        return false;
    }
    function startSimulationDrag(event) {
        if (event.button !== 0 || (event.currentTarget === simulationControl && simulationPoint)) return;
        event.preventDefault();
        event.stopPropagation();
        simulationDrag = {pointerId: event.pointerId, point: null, fromControl: event.currentTarget === simulationControl, lastPrice: simulationPoint?.price ?? null, touched: new Set(simulationTouchedZoneIds)};
        setActiveTool(null);
    }
    simulationControl.addEventListener('pointerdown', startSimulationDrag);
    simulationMarker.addEventListener('pointerdown', startSimulationDrag);
    simulationControl.addEventListener('click', () => {
        if (suppressSimulationClick) { suppressSimulationClick = false; return; }
        if (simulationPoint) clearSimulation();
        else status.textContent = 'نشانگر را بگیرید و روی چارت رها کنید.';
    });
    window.addEventListener('pointermove', event => {
        if (!simulationDrag || event.pointerId !== simulationDrag.pointerId) return;
        const bounds = el.getBoundingClientRect();
        const latest = renderedCandles[renderedCandles.length - 1];
        const latestX = latest ? coordinateForTime(latest.time) : null;
        const x = Number.isFinite(latestX) ? Math.max(event.clientX - bounds.left, latestX) : NaN;
        const point = pointFromChartCoordinates(x, event.clientY - bounds.top);
        simulationDrag.point = point && point.price > 0 ? point : null;
        if (simulationDrag.point && !simulationDrag.fromControl) {
            rememberSimulatedTouches(simulationDrag.touched, simulationDrag.lastPrice, point.price);
            simulationDrag.lastPrice = point.price;
        }
        simulationMarker.hidden = !simulationDrag.point;
        if (simulationDrag.point) { simulationMarker.style.left = `${point.x}px`; simulationMarker.style.top = `${point.y}px`; }
    });
    window.addEventListener('pointerup', event => {
        if (!simulationDrag || event.pointerId !== simulationDrag.pointerId) return;
        const point = simulationDrag.point, fromControl = simulationDrag.fromControl, touched = simulationDrag.touched;
        simulationDrag = null;
        if (!point) { drawShapes(); return; }
        rememberSimulatedTouches(touched, point.price, point.price);
        simulationTouchedZoneIds = touched;
        if (fromControl) { suppressSimulationClick = true; setTimeout(() => { suppressSimulationClick = false; }, 0); }
        const latest = renderedCandles[renderedCandles.length - 1];
        simulationPoint = {time: Math.max(point.time, latest.time), price: point.price, reference: {...latest}};
        simulationControl.textContent = '✕';
        simulationControl.title = 'حذف قیمت فرضی و بازگشت به قیمت واقعی';
        simulationControl.setAttribute('aria-label', simulationControl.title);
        status.textContent = 'تحلیل با قیمت فرضی انجام می‌شود.';
        drawShapes();
        refreshAnalysis();
    });
    window.addEventListener('pointercancel', () => { if (simulationDrag) { simulationDrag = null; drawShapes(); } });
    function rememberSimulatedTouches(touched, previousPrice, price) {
        if (previousPrice === null || analysisCandleTime === null) return;
        const low = Math.min(previousPrice, price), high = Math.max(previousPrice, price);
        analysisZones.forEach(zone => {
            if (!zone.expired && analysisCandleTime >= zone.start_time && (zone.end_time === null || analysisCandleTime <= zone.end_time) && low <= zone.upper && high >= zone.lower && touched.size < 200) touched.add(Number(zone.id));
        });
    }
    marketField.addEventListener('change', () => {
        clearSimulation(false);
        candleInfo.hidden = true;
        requestId++;
        analysisRequestId++;
        analysisZones.clear();
        document.getElementById('ttl-result-side').textContent = 'در حال بررسی';
        renderedTimeframe = null; renderedCandles = []; candleTimes = []; linesLoaded = false;
        selectedShapeId = null; setActiveTool(null); renderShapes([]); series.setData([]);
        refresh();
    });
    zoneButton.addEventListener('click', () => setActiveTool(activeTool === 'trade_zone' ? null : 'trade_zone'));
    canvas.addEventListener('pointerdown', handleCanvasPointerDown);
    canvas.addEventListener('pointermove', handleCanvasPointerMove);
    canvas.addEventListener('pointerup', handleCanvasPointerUp);
    canvas.addEventListener('pointercancel', handleCanvasPointerUp);
    wrapper.addEventListener('wheel', event => {
        if (event.target !== canvas && !el.contains(event.target)) return;
        const range = chart.timeScale().getVisibleLogicalRange();
        const rect = el.getBoundingClientRect();
        const width = chart.timeScale().width();
        const x = event.clientX - rect.left, y = event.clientY - rect.top;
        if (!range || width <= 0 || x < 0 || x > width || y < 0 || y >= el.clientHeight - chart.timeScale().height()) return;
        event.preventDefault();
        event.stopPropagation();
        const fraction = x / width;
        const span = range.to - range.from;
        const delta = event.deltaY * (event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? el.clientHeight : 1);
        const minimumSpacing = chart.timeScale().options().minBarSpacing || 0.5;
        const maximumSpan = Math.min(10000, width / minimumSpacing);
        if (delta > 0 && span >= maximumSpan - 1) return;
        const nextSpan = Math.max(5, Math.min(maximumSpan, span * Math.exp(Math.max(-1, Math.min(1, delta * 0.002)))));
        const anchor = range.from + span * fraction;
        chart.timeScale().setVisibleLogicalRange({from: anchor - nextSpan * fraction, to: anchor + nextSpan * (1 - fraction)});
        if (dragState) {
            const shape = shapes.find(item => Number(item.id) === dragState.id);
            const point = pointFromChartCoordinates(x, y);
            if (shape && point) {
                dragState.origin = {time: point.time, price: point.price};
                dragState.initial = {start_time: Number(shape.start_time), start_price: Number(shape.start_price), end_time: Number(shape.end_time), end_price: Number(shape.end_price), stop_loss_price: shape.stop_loss_price, take_profit_price: shape.take_profit_price, auto_extend: shape.auto_extend};
                dragState.initialLevels = Object.fromEntries(zoneLevelDefinitions(shape).map(level => [level.key, Number(level.price)]));
                if (shape.shape_type === 'trade_zone') dragState.initialEntries = structuredClone(zoneDrafts.get(Number(shape.id))?.entries || zoneGeometryEntries.get(Number(shape.id)) || dragState.initialEntries);
            }
        }
    }, {passive: false, capture: true});
    el.addEventListener('pointerdown', event => {
        const bounds = el.getBoundingClientRect();
        if (event.button === 0 && !activeTool && selectedShapeId === null && event.clientX - bounds.left < chart.timeScale().width() && event.clientY - bounds.top < el.clientHeight - chart.timeScale().height()) el.classList.add('is-panning');
    });
    window.addEventListener('pointerup', () => el.classList.remove('is-panning'));
    window.addEventListener('pointercancel', () => el.classList.remove('is-panning'));
    window.addEventListener('blur', () => el.classList.remove('is-panning'));
    let touchStart = null;
    let lastShapeTouch = 0;
    let zoneLongPress = null;
    wrapper.addEventListener('pointerdown', event => {
        if (event.pointerType !== 'touch' || activeTool || entryEditingZoneId !== null || (event.target !== canvas && !el.contains(event.target))) return;
        const point = valueAtPointer(event);
        const shape = point && shapes.filter(item => item.shape_type === 'trade_zone' && pointInsideShape(item, point)).at(-1);
        if (!shape) return;
        const press = {pointerId:event.pointerId, x:event.clientX, y:event.clientY, timer:null};
        press.timer = setTimeout(() => {
            if (zoneLongPress !== press) return;
            zoneLongPress = null;
            if (dragState?.id === Number(shape.id)) { Object.assign(shape, dragState.initial); dragState = null; drawShapes(); }
            touchStart = null;
            lastShapeTouch = Date.now();
            openZoneDialog(shape);
        }, 600);
        zoneLongPress = press;
    }, true);
    window.addEventListener('pointermove', event => {
        if (zoneLongPress?.pointerId === event.pointerId && Math.hypot(event.clientX - zoneLongPress.x, event.clientY - zoneLongPress.y) > 10) {
            clearTimeout(zoneLongPress.timer); zoneLongPress = null;
        }
    }, true);
    ['pointerup', 'pointercancel'].forEach(type => window.addEventListener(type, event => {
        if (zoneLongPress?.pointerId === event.pointerId) { clearTimeout(zoneLongPress.timer); zoneLongPress = null; }
    }, true));
    function toggleContactAt(point) {
        const hits = contactHitTargets.map(target => ({...target, difference: Math.abs(distance(point, target.point) - target.radius)})).filter(target => distance(point, target.point) <= target.radius + 5);
        hits.sort((first, second) => first.difference - second.difference);
        if (!hits.length) return false;
        const contact = hits[0].contact;
        const symbol = marketField.value, frame = timeframe, strategy = strategyField.value;
        const key = contactKey(contact, symbol, frame, strategy);
        if (pendingContactChanges.has(key)) return true;
        pendingContactChanges.add(key); drawShapes();
        fetch(contactUrlTemplate.replace('__ID__', encodeURIComponent(String(contact.id))), {
            method:'POST', headers:{'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
            body:JSON.stringify({strategy, timeframe:frame, time:contact.time})
        }).then(response => { if (!response.ok) throw new Error(); return response.json(); })
            .then(result => {
                if (symbol !== marketField.value || frame !== timeframe || strategy !== strategyField.value) return;
                trendLineContacts = trendLineContacts.filter(point => Number(point.id) !== Number(contact.id));
                trendLineContacts.push(...(result.quality?.contact_points || []).map(point => ({id:contact.id, ...point})));
                drawShapes();
                return refreshAnalysis();
            })
            .catch(() => { status.textContent = 'تغییر وضعیت اتصال انجام نشد.'; })
            .finally(() => { pendingContactChanges.delete(key); drawShapes(); });
        return true;
    }
    function selectShapesAt(point) {
        if (entryEditingZoneId !== null) return;
        const hits = point ? shapesAt(point) : [];
        candidateShapeIds = new Set(hits.map(shape => Number(shape.id)));
        if (window.matchMedia('(max-width: 768px)').matches) {
            selectedShapeId = null;
        } else {
            selectedShapeId = hits.length ? Number(hits[hits.length - 1].id) : null;
        }
        syncCanvasInput(); drawShapes();
    }
    el.addEventListener('pointerdown', event => {
        if (event.pointerType === 'touch' && !activeTool && selectedShapeId === null && entryEditingZoneId === null) touchStart = {x:event.clientX, y:event.clientY};
    });
    el.addEventListener('pointerup', event => {
        if (event.pointerType !== 'touch' || !touchStart) return;
        const start = touchStart; touchStart = null;
        if (Math.hypot(event.clientX - start.x, event.clientY - start.y) > 10) return;
        const bounds = el.getBoundingClientRect();
        selectShapesAt(pointFromChartCoordinates(event.clientX - bounds.left, event.clientY - bounds.top));
        lastShapeTouch = Date.now();
    });
    el.addEventListener('pointercancel', () => { touchStart = null; });
    el.addEventListener('click', function (event) {
        if (entryEditingZoneId !== null) return;
        const bounds = el.getBoundingClientRect();
        const point = pointFromChartCoordinates(event.clientX - bounds.left, event.clientY - bounds.top);
        if (!activeTool && point && toggleContactAt(point)) { event.stopPropagation(); return; }
        if (activeTool) {
            handleDrawingChartClick({ point });
            return;
        }
        if (Date.now() - lastShapeTouch < 700) return;
        if (selectedShapeId !== null || !point) return;
        selectShapesAt(point);
    }, true);
    chart.timeScale().subscribeVisibleLogicalRangeChange(range => {
        drawShapes();
        if (range && range.from < 50) loadOlderCandles();
    });
    chart.subscribeCrosshairMove(function (param) {
        if (activeTool && pendingAnchor) hoverAnchor = pointFromChartParam(param);
        drawShapes();
    });
    const crosshairX = document.getElementById('ttl-crosshair-x');
    const crosshairY = document.getElementById('ttl-crosshair-y');
    wrapper.addEventListener('pointermove', event => {
        if (event.pointerType === 'touch') return;
        const rect = wrapper.getBoundingClientRect();
        const x = event.clientX - rect.left, y = event.clientY - rect.top;
        const visible = x >= 0 && x < chart.timeScale().width() && y >= 0 && y < el.clientHeight - chart.timeScale().height();
        const overChart = event.target === canvas || el.contains(event.target);
        const clickableContact = visible && overChart && !activeTool && !dragState && contactHitTargets.some(target => !pendingContactChanges.has(contactKey(target.contact)) && distance({x, y}, target.point) <= target.radius + 5);
        wrapper.classList.toggle('is-contact-hover', clickableContact);
        crosshairX.hidden = !visible; crosshairY.hidden = !visible; axisCursor.hidden = !visible;
        if (visible) {
            crosshairX.style.left = `${x}px`; crosshairY.style.top = `${y}px`;
            const price = series.coordinateToPrice(y);
            if (price === null) axisCursor.hidden = true;
            else { axisCursor.style.top = `${y}px`; axisCursor.textContent = series.priceFormatter().format(price); }
        }
    });
    wrapper.addEventListener('pointerleave', () => { wrapper.classList.remove('is-contact-hover'); crosshairX.hidden = true; crosshairY.hidden = true; axisCursor.hidden = true; });
    function showCandleInfo(point, candle) {
        if (!point || !candle || !Number.isFinite(candle.high) || !Number.isFinite(candle.low)) {
            candleInfo.hidden = true;
            return;
        }
        const highY = series.priceToCoordinate(candle.high), lowY = series.priceToCoordinate(candle.low);
        if (highY === null || lowY === null || point.y < Math.min(highY, lowY) - 4 || point.y > Math.max(highY, lowY) + 4) {
            candleInfo.hidden = true;
            return;
        }
        const candlePrice = value => Number(value).toLocaleString('en-US', {maximumFractionDigits:8, useGrouping:false});
        candleInfo.replaceChildren();
        [['O', candle.open], ['H', candle.high], ['L', candle.low], ['C', candle.close]].forEach(([label, value]) => {
            const pair = document.createElement('span');
            const number = document.createElement('span');
            pair.className = 'ttl-candle-pair';
            number.className = 'ttl-number';
            number.textContent = candlePrice(value);
            pair.append(label, number);
            candleInfo.appendChild(pair);
        });
        candleInfo.hidden = false;
    }
    chart.subscribeClick(function (param) {
        if (!activeTool) showCandleInfo(param.point, param.seriesData.get(series));
    });
    canvas.addEventListener('click', event => {
        if (activeTool) return;
        const rect = canvas.getBoundingClientRect();
        const point = {x: event.clientX - rect.left, y: event.clientY - rect.top};
        const logical = chart.timeScale().coordinateToLogical(point.x);
        const time = Number.isFinite(logical) ? candleTimes[Math.round(logical)] : null;
        showCandleInfo(point, renderedCandles.find(candle => candle.time === time));
    });
    if (typeof ResizeObserver !== 'undefined') new ResizeObserver(entries => {
        if (entries[0] && entries[0].contentRect.width > 0) {
            chart.applyOptions({width:entries[0].contentRect.width, height:el.clientHeight});
            resizeCanvas();
        }
    }).observe(wrapper);
    window.addEventListener('resize', () => {
        if (!el.clientWidth) return;
        chart.applyOptions({width:el.clientWidth, height:el.clientHeight}); resizeCanvas();
    });
    function updateCountdown() {
        const latest = renderedCandles[renderedCandles.length - 1];
        const match = /^(\d+)([mhdw])$/.exec(renderedTimeframe?.split('|').pop() || '');
        const coordinate = latest ? series.priceToCoordinate(latest.close) : null;
        const plotHeight = el.clientHeight - chart.timeScale().height();
        if (!latest || !match || coordinate === null || coordinate < 0 || coordinate >= plotHeight) { axisCountdown.hidden = true; return; }
        const duration = Number(match[1]) * {m:60, h:3600, d:86400, w:604800}[match[2]];
        const remaining = Math.max(0, Math.ceil(latest.time + duration - Date.now() / 1000));
        const hours = Math.floor(remaining / 3600), minutes = Math.floor(remaining % 3600 / 60), seconds = remaining % 60;
        axisCountdown.firstElementChild.textContent = series.priceFormatter().format(latest.close);
        axisCountdown.firstElementChild.style.background = latest.close >= latest.open ? '#22c55e' : '#ef4444';
        axisCountdown.lastElementChild.textContent = [hours ? String(hours).padStart(2, '0') : null, String(minutes).padStart(2, '0'), String(seconds).padStart(2, '0')].filter(part => part !== null).join(':');
        axisCountdown.style.top = `${Math.max(0, Math.min(plotHeight - 52, coordinate - 14))}px`;
        axisCountdown.hidden = false;
    }
    window.setInterval(updateCountdown, 1000);
    window.setInterval(() => {
        const range = chart.timeScale().getVisibleLogicalRange();
        const width = chart.timeScale().width();
        if (!range || width <= 0 || range.to <= range.from || !renderedTimeframe) return;
        try { localStorage.setItem('chart.zoom.barSpacing', String(width / (range.to - range.from))); } catch (_) {}
    }, 60000);
    resizeCanvas();
    refresh(); window.setInterval(() => {
        if (!document.hidden && !polling) {
            polling = true;
            refresh().finally(() => { polling = false; });
        }
    }, 3000);
    window.setInterval(() => { if (!document.hidden) refreshAnalysis(true); }, 10000);

    const newsRows = document.getElementById('ttl-news-rows');
    const newsTab = tabButtons.news;
    const newsAlertMark = document.getElementById('ttl-news-alert-mark');
    const newsAlertMessage = document.getElementById('ttl-news-alert-message');
    const newsStatus = document.getElementById('ttl-news-status');
    let newsEvents = [];
    let newsRenderedMinute = null;
    let newsLoaded = false;
    let newsLoading = false;
    const tehranDate = new Intl.DateTimeFormat('en-CA', {timeZone:'Asia/Tehran', year:'numeric', month:'2-digit', day:'2-digit'});

    function newsRelativeTime(event, now) {
        const difference = Number(event.timestamp) * 1000 - now;
        if (!Number.isFinite(difference)) return 'زمان نامشخص';
        const minutes = Math.floor(Math.abs(difference) / 60000);
        if (minutes === 0) return 'هم‌اکنون';
        const hours = Math.floor(minutes / 60);
        const remainder = minutes % 60;
        const number = new Intl.NumberFormat('fa-IR');
        const duration = [hours ? `${number.format(hours)} ساعت` : '', remainder ? `${number.format(remainder)} دقیقه` : ''].filter(Boolean).join(' و ');
        return difference > 0 ? `${duration} دیگر` : `${duration} پیش`;
    }

    function renderNewsRows() {
        const now = Date.now();
        const events = newsEvents.filter(event => tehranDate.format(new Date(Number(event.timestamp) * 1000)) === tehranDate.format(new Date(now)))
            .map(event => ({event, time:Number(event.timestamp) * 1000}))
            .sort((first, second) => {
                const firstNear = first.time >= now - 15 * 60 * 1000 && first.time <= now + 30 * 60 * 1000;
                const secondNear = second.time >= now - 15 * 60 * 1000 && second.time <= now + 30 * 60 * 1000;
                return Number(secondNear) - Number(firstNear) || first.time - second.time;
            });
        newsRows.replaceChildren();
        if (!events.length) {
            const row = document.createElement('tr'); const cell = document.createElement('td');
            cell.colSpan = 5; cell.textContent = 'خبری برای امروز ثبت نشده است.'; row.appendChild(cell); newsRows.appendChild(row);
            return;
        }
        events.forEach(({event, time}) => {
            const row = document.createElement('tr');
            row.classList.toggle('is-near', time >= now - 15 * 60 * 1000 && time <= now + 30 * 60 * 1000);
            [newsRelativeTime(event, now), event.event, event.impact || '—', event.estimate || '—', event.previous || '—'].forEach(value => {
                const cell = document.createElement('td'); cell.textContent = value; row.appendChild(cell);
            });
            newsRows.appendChild(row);
        });
    }

    function updateNewsAlert() {
        const now = Date.now();
        const nextHourEvents = newsEvents.filter(event => {
            let timestamp = Number(event.timestamp);
            if (timestamp > 1000000000000) timestamp = Math.floor(timestamp / 1000);
            const eventTime = timestamp * 1000;
            return Number.isFinite(timestamp)
                && eventTime >= now - 15 * 60 * 1000
                && eventTime <= now + 60 * 60 * 1000;
        });

        const hasAlert = nextHourEvents.length > 0;
        const urgent = nextHourEvents.some(event => {
            let timestamp = Number(event.timestamp);
            if (timestamp > 1000000000000) timestamp = Math.floor(timestamp / 1000);
            return timestamp * 1000 <= now + 15 * 60 * 1000;
        });
        newsTab.classList.toggle('has-alert', hasAlert);
        newsTab.classList.toggle('is-urgent', urgent);
        newsAlertMark.hidden = !hasAlert;
        newsAlertMark.textContent = hasAlert ? String(nextHourEvents.length) : '!';
        newsTab.setAttribute('aria-label', hasAlert
            ? `هشدار: ${nextHourEvents.length} خبر نزدیک${urgent ? '؛ خبر در بازه ۱۵ دقیقه قبل یا بعد' : ''}`
            : 'اخبار');
        newsTab.title = urgent ? 'خبر در بازه ۱۵ دقیقه قبل یا بعد' : (hasAlert ? 'خبر در یک ساعت آینده' : 'اخبار');
        newsAlertMessage.hidden = !hasAlert;

        if (hasAlert) {
            const firstEvent = nextHourEvents[0];
            newsAlertMessage.textContent = `${nextHourEvents.length} خبر USD نزدیک، ${newsRelativeTime(firstEvent, now)}: ${firstEvent.event || 'رویداد اقتصادی'}`;
        } else {
            newsAlertMessage.textContent = '';
        }
        const minute = Math.floor(now / 60000);
        if (newsLoaded && minute !== newsRenderedMinute) { newsRenderedMinute = minute; renderNewsRows(); }
    }

    async function loadUsdNews() {
        if (newsLoading) return;
        newsLoading = true;
        try {
            const response = await fetch(@json(route('chart.news')), { headers:{Accept:'application/json'}, cache:'no-store' });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'news unavailable');
            const events = Array.isArray(result.events) ? result.events : [];
            newsStatus.hidden = !result.stale;
            newsStatus.textContent = result.stale ? 'ارتباط با منبع اخبار قطع است؛ آخرین داده‌های ذخیره‌شده نمایش داده می‌شوند.' : '';
            newsEvents = events;
            newsLoaded = true;
            newsRenderedMinute = null;
            updateNewsAlert();
        } catch (_) {
            updateNewsAlert();
            newsStatus.hidden = false;
            newsStatus.textContent = 'دریافت اخبار ممکن نشد؛ اتصال را بررسی کنید.';
            if (newsEvents.length) return;
            newsRows.replaceChildren();
            const row = document.createElement('tr'); const cell = document.createElement('td');
            cell.colSpan = 5; cell.textContent = 'در حال حاضر داده‌ای برای نمایش در دسترس نیست.'; row.appendChild(cell); newsRows.appendChild(row);
        } finally {
            newsLoading = false;
        }
    }
    loadUsdNews();
    window.setInterval(updateNewsAlert, 5 * 60 * 1000);
    window.setInterval(() => {
        if (newsLoaded && !document.hidden) {
            newsRenderedMinute = Math.floor(Date.now() / 60000);
            renderNewsRows();
        }
    }, 60 * 1000);
    window.setInterval(() => { if (!document.hidden) loadUsdNews(); }, 10 * 60 * 1000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) loadUsdNews(); });
})();
</script>
@endpush
