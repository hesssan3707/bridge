@extends('layouts.app')

@php($historyMode = $historyMode ?? false)
@section('title', $historyMode ? 'تاریخچه چارت' : 'چارت')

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
    .ttl-status { position:absolute; z-index:30; bottom:calc(var(--ttl-time-height, 30px) + 12px); left:12px; max-width:min(80%, 650px); padding:12px 16px; color:#dbeafe; background:#1e3a5f; border:1px solid #60a5fa; border-radius:8px; font-size:1rem; }
    .ttl-status[data-kind="warning"] { color:#fef3c7; background:#78350f; border-color:#f59e0b; }
    .ttl-status[data-kind="error"] { color:#fee2e2; background:#7f1d1d; border-color:#f87171; }
    .ttl-status:empty { display:none; }
    .ttl-status[hidden] { display:none; }
    #ttl-candle-outage:not([hidden]) + #ttl-status { bottom:calc(var(--ttl-time-height, 30px) + 70px); }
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
    .ttl-order-tool { position:relative; }
    .ttl-order-menu { position:absolute; z-index:80; top:42px; right:0; display:flex; gap:4px; padding:5px; background:#0f172a; border:1px solid #475569; border-radius:8px; }
    .ttl-order-menu[hidden] { display:none; }
    .ttl-order-menu button { width:auto; padding:4px 9px; }
    .ttl-independent-layer { position:absolute; inset:0; z-index:30; pointer-events:none; overflow:hidden; }
    .ttl-order-confirm-layer { position:absolute; inset:0; z-index:31; pointer-events:none; overflow:hidden; }
    .ttl-order-confirm { position:absolute; display:flex; gap:6px; padding:5px; background:#0f172a; border:1px solid #64748b; border-radius:8px; pointer-events:auto; }
    .ttl-order-confirm button { display:grid; place-items:center; width:30px; height:30px; color:#fff; background:#1e293b; border:1px solid #64748b; border-radius:6px; cursor:pointer; }
    .ttl-order-confirm svg { width:18px; height:18px; fill:none; stroke:currentColor; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-independent-order { position:absolute; box-sizing:border-box; pointer-events:auto; border:1px solid #94a3b8; touch-action:none; cursor:pointer; }
    .ttl-independent-order.selected { z-index:1; border:2px solid #fbbf24; }
    .ttl-independent-layer.is-drawing .ttl-independent-order { pointer-events:none; }
    .ttl-independent-area { position:absolute; left:0; right:0; pointer-events:none; }
    .ttl-independent-entry { position:absolute; left:0; right:0; border-top:2px solid #f8fafc; pointer-events:none; }
    .ttl-independent-label { position:absolute; left:4px; top:2px; color:white; font-size:11px; background:#0f172acc; pointer-events:none; direction:ltr; }
    .ttl-independent-control { position:absolute; z-index:2; padding:2px 5px; color:white; background:#1e293b; border:1px solid #94a3b8; border-radius:5px; font-size:11px; pointer-events:auto; touch-action:none; }
    .ttl-independent-score { left:4px; transform:translateY(-50%); padding:0; display:grid; place-items:center; border-radius:50%; border:1px solid #a5f3fc; background:#0369a1; color:#fff; font-weight:700; cursor:pointer; transition:transform .15s ease,box-shadow .15s ease; }
    .ttl-independent-score.has-gap { background:#c2410c; border-color:#fdba74; }
    .ttl-score-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(130px,1fr)); gap:8px; }
    .ttl-score-card { padding:10px; background:#1e293b; border:1px solid #475569; border-radius:8px; }
    .ttl-gap-actions { display:flex; flex-wrap:wrap; gap:8px; }
    .ttl-independent-disabled { position:absolute; right:5px; bottom:4px; color:#e2e8f0; font-size:18px; line-height:1; pointer-events:none; }
    .ttl-independent-score:hover, .ttl-independent-score:focus-visible { transform:translateY(-50%) scale(1.2); box-shadow:0 0 12px #38bdf8; }
    .ttl-independent-level { left:50%; transform:translate(-50%,-50%); cursor:ns-resize; }
    .ttl-independent-width { right:-5px; width:10px; height:10px; padding:0; border-radius:50%; background:#fff; border:2px solid #f59e0b; transform:translateY(-50%); cursor:ew-resize; }
    .ttl-independent-delete { right:0; transform:translate(50%,-50%); cursor:pointer; }
    .ttl-independent-delete.loading { width:22px; height:22px; color:transparent; border-radius:50%; border:2px solid #64748b; border-top-color:#fff; animation:ttl-order-deleting .8s linear infinite; }
    @keyframes ttl-order-deleting { to { transform:translate(50%,-50%) rotate(360deg); } }
    #ttl-panel-chart:not([hidden]) { position:relative; display:flex; flex:1; flex-direction:column; min-height:0; }
    .ttl-chart-wrap { position:relative; width:100%; flex:1; min-height:0; }
    .ttl-history-link { position:absolute; z-index:10; top:10px; left:10px; padding:8px 12px; color:#fff; background:#2563eb; border-radius:7px; }
    .ttl-history-link[hidden] { display:none; }
    @media(max-width:800px) { .ttl-history-link { display:none; } }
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
    .ttl-validity-icon { display:block; width:20px; height:20px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
    #ttl-analysis-loading { display:none; }
    #ttl-result-info:has(#ttl-analysis-loading:not([hidden])) .ttl-validity-icon { animation:ttl-validity-shine 1s ease-in-out infinite alternate; }
    @keyframes ttl-validity-shine { from { color:#cbd5e1; filter:drop-shadow(0 0 1px #38bdf8); } to { color:#fff; filter:drop-shadow(0 0 7px #38bdf8); } }
    .ttl-result-signal { direction:ltr; font-size:1.5rem; font-weight:700; }
    #ttl-result-side { display:none; }
    .ttl-result-signal[data-side="buy"] { color:#4ade80; } .ttl-result-signal[data-side="sell"] { color:#f87171; }
    .ttl-result-info, .ttl-dialog-close { color:#cbd5e1; background:#1e293b; border:1px solid #475569; border-radius:8px; cursor:pointer; padding:5px 10px; }
    .ttl-orders-icon { width:20px; height:20px; fill:none; stroke:currentColor; stroke-width:1.8; vertical-align:middle; }
    .ttl-orders-group { margin-top:14px; padding:12px; border:1px solid #475569; border-radius:9px; background:#1e293b; }
    .ttl-orders-group.pending { background:#29220f; border-color:#a16207; }
    .ttl-orders-group h3 { margin:0 0 8px; font-size:1rem; }
    .ttl-orders-row { margin:8px 0; line-height:1.8; }
    #ttl-orders-dialog { width:min(820px, calc(100vw - 32px)); max-width:calc(100vw - 32px); padding:22px; }
    .ttl-orders-summary { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; padding:14px 0; border-bottom:1px solid #334155; }
    .ttl-orders-tabs { display:flex; gap:6px; overflow-x:auto; margin:16px 0; }
    .ttl-orders-tabs button { flex:1 0 auto; border:1px solid #475569; border-radius:6px; padding:8px; background:#1e293b; color:#cbd5e1; cursor:pointer; }
    .ttl-orders-tabs button[aria-selected="true"] { background:#1d4ed8; color:white; }
    .ttl-orders-table-wrap { overflow-x:auto; }
    .ttl-orders-table { width:100%; border-collapse:collapse; text-align:right; }
    .ttl-orders-table th, .ttl-orders-table td { padding:10px; border-bottom:1px solid #334155; white-space:nowrap; }
    .ttl-orders-table .ttl-positive { color:#34d399; }
    .ttl-orders-table .ttl-negative { color:#fb7185; }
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
    .ttl-compact-levels { min-height:1.7em; font-size:.85rem; line-height:1.7; margin-top:6px; }
    .ttl-level-row { display:flex; flex-wrap:wrap; gap:5px; margin-top:6px; }
    .ttl-level-group { padding:3px 7px; border-radius:6px; background:#1e293b; }
    .ttl-entry-reached { color:#fff; background:#b45309; border-radius:4px; padding:1px 3px; }
    #ttl-zone-chart-edit { display:inline-flex; align-items:center; justify-content:center; width:42px; height:42px; padding:9px; color:#111827; background:#fb923c; border-color:#fdba74; }
    #ttl-zone-chart-edit:disabled { opacity:.5; cursor:not-allowed; }
    #ttl-zone-chart-edit svg { width:100%; height:100%; fill:none; stroke:currentColor; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-dialog { width:min(600px, calc(100vw - 40px)); max-height:80vh; box-sizing:border-box; color:#e2e8f0; background:#111827; border:1px solid #475569; border-radius:14px; }
    #ttl-order-risk-dialog { width:min(280px, calc(100vw - 40px)); height:150px; padding:0; position:fixed; }
    #ttl-order-risk-dialog label { position:absolute; inset:16px 16px auto; }
    #ttl-order-risk-dialog input { display:block; width:100%; margin-top:10px; }
    #ttl-order-risk-confirm { position:absolute; bottom:12px; left:16px; width:38px; height:34px; display:grid; place-items:center; padding:6px; }
    #ttl-order-risk-confirm svg { width:20px; height:20px; fill:none; stroke:currentColor; stroke-width:2.5; stroke-linecap:round; stroke-linejoin:round; }
    #ttl-panel-news, #ttl-panel-rules { width:min(900px, calc(100vw - 32px)); max-width:calc(100vw - 32px); max-height:85vh; font-size:.85rem; }
    #ttl-panel-news h2, #ttl-panel-rules h2 { font-size:1.1rem; }
    .ttl-dialog::backdrop { background:rgba(0,0,0,.65); }
    .ttl-dialog header { position:sticky; top:0; z-index:1; display:flex; direction:rtl; justify-content:space-between; align-items:center; background:#111827; }
    .ttl-dialog header:has(> .ttl-dialog-close) { min-height:32px; padding-left:38px; }
    .ttl-dialog header > .ttl-dialog-close { position:absolute; left:0; top:0; display:grid; place-items:center; width:30px; height:30px; padding:0; border-radius:50%; line-height:1; }
    .ttl-table-empty { display:grid; place-items:center; min-height:110px; color:#94a3b8; }
    .ttl-table-empty svg { width:38px; height:38px; fill:none; stroke:currentColor; stroke-width:1.6; stroke-linecap:round; stroke-linejoin:round; }
    .ttl-news-alert { margin:0 0 14px; padding:12px 14px; color:#fee2e2; background:rgba(127,29,29,.45); border:1px solid #ef4444; border-radius:9px; }
    .ttl-rules-placeholder p { margin:0 0 8px; }
    .ttl-rules-placeholder p:last-child { margin-bottom:0; }
    .ttl-rules-placeholder { background:transparent; border:0; padding:0; }
    .ttl-rule-group, .ttl-analysis-group { margin:12px 0; padding:14px; background:#172338; border:1px solid #334966; border-radius:10px; }
    #ttl-result-dialog #ttl-strategy-results { padding:0; margin:0; background:transparent; border:0; }
    #ttl-result-dialog .ttl-analysis-group details, #ttl-result-dialog .ttl-analysis-group details div { background:transparent; border:0; border-radius:0; box-shadow:none; padding:0; }
    .ttl-result-section, .ttl-result-section.is-collapsed { position:fixed; display:block; left:auto; right:calc(var(--ttl-price-width, 70px) + 16px); bottom:calc(var(--ttl-time-height, 0px) + 18px); width:auto; max-width:none; max-height:none; overflow:visible; padding:0; border:0; background:transparent; box-shadow:none; }
    .ttl-result-section .ttl-result-header, .ttl-result-section.is-collapsed .ttl-result-header { display:flex; gap:8px; }
    .ttl-result-section[hidden] { display:none; }
    .ttl-result-section .ttl-result-toggle, .ttl-result-section .ttl-compact-levels { display:none; }
    .ttl-rule-group h3, .ttl-analysis-group h3 { margin:0 0 10px; color:#93c5fd; font-size:1rem; }
    .ttl-rule-group p { padding:7px 0; border-bottom:1px solid #29384b; }
    .ttl-rule-group p:last-child { border:0; }
    @media(max-width:800px) { .ttl-chart-toolbar { display:flex; flex-wrap:wrap; } .ttl-timeframes { order:3; width:100%; } .ttl-drawing-controls { margin-inline-start:auto; } .ttl-result-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    @media(max-width:768px) {
        .ttl-dialog, #ttl-orders-dialog, #ttl-panel-news, #ttl-panel-rules { font-size:.75rem; padding:12px; }
        .ttl-dialog h2, #ttl-panel-news h2, #ttl-panel-rules h2 { font-size:.9rem; }
        .ttl-orders-summary { flex-wrap:nowrap; gap:6px; padding:8px 0; font-size:.7rem; }
        .ttl-orders-summary > * { min-width:0; }
        .ttl-orders-summary strong { white-space:nowrap; font-size:.7rem; flex-shrink:0; max-width:55%; overflow:hidden; text-overflow:ellipsis; }
        .ttl-orders-switch { min-width:0; }
        .ttl-orders-switch #ttl-exchange-label { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .ttl-orders-switch { gap:5px; white-space:nowrap; }
        .ttl-switch-track { width:36px; height:20px; }
        .ttl-switch-track::after { width:14px; height:14px; }
        .ttl-orders-switch input:checked + .ttl-switch-track::after { transform:translateX(16px); }
        .ttl-orders-tabs { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:4px; margin:10px 0; }
        .ttl-orders-tabs button { min-width:0; padding:7px 3px; font-size:.7rem; }
        .ttl-orders-table th, .ttl-orders-table td, .ttl-news-table th, .ttl-news-table td { padding:6px; font-size:.7rem; }
        .ttl-rule-group, .ttl-analysis-group { margin:7px 0; padding:8px; }
        .ttl-lines-list { left:4px; top:4px; gap:3px; }
        .ttl-line-item { gap:4px; padding:3px 4px; font-size:.65rem; }
        .ttl-line-select { gap:4px; font-size:.65rem; }
        .ttl-line-remove { width:20px; height:20px; }
        .ttl-line-remove svg { width:12px; height:12px; }
        .ttl-line-color { width:7px; height:7px; }
        .ttl-axis-countdown, .ttl-axis-cursor { font-size:12px; }
        .ttl-page { inset:0 0 60px; }
        .ttl-chart-toolbar { display:grid; grid-template-columns:repeat(6,minmax(0,1fr)); gap:6px; }
        .ttl-tabs { grid-column:1 / 4; grid-row:1; }
        .ttl-drawing-controls { grid-column:4 / 7; grid-row:1; justify-content:flex-end; margin:0; gap:6px; flex-wrap:nowrap; }
        .ttl-chart-controls > .ttl-market { grid-column:span 2; grid-row:2; }
        .ttl-market { min-width:0; width:100%; padding:6px 4px; font-size:.75rem; }
        .ttl-timeframes { display:none; }
        .ttl-timeframe-select { display:block; }
        .ttl-line-item:not(.is-candidate) { display:none; }
        .ttl-line-item[data-order-id] { display:flex; }
        .ttl-result-section { position:absolute; left:0; right:var(--ttl-price-width, 70px); bottom:calc(var(--ttl-time-height, 0px) + 8px); display:flex; align-items:center; gap:5px; max-width:none; max-height:30vh; padding:6px; font-size:.7rem; }
        .ttl-result-section[hidden] { display:none; }
        .ttl-result-header { flex:1; min-width:0; gap:5px; }
        .ttl-result-signal { font-size:1rem; }
        .ttl-result-info { padding:3px 5px; }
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
    @media(max-width:800px) { .ttl-result-section, .ttl-result-section.is-collapsed { position:fixed; left:auto; right:calc(var(--ttl-price-width, 70px) + 16px); bottom:calc(var(--ttl-time-height, 0px) + 72px); padding:0; border:0; background:transparent; box-shadow:none; } .ttl-result-section.is-collapsed .ttl-result-header { display:flex; } .ttl-result-section .ttl-result-toggle { display:none; } }
    @media(prefers-reduced-motion:reduce) { .ttl-tab-button.is-urgent { animation:none; } }
    .history-mobile { display:none; }
    .ttl-tab-button[hidden] { display:none; }
    .history-replay { position:absolute; top:8px; left:50%; transform:translateX(-50%); z-index:12; display:flex; align-items:center; gap:5px; direction:ltr; padding:5px; background:#0f172aeF; border:1px solid #334155; border-radius:8px; }
    .history-replay button, .history-replay input, .history-menu button, .history-menu select { background:#1e293b; color:#cbd5e1; border:1px solid #475569; border-radius:6px; padding:6px 8px; }
    .history-replay button, .history-menu button { cursor:pointer; }
    .history-replay input { width:70px; }
    .history-replay button { display:grid; place-items:center; }
    .history-replay button svg { width:18px; height:18px; fill:currentColor; }
    .history-menu { position:absolute; z-index:100; display:flex; flex-direction:column; gap:5px; min-width:190px; padding:8px; background:#0f172a; border:1px solid #475569; border-radius:8px; box-shadow:0 8px 28px #0008; }
    .history-menu[hidden] { display:none; }
    @media(max-width:800px) { .ttl-history-page { display:none; } .history-mobile { display:block; text-align:center; padding:40px; } }
</style>
@endpush

@section('content')
@if($historyMode)<div class="history-mobile">برای استفاده از این بخش با دسکتاپ وارد شوید.</div>@endif
<main class="ttl-page {{ $historyMode ? 'ttl-history-page' : '' }}" dir="rtl" @if($historyMode) id="history-page" data-data-url="{{ route('chart.history.data') }}" data-preview-url="{{ route('chart.data') }}" data-sessions-url="{{ route('chart.history.sessions') }}" data-store-url="{{ route('chart.history.store') }}" data-session-url="{{ url('/chart/history/sessions') }}" data-csrf="{{ csrf_token() }}" @endif>
    <section class="ttl-card ttl-main-card">
        <div class="ttl-chart-toolbar">
            <div class="ttl-tabs" role="group" aria-label="بخش‌های استراتژی">
                <button id="ttl-tab-news" class="ttl-tab-button" type="button" aria-haspopup="dialog" aria-controls="ttl-panel-news" aria-label="اخبار" title="اخبار">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 9h8M8 13h3M15 13h1M8 16h3M15 16h1"/></svg>
                    <span id="ttl-news-alert-mark" class="ttl-alert-mark" aria-hidden="true" hidden>!</span>
                </button>
                <button id="ttl-tab-rules" class="ttl-tab-button" type="button" aria-haspopup="dialog" aria-controls="ttl-panel-rules" aria-label="قوانین معامله" title="قوانین معامله" @if($historyMode) hidden @endif>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 6h12M8 12h12M8 18h12"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/></svg>
                </button>
            </div>
            <div id="ttl-chart-controls" class="ttl-chart-controls">
                <select id="ttl-market" class="ttl-market" aria-label="بازار">
                    @foreach($markets as $market)
                        <option value="{{ $market }}" {{ $market === 'ETHUSDT' ? 'selected' : '' }}>{{ $market }}</option>
                    @endforeach
                </select>
                @unless($historyMode)<select id="ttl-strategy" class="ttl-market" aria-label="استراتژی فعال">
                    @foreach($chartStrategies as $strategyNumber)
                        <option value="{{ $strategyNumber }}">استراتژی {{ $strategyNumber }}</option>
                    @endforeach
                </select>@endunless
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
                    @unless($historyMode)<div class="ttl-order-tool" id="ttl-order-tool"><button id="ttl-draw-order" type="button" title="رسم سفارش" aria-label="رسم سفارش"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v7H4zM4 13h16v7H4zM8 7h8M8 17h8"/></svg></button></div>@endunless
                </div>
            </div>
        </div>

        <section id="ttl-panel-chart" aria-label="چارت و نتیجه">
            <div class="ttl-chart-wrap" id="ttl-chart-wrap">
                <span id="ttl-candle-outage" class="ttl-status" data-kind="warning" role="status" aria-live="polite" hidden>دریافت کندل قطع است <span class="ttl-spinner" aria-hidden="true"></span></span>
                <span id="ttl-status" class="ttl-status" role="status" aria-live="polite"></span>
                @if($historyMode)
                <div class="history-replay" role="group" aria-label="کنترل بازپخش">
                    <button id="history-back" type="button" title="کندل قبلی" aria-label="کندل قبلی"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5v14L2 12zm11 0v14l-9-7z"/></svg></button><input id="history-rewind" type="number" inputmode="numeric" pattern="[0-9]*" min="0" step="1" value="0" aria-label="تعداد کندل‌های پنهان"><button id="history-next" type="button" title="کندل بعدی" aria-label="کندل بعدی"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 5v14l9-7zm11 0v14l9-7z"/></svg></button><button id="history-play" type="button" aria-label="پخش" title="پخش"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4v16l13-8z"/></svg></button><button id="history-slower" type="button" aria-label="کاهش سرعت">−</button><span id="history-speed" dir="ltr">1 CPS</span><button id="history-faster" type="button" aria-label="افزایش سرعت">+</button>
                </div>
                <div id="history-menu" class="history-menu" hidden><select id="history-sessions" aria-label="انتخاب سشن"><option value="">انتخاب سشن</option></select><button id="history-new" type="button">سشن جدید</button><button id="history-save" type="button">ذخیره سشن</button><button id="history-delete" type="button">حذف سشن</button></div>
                @endif
                <a id="ttl-history-link" class="ttl-history-link" href="{{ route('chart.history.index') }}" hidden>ادامه مشاهده در تاریخچه چارت</a>
                <div id="ttl-drawing-loading" class="ttl-drawing-loading" role="status" hidden><span class="ttl-spinner"></span> در حال ثبت محدوده…</div>
                <div id="ttl-chart"></div>
                <canvas id="ttl-drawing-layer" aria-label="لایهٔ رسم ترندلاین و محدودهٔ معامله"></canvas>
                <div id="ttl-independent-layer" class="ttl-independent-layer"></div>
                <div id="ttl-order-confirm-layer" class="ttl-order-confirm-layer"></div>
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

            @unless($historyMode)<section id="ttl-result-section" class="ttl-result-section" aria-label="نتیجهٔ معامله">
                <button id="ttl-result-toggle" class="ttl-result-toggle" type="button" aria-expanded="true" aria-controls="ttl-result-header ttl-compact-levels" aria-label="جمع کردن نتیجه استراتژی" title="جمع کردن نتیجه استراتژی"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>
                <div id="ttl-result-header" class="ttl-result-header"><strong id="ttl-result-side" class="ttl-result-signal" aria-live="polite">—</strong><button id="ttl-orders-open" class="ttl-result-info" type="button" aria-label="نمایش سفارش‌ها، اتصال صرافی قطع" title="سفارش‌ها · اتصال صرافی قطع"><svg class="ttl-orders-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 4h12v16H8zM4 7h2M4 12h2M4 17h2M11 8h6M11 12h6M11 16h4"/></svg><span id="ttl-exchange-status-icon" class="ttl-exchange-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 13a4 4 0 0 0 5.7 0l2.8-2.8a4 4 0 0 0-5.7-5.7L11 6.3M14 11a4 4 0 0 0-5.7 0L5.5 13.8a4 4 0 0 0 5.7 5.7l1.8-1.8M4 4l16 16"/></svg></span></button><button id="ttl-result-info" class="ttl-result-info" type="button" aria-label="اعتبار شکل‌ها" title="اعتبار شکل‌ها"><svg class="ttl-validity-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v5c0 5-3.4 8-8 10-4.6-2-8-5-8-10V6l8-3zM8.5 12l2.4 2.4 4.8-5"/></svg><span id="ttl-analysis-loading" class="ttl-spinner" role="status" aria-label="در حال بررسی اعتبار شکل‌ها" hidden></span></button></div>
                <div id="ttl-compact-levels" class="ttl-compact-levels" aria-live="polite"></div>
            </section>
            @endunless
            <dialog id="ttl-result-dialog" class="ttl-dialog" aria-label="اعتبار شکل‌ها">
                <header><button id="ttl-dialog-close" class="ttl-dialog-close" type="button" aria-label="بستن">✕</button></header>
                <p id="ttl-result-note" class="ttl-result-note"></p>
                <div id="ttl-strategy-results" class="ttl-result-note" aria-live="polite"></div>
            </dialog>
            <dialog id="ttl-order-risk-dialog" class="ttl-dialog" aria-label="ریسک سفارش"><label>ریسک: <output id="ttl-order-risk-value">۱</output>٪ <input id="ttl-order-risk" type="range" min="0.1" max="10" step="0.1" value="1"></label><button id="ttl-order-risk-confirm" type="button" class="ttl-dialog-close" aria-label="تأیید ریسک"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7"/></svg></button></dialog>
            <dialog id="ttl-order-score-dialog" class="ttl-dialog" aria-label="جزئیات امتیاز سفارش"><header><button id="ttl-order-score-close" type="button" class="ttl-dialog-close" aria-label="بستن">✕</button></header><div id="ttl-order-score-content"></div></dialog>
            <dialog id="ttl-order-gap-dialog" class="ttl-dialog" aria-label="هشدار سفارش"><header><button type="button" id="ttl-order-gap-cancel" class="ttl-dialog-close" aria-label="بستن">✕</button></header><p id="ttl-order-gap-message"></p><div class="ttl-gap-actions"><button type="button" id="ttl-order-gap-continue" class="ttl-dialog-close">ادامه سفارش</button><button type="button" id="ttl-order-gap-delete" class="ttl-dialog-close">حذف سفارش</button></div></dialog>
            <dialog id="ttl-orders-dialog" class="ttl-dialog" aria-label="سفارش‌ها">
                <header><button id="ttl-orders-close" class="ttl-dialog-close" type="button" aria-label="بستن">✕</button></header>
                <div class="ttl-orders-summary"><label class="ttl-orders-switch"><input id="ttl-exchange-switch" type="checkbox" role="switch" disabled><span class="ttl-switch-track" aria-hidden="true"></span><span id="ttl-exchange-label">اتصال صرافی</span></label><strong>موجودی: <bdi id="ttl-exchange-balance" dir="ltr">—</bdi></strong></div>
                <div id="ttl-exchange-confirm" class="ttl-exchange-confirm" hidden><span>اتصال چارت به صرافی فعال شود؟</span><button id="ttl-exchange-confirm-yes" type="button">تأیید</button><button id="ttl-exchange-confirm-no" type="button">انصراف</button></div>
                <p id="ttl-exchange-loading" class="ttl-exchange-loading" role="status" aria-live="polite" hidden><span class="ttl-spinner" aria-hidden="true"></span><span>در حال بررسی اتصال…</span></p>
                <p id="ttl-orders-error" role="status" hidden></p>
                <nav class="ttl-orders-tabs" role="tablist" aria-label="بخش‌های سفارش"><button type="button" role="tab" aria-selected="true" aria-controls="ttl-orders-reached">معاملات باز</button><button type="button" role="tab" aria-selected="false" aria-controls="ttl-orders-pending">سفارش‌های در انتظار</button><button type="button" role="tab" aria-selected="false" aria-controls="ttl-orders-history">تاریخچه سفارش‌ها</button><button type="button" role="tab" aria-selected="false" aria-controls="ttl-account-status">وضعیت حساب</button></nav>
                <section id="ttl-orders-reached" class="ttl-orders-table-wrap" role="tabpanel"></section>
                <section id="ttl-orders-pending" class="ttl-orders-table-wrap" role="tabpanel" hidden></section>
                <section id="ttl-orders-history" class="ttl-orders-table-wrap" role="tabpanel" hidden></section>
                <section id="ttl-account-status" class="ttl-orders-table-wrap" role="tabpanel" hidden></section>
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
<script src="{{ asset('js/chart-selection.js') }}"></script>
<script src="{{ asset('js/chart-toast.js') }}"></script>
@if($historyMode)
<script src="{{ asset('js/chart-history.js') }}"></script>
@else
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
        layout: { background: { type: 'solid', color: '#0f172a' }, textColor: '#cbd5e1', fontSize: window.matchMedia('(max-width: 768px)').matches ? 10 : 12 },
        grid: { vertLines: { color: '#1e293b' }, horzLines: { color: '#1e293b' } },
        crosshair: { mode: LightweightCharts.CrosshairMode.Normal, vertLine:{visible:false}, horzLine:{visible:false, labelVisible:false} },
        rightPriceScale: { borderColor: '#334155', scaleMargins: { top: 0.1, bottom: 0.1 } },
        timeScale: { borderColor: '#334155', timeVisible: true, secondsVisible: false, barSpacing: 6, rightOffset: 8, shiftVisibleRangeOnNewBar: false },
        localization: { locale: 'en-US' }
    });
    const series = chart.addCandlestickSeries({ upColor:'#26a69a', downColor:'#ef5350', borderUpColor:'#26a69a', borderDownColor:'#ef5350', wickUpColor:'#26a69a', wickDownColor:'#ef5350', lastValueVisible:false });
    window.matchMedia('(max-width: 768px)').addEventListener('change', event => chart.applyOptions({layout:{fontSize:event.matches ? 10 : 12}}));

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
        'محدوده معامله ورود، حد ضرر یا حد سود ندارد. سفارش مستقل رسم می‌شود و وقتی نقطه ورود آن در بخش باقی‌مانده محدوده باشد امتیاز محدوده را دریافت می‌کند.',
        'حد ضرر و حد سود روی شکل سفارش قرار دارند و همراه قیمت ورود قابل ویرایش‌اند.',
        'نتیجه برای نخستین محدوده معتبر در مسیر قیمت نمایش داده می‌شود؛ پس از عبور از آن، محدوده بعدی بررسی می‌شود. اگر محدوده خرید و فروش پیش رو باشند، نزدیک‌تر انتخاب می‌شود.',
        'با بسته‌شدن هر کندل، بخش نفوذشده محدوده از آن حذف می‌شود و فقط بخش باقی‌مانده به سفارش‌های بعدی امتیاز می‌دهد.',
        'برای کندلی که به نقطه ورود سفارش می‌رسد، امتیاز با بخش باقی‌مانده پیش از همان کندل بررسی می‌شود.',
        'اگر محدوده‌های معتبر کاملاً یا تا حدی هم‌پوشانی داشته باشند، امتیاز همه آن‌ها حساب می‌شود و امتیاز محدوده‌ای که ارتفاع کمتری دارد ۵۰٪ افزایش می‌یابد. امتیاز خرید و فروش از هم کم می‌شوند؛ ورودهای هر محدوده مستقل‌اند.',
        'از ۳۰ دقیقه قبل تا ۳۰ دقیقه بعد از خبر، خبر مهم ۳ امتیاز و خبر متوسط ۱ امتیاز کم می‌کند. برای خبرهای هم‌زمان فقط بیشترین اثر و برای زمان‌های متفاوت مجموع اثرها حساب می‌شود.',
        'پس از برخورد به حد ضرر، تا زمانی برابر دو برابر عرض محدوده، ۲ امتیاز ریسک کسر می‌شود. اگر چند اثر هم‌زمان باشند، این کسر فقط یک بار اعمال می‌شود.',
        'برای دو محدوده جدا و هم‌جهت در مسیر قیمت، اگر محدوده بعدی بلندتر باشد اولی ۲ امتیاز از دست می‌دهد و دومی ۲ امتیاز می‌گیرد؛ اگر کوتاه‌تر باشد این تغییر برای هرکدام یک امتیاز است. مسیر خرید به پایین و مسیر فروش به بالاست.',
        'نسبت سود به ضرر هر سفارش با احتساب کارمزد صرافی فعال برای امتیاز محاسبه می‌شود؛ نسبت نمایش‌داده‌شده روی شکل خام است.',
        'امتیازهای خرید و فروش با عوامل ریسک ترکیب می‌شوند. اگر قدرت نهایی به صفر یا کمتر برسد، سیگنال ورود نمایش داده نمی‌شود.'
        ,'هر محدوده را می‌توان تا لبه زمانی اولیه هنگام رسم یا آخرین کندل، هرکدام عقب‌تر باشد، جابه‌جا کرد؛ محدودیت‌های محدوده قفل‌شده و معامله فعال همچنان برقرارند.'
        ,'حجم هر سفارش از موجودی، ریسک، فاصله تا حد ضرر و کارمزد محاسبه می‌شود. پیش از پرشدن، تغییر حد ضرر حجم را بازحساب می‌کند؛ سفارش پرشده حجم ثابتی دارد.'
        ,'پردازش سفارش‌ها با بسته‌شدن کندل انجام می‌شود و امتیاز صفر سفارش در انتظار را تا افزایش مجدد امتیاز غیرفعال می‌کند.'
        ,'ریسک مؤثر هر سفارش با امتیاز آن تنظیم می‌شود: امتیاز ۱ تا ۵ به همان نسبت از ریسک انتخاب‌شده استفاده می‌کند. مجموع ریسک سفارش‌های خرید و فروش حداکثر ۳۰٪ است و امتیاز صفر سفارش در انتظار را غیرفعال می‌کند.'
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
                'ترتیب شروع خطوط از نخستین تماس معتبر سنجیده می‌شود و شیب آن‌ها باید به‌ترتیب بیشتر شود. خط دوم و سوم یا امتداد آن‌ها باید خط قبلی را در بخش ۱۰٪ تا ۹۰٪ طول مؤثر آن قطع کند.',
                'محدوده بین خط دوم و سوم بدون انتظار برای شکست خط سوم تشکیل می‌شود. وقتی قیمت در محدوده فعال باشد، ۳ امتیاز پایه می‌گیرد؛ اگر محدوده کاملاً داخل محدوده مخالف باشد، ۲ امتیاز دیگر هم می‌گیرد.',
                'اگر قیمت به ۲۰٪ نزدیک خط دوم برسد، محدوده منقضی و به رنگ خاکستری و هاشور نمایش داده می‌شود.',
                'با بسته‌شدن کندل تازه، اعتبار هر خط در همان صرافی و تایم‌فریم بررسی می‌شود. پس از ثبت محدوده معتبر، شکست بعدی خط سوم به‌تنهایی محدوده فعال را حذف نمی‌کند؛ شرایط دیگر ترکیب همچنان بررسی می‌شوند. شکست تأییدشده خط دوم پس از تشکیل محدوده باعث حذف خط سوم می‌شود.',
                'خطوط معتبر در تایم‌فریم تا ۱۵ دقیقه به‌ترتیب ۳۰، ۲۵ و ۲۰ کندل و در تایم‌فریم بالاتر ۲۰، ۱۵ و ۱۰ کندل جلوتر امتداد می‌یابند. خطی که از قبل بلندتر باشد کوتاه نمی‌شود.'
            ]],
            ['قوانین محدوده معامله', rules.slice(1, 9).concat(rules.slice(10, 13))],
            ['قوانین مشترک', [rules[0], rules[9], rules[13]]]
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
    let scoreOrdersContext = null;
    let pendingCandleScore = false;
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
    const shapeDrawnAt = new Map();
    const shapeDeletes = new Set();
    let selectedShapeId = null;
    let shapeEditBaseline = null;
    let candidateShapeIds = new Set();
    let dragState = null;
    let candleTimes = [];
    let analysisRequestId = 0;
    let pendingTimeframeValidation = null;
    let analysisRunning = null;
    let analysisPending = false;
    let analysisFailed = false;
    let scoreRefreshTimer = null;
    let linesRequestId = 0;
    let analysisZones = new Map();
    let orderTradeZones = new Map();
    let trendLineZones = [];
    let trendLineExtensions = {};
    let trendLineContacts = [];
    let trendLineQuality = new Map();
    let contactHitTargets = [];
    const pendingContactChanges = new Set();
    const contactKey = (contact, symbol = marketField.value, frame = timeframe, strategy = strategyField.value) => `${symbol}:${frame}:${strategy}:${contact.id}:${contact.time}`;
    let independentOrders = new Map();
    let candleOutageNotice = false;
    let chartConnectionTimer = null;
    let selectedIndependentOrder = null;
    let orderEditBaseline = null;
    let independentDrag = null;
    let independentRisk = null;
    const independentScores = new Map();
    const independentSaves = new Map();
    const independentDeletes = new Set();
    const independentScoreRequests = new Set();
    const independentScoreRetries = new Set();
    const defaultZoneRisk = @json(\App\Models\UserAccountSetting::getDefaultRisk(auth()->id(), (bool) (auth()->user()->getCurrentExchange()?->is_demo_active ?? false)));
    const independentLayer = document.getElementById('ttl-independent-layer');
    const orderConfirmLayer = document.getElementById('ttl-order-confirm-layer');
    const orderRiskDialog = document.getElementById('ttl-order-risk-dialog');
    const orderRiskInput = document.getElementById('ttl-order-risk');
    const orderScoreDialog = document.getElementById('ttl-order-score-dialog');
    const orderHeaders = {'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': @json(csrf_token())};
    const independentOrderUrl = @json(route('chart.independent-orders.store'));
    const independentUpdateTemplate = @json(route('chart.independent-orders.update', ['order' => '__ID__']));
    const independentDeleteTemplate = @json(route('chart.independent-orders.destroy', ['order' => '__ID__']));
    const orderScoreUrl = @json(route('chart.order-score'));
    document.getElementById('ttl-draw-order').addEventListener('click', event => {
        event.stopPropagation();
        if (defaultZoneRisk == null) orderRiskDialog.showModal();
        else { independentRisk = Number(defaultZoneRisk); setActiveTool('independent_order'); }
    });
    orderRiskInput.addEventListener('input', () => { document.getElementById('ttl-order-risk-value').textContent = orderRiskInput.value; });
    document.getElementById('ttl-order-risk-confirm').addEventListener('click', () => { independentRisk = Number(orderRiskInput.value); orderRiskDialog.close(); setActiveTool('independent_order'); });
    document.getElementById('ttl-order-score-close').addEventListener('click', () => orderScoreDialog.close());
    function orderPayload(order) {
        return {symbol:order.symbol, timeframe:order.state.timeframe, strategy:Number(order.state.strategy || 1), side:order.side,
            entry:Number(order.state.entries[0].price), stop_loss:Number(order.state.stop_loss), take_profit:Number(order.state.take_profit),
            start_time:Number(order.state.start_time), end_time:Number(order.state.end_time)};
    }
    function setIndependentOrders(orders) {
        const previous = independentOrders;
        independentOrders = new Map(orders.filter(order => order.state?.independent && !independentDeletes.has(Number(order.id))).map(order => {
            const id = Number(order.id);
            const current = independentSaves.has(id) || independentDrag?.id === id ? (previous.get(id) || order) : order;
            if (current.state.score_details && !independentScoreRequests.has(id)) independentScores.set(id, current.state.score_details);
            return [id, current];
        }));
        const outage = [...independentOrders.values()].some(order => Boolean(order.state.candle_outage));
        document.getElementById('ttl-candle-outage').hidden = !outage;
        candleOutageNotice=outage;
        renderOrderBullets();
    }
    async function removeIndependentOrder(id) {
        if (independentDeletes.has(id)) return;
        const pending=independentSaves.get(id);
        if (pending) {
            clearTimeout(pending.timer);
            pending.abortController?.abort();
            independentSaves.delete(id);
        }
        if (independentDrag?.id === id) independentDrag=null;
        independentDeletes.add(id); renderIndependentOrders();
        try {
            const response=await fetch(independentDeleteTemplate.replace('__ID__',id), {method:'DELETE',headers:orderHeaders});
            if (!response.ok) throw new Error();
            independentOrders.delete(id); independentScores.delete(id); selectedIndependentOrder=null; renderOrderBullets(); renderIndependentOrders(); scheduleScoreRefresh();
        } catch (_) { independentDeletes.delete(id); status.textContent='حذف سفارش انجام نشد.'; await refreshSimulatedOrders(); }
        finally { independentDeletes.delete(id); renderIndependentOrders(); }
    }
    function renderOrderBullets() {
        linesList.querySelectorAll('[data-order-id]').forEach(item => item.remove());
        let index=0;
        [...independentOrders.values()].sort((first, second) => Number(first.state.drawing_updated_at || 0) - Number(second.state.drawing_updated_at || 0) || Number(first.id) - Number(second.id)).forEach(order => {
            if (order.symbol !== marketField.value || order.state.exchange !== renderedTimeframe?.split('|')[0] || Number(order.state.strategy || 1) !== Number(strategyField.value)) return;
            const id=Number(order.id), item=document.createElement('div'); item.className='ttl-line-item'; item.dataset.orderId=id;
            const select=document.createElement('button'); select.type='button'; select.className='ttl-line-select';
            const mark=document.createElement('span'); mark.className='ttl-line-color'; mark.style.backgroundColor=order.side === 'buy' ? '#22c55e' : '#ef4444';
            if (independentSaves.has(id)) { mark.className='ttl-spinner'; mark.style.backgroundColor='transparent'; mark.title='در حال ذخیره تغییرات سفارش'; }
            const label=document.createElement('span'); label.textContent=`سفارش ${++index}`; select.append(mark,label);
            item.addEventListener('click', async () => { if (await deselectBeforeBullet()) return; setActiveTool(null); selectedShapeId=null; selectedIndependentOrder=id; drawShapes(); });
            const remove=document.createElement('button'); remove.type='button'; remove.className='ttl-line-remove'; remove.setAttribute('aria-label',`حذف ${label.textContent}`); remove.title=`حذف ${label.textContent}`;
            remove.disabled=independentDeletes.has(id);
            remove.innerHTML='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/></svg>';
            remove.addEventListener('pointerdown', event => { event.preventDefault(); event.stopPropagation(); removeIndependentOrder(id); });
            remove.addEventListener('click', event => { event.stopPropagation(); if (event.detail === 0) removeIndependentOrder(id); });
            item.append(select,remove); linesList.appendChild(item);
        });
    }
    async function refreshIndependentScores(onlyId = null) {
        const symbol = marketField.value, frame = timeframe, strategy = Number(strategyField.value);
        await Promise.all([...independentOrders.values()].filter(order => (onlyId === null || Number(order.id) === onlyId) && order.symbol === symbol && order.state.exchange === renderedTimeframe?.split('|')[0] && Number(order.state.strategy || 1) === strategy && !independentSaves.has(Number(order.id)) && independentDrag?.id !== Number(order.id)).map(async order => {
            const id = Number(order.id), payload = orderPayload(order), signature = JSON.stringify(payload);
            if (independentScoreRequests.has(id)) { independentScoreRetries.add(id); return; }
            independentScoreRequests.add(id);
            renderIndependentOrders();
            try {
                const revision = Number(order.state.score_revision || 0);
                const response = await fetch(orderScoreUrl, {method:'POST', headers:orderHeaders, body:JSON.stringify({...payload, order_id:id, score_revision:revision})});
                if (response.status === 409) {
                    const error = await response.json();
                    if (error.message === 'Order changed while calculating its score.') {
                        await refreshSimulatedOrders();
                        independentScoreRetries.add(id);
                        return;
                    }
                    throw new Error();
                }
                if (!response.ok) throw new Error();
                const result = await response.json();
                if (result.exchange === order.state.exchange && independentOrders.has(id) && JSON.stringify(orderPayload(independentOrders.get(id))) === signature && Number(independentOrders.get(id).state.score_revision || 0) === revision && !independentSaves.has(id) && !shapeSaves.size && !dragState && !independentDrag && result.order_state) {
                    independentOrders.get(id).state = result.order_state;
                    independentScores.set(id, result.data);
                }
            } catch (_) { independentScores.delete(id); }
            finally {
                independentScoreRequests.delete(id);
                if (independentScoreRetries.delete(id)) setTimeout(() => refreshIndependentScores(id), 0);
            }
        }));
        renderIndependentOrders();
    }
    function scheduleScoreRefresh() {
        clearTimeout(scoreRefreshTimer);
        scoreRefreshTimer=setTimeout(() => {
            if (shapeSaves.size || dragState || independentDrag || independentSaves.size) { scheduleScoreRefresh(); return; }
            refreshIndependentScores();
        }, 3000);
    }
    function showIndependentScore(order) {
        const content = document.getElementById('ttl-order-score-content');
        content.replaceChildren();
        const details = independentScores.get(Number(order.id));
        if (!details) { content.append(document.createTextNode('امتیاز به‌روز در دسترس نیست.')); orderScoreDialog.showModal(); return; }
        const grid = document.createElement('div'); grid.className = 'ttl-score-grid'; content.appendChild(grid);
        const card = (label, number) => { const row=document.createElement('div'); row.className='ttl-score-card'; row.append(document.createTextNode(label + ': ')); const value=document.createElement('bdi'); value.dir='ltr'; value.textContent=number; row.appendChild(value); grid.appendChild(row); };
        [['امتیاز', details.score], ['نسبت خام', Number(details.raw_ratio).toFixed(2)], ['نسبت با کارمزد', Number(details.fee_adjusted_ratio).toFixed(2)]].forEach(([label, number]) => card(label, number));
        const names = {trade_zone:'محدوده معامله', trend_zone:'سه ترندلاین', reward_risk:'نسبت سود به ضرر', news:'خبر'};
        (details.components || []).forEach(component => card(`${names[component.type] || component.type}${component.event ? ' · ' + component.event : ''}`, component.score));
        orderScoreDialog.showModal();
    }
    function showOrderGap(order) {
        const dialog=document.getElementById('ttl-order-gap-dialog'), gap=order.state.candle_gap;
        if (!gap && order.state.candle_outage) {
            document.getElementById('ttl-order-gap-message').textContent='دریافت کندل بیش از یک دقیقه متوقف شده است. سفارش تا برقراری دریافت کندل غیرفعال می‌ماند؛ پس از اتصال، کندل‌های ازدست‌رفته بررسی می‌شوند.';
            document.getElementById('ttl-order-gap-continue').disabled=true;
            const remove=document.getElementById('ttl-order-gap-delete'); remove.disabled=false;
            remove.onclick=async () => { dialog.close(); await removeIndependentOrder(Number(order.id)); };
            document.getElementById('ttl-order-gap-cancel').onclick=() => dialog.close();
            dialog.showModal(); return;
        }
        const wrongSide = !gap && order.state.wrong_side;
        document.getElementById('ttl-order-gap-message').textContent=wrongSide ? 'قیمت از سمت نامناسب به نقطه ورود رسیده و سفارش متوقف شده است. سفارش ادامه یابد یا حذف شود؟' : `کندل ${new Date(gap.time * 1000).toLocaleString('fa-IR')} در دسترس نیست و سفارش متوقف شده است. ادامه سفارش ممکن است رویدادهای آن کندل را ثبت نکند. سفارش ادامه یابد یا حذف شود؟`;
        const proceed=document.getElementById('ttl-order-gap-continue'), remove=document.getElementById('ttl-order-gap-delete');
        proceed.disabled=false; remove.disabled=false;
        proceed.onclick=async () => {
            proceed.disabled=true; remove.disabled=true;
            try {
                const response=await fetch(@json(url('/chart/simulated-orders')) + `/${order.id}/${wrongSide ? 'resume-wrong-side' : 'ignore-candle-gap'}`, {method:'POST', headers:orderHeaders, body:JSON.stringify({time:wrongSide ? wrongSide.time : gap.time})});
                if (!response.ok) throw new Error('ادامه سفارش ناموفق بود.');
                const data=await response.json(); setIndependentOrders(data.orders); drawShapes(); dialog.close(); simulatedSyncAt=0; await synchronizeSimulatedOrders();
            } catch (error) { status.textContent=error.message; proceed.disabled=false; remove.disabled=false; }
        };
        remove.onclick=async () => { dialog.close(); await removeIndependentOrder(Number(order.id)); };
        document.getElementById('ttl-order-gap-cancel').onclick=() => dialog.close();
        dialog.showModal();
    }
    function renderIndependentOrders() {
        independentLayer.replaceChildren();
        [...independentOrders.values()].sort((first, second) => Number(first.state.drawing_updated_at || 0) - Number(second.state.drawing_updated_at || 0) || Number(first.id) - Number(second.id)).forEach(order => {
            const state = order.state, id = Number(order.id), entry = state.entries?.[0];
            if (!entry || order.symbol !== marketField.value || state.exchange !== renderedTimeframe?.split('|')[0] || Number(state.strategy || 1) !== Number(strategyField.value)) return;
            const leftX = coordinateForTime(state.start_time), rightX = coordinateForTime(state.end_time);
            const entryY = series.priceToCoordinate(Number(entry.price)), stopY = series.priceToCoordinate(Number(state.stop_loss)), targetY = series.priceToCoordinate(Number(state.take_profit));
            if (![leftX, rightX, entryY, stopY, targetY].every(Number.isFinite)) return;
            const top = Math.min(stopY, targetY), bottom = Math.max(stopY, targetY), left = Math.min(leftX, rightX);
            const disabled = Boolean(state.candle_gap || state.candle_outage || state.wrong_side) || (entry.status === 'pending' && entry.score_disabled && Number(state.score) <= 0);
            const box = document.createElement('div'); box.className = 'ttl-independent-order' + (selectedIndependentOrder === id ? ' selected' : ''); box.dataset.orderId=id;
            box.style.cssText = `left:${left}px;top:${top}px;width:${Math.max(2, Math.abs(rightX-leftX))}px;height:${Math.max(2, bottom-top)}px`;
            if (selectedShapeId !== null) box.style.pointerEvents='none';
            const area = (first, second, color) => { const node=document.createElement('div'); node.className='ttl-independent-area'; node.style.cssText=`top:${Math.min(first,second)-top}px;height:${Math.abs(first-second)}px;background:${color}`; box.appendChild(node); };
            area(entryY, targetY, disabled ? 'rgba(148,163,184,.25)' : 'rgba(34,197,94,.3)'); area(entryY, stopY, disabled ? 'rgba(100,116,139,.3)' : 'rgba(239,68,68,.3)');
            if (disabled) { const icon=document.createElement('span'); icon.className='ttl-independent-disabled'; icon.textContent='⊘'; icon.title=state.candle_outage ? 'غیرفعال به دلیل قطع دریافت کندل' : state.candle_gap ? 'غیرفعال به دلیل کندل گم‌شده' : state.wrong_side ? 'غیرفعال به دلیل ورود از سمت نامناسب' : 'غیرفعال به دلیل امتیاز صفر'; icon.setAttribute('aria-label',icon.title); box.appendChild(icon); }
            const line=document.createElement('div'); line.className='ttl-independent-entry'; line.style.top=`${entryY-top}px`; box.appendChild(line);
            const label=document.createElement('span'); label.className='ttl-independent-label'; label.textContent=`${order.side.toUpperCase()} · R/R ${(Math.abs(Number(state.take_profit)-Number(entry.price))/Math.abs(Number(entry.price)-Number(state.stop_loss))).toFixed(2)} · ${Number(entry.quantity).toFixed(2)}`; box.appendChild(label);
            const badge=document.createElement('button'); badge.type='button'; badge.className='ttl-independent-control ttl-independent-score' + (state.candle_gap || state.candle_outage || state.wrong_side ? ' has-gap' : ''); badge.style.top=`${entryY-top}px`; badge.textContent=state.candle_gap || state.candle_outage || state.wrong_side ? '!' : (independentScoreRequests.has(id) ? '⌛' : (independentScores.has(id) ? String(independentScores.get(id).score) : '–'));
            const badgeSize=Math.max(16,Math.min(32,Math.min(Math.abs(rightX-leftX),bottom-top)*0.4)); badge.style.width=badge.style.height=`${badgeSize}px`; badge.style.fontSize=`${Math.max(8,badgeSize*0.44)}px`;
            badge.title='جزئیات امتیاز سفارش'; badge.setAttribute('aria-label', badge.title);
            if (selectedShapeId !== null) badge.style.pointerEvents='none';
            badge.addEventListener('pointerdown', event => event.stopPropagation());
            badge.addEventListener('click', async event => {
                event.stopPropagation();
                if (selectedIndependentOrder !== null && selectedIndependentOrder !== id) { await finishSelectedOrder(); drawShapes(); return; }
                if (state.candle_gap || state.candle_outage || state.wrong_side) showOrderGap(order); else showIndependentScore(order);
            }); box.appendChild(badge);
            box.addEventListener('click', event => { event.stopPropagation(); if (selectedIndependentOrder === id) renderIndependentOrders(); });
            box.addEventListener('pointerdown', event => {
                if (event.button !== 0 || event.target.closest('button')) return;
                const origin = valueAtPointer(event);
                if (!origin) return;
                event.preventDefault(); event.stopPropagation();
                if (selectedIndependentOrder !== null && selectedIndependentOrder !== id) {
                    finishSelectedOrder().then(() => drawShapes()); return;
                }
                if (selectedIndependentOrder === null) {
                    const winner = selectionCandidateAt(origin);
                    if (!winner) return;
                    if (winner.kind === 'shape') {
                        selectedShapeId=Number(winner.item.id); candidateShapeIds=new Set([selectedShapeId]); syncCanvasInput(); drawShapes(); return;
                    }
                    if (Number(winner.item.id) !== id) {
                        selectedIndependentOrder=Number(winner.item.id); drawShapes(); return;
                    }
                }
                selectedIndependentOrder=id; selectedShapeId=null;
                if (!orderEditBaseline || orderEditBaseline.id !== id) orderEditBaseline={id, state:structuredClone(state)};
                if (entry.status === 'pending') independentDrag={id, mode:'move', original:structuredClone(state), origin};
                else drawShapes();
            });
            if (selectedIndependentOrder === id) {
                const handle = (name, value, position, className) => { const node=document.createElement('button'); node.type='button'; node.className=`ttl-independent-control ${className}`; node.textContent=name; node.style.top=`${position-top}px`; node.addEventListener('pointerdown', event => { if (event.button !== 0) return; event.preventDefault(); event.stopPropagation(); if (!orderEditBaseline || orderEditBaseline.id !== id) orderEditBaseline={id, state:structuredClone(state)}; independentDrag={id, mode:value, original:structuredClone(state), origin:valueAtPointer(event)}; }); box.appendChild(node); };
                handle('TP','take_profit',targetY,'ttl-independent-level'); handle('SL','stop_loss',stopY,'ttl-independent-level'); handle('','width',entryY,'ttl-independent-width');
                const remove=document.createElement('button'); remove.type='button'; remove.className='ttl-independent-control ttl-independent-delete' + (independentDeletes.has(id) ? ' loading' : ''); remove.style.top='0px'; remove.textContent='✕'; remove.title='حذف سفارش'; remove.disabled=independentDeletes.has(id); remove.addEventListener('pointerdown', event => { event.preventDefault(); event.stopPropagation(); removeIndependentOrder(id); }); remove.addEventListener('click', event => { event.stopPropagation(); if (event.detail === 0) removeIndependentOrder(id); }); box.appendChild(remove);
            }
            independentLayer.appendChild(box);
        });
    }
    function withinOrderLeadTime(payload, nowSeconds = Date.now() / 1000) {
        const match = /^(\d+)([mhdw])$/i.exec(payload.timeframe || '');
        if (!match) return false;
        const duration = Number(match[1]) * {m:60, h:3600, d:86400, w:604800}[match[2].toLowerCase()];
        if (!duration) return false;
        const current = Math.floor(nowSeconds / duration) * duration;
        return Number(payload.start_time) <= current + (payload.timeframe.toLowerCase() === '1m' ? 5 : 3) * duration;
    }
    function shouldConfirmNearMarket(payload, currentPrice, nowSeconds = Date.now() / 1000) {
        const entry = Number(payload.entry), price = Number(currentPrice);
        if (!Number.isFinite(entry) || !Number.isFinite(price) || entry <= 0 || price <= 0) return false;
        const tolerance = Number.EPSILON * Math.max(entry, price) * 4;
        return Math.abs(entry - price) <= price * 0.001 + tolerance && withinOrderLeadTime(payload, nowSeconds);
    }
    function scheduleIndependentSave(order, original, confirmed = false) {
        const id=Number(order.id), pending=independentSaves.get(id) || {version:0, timer:null, running:false, due:false};
        clearTimeout(pending.timer);
        independentScores.delete(id);
        pending.version++; pending.due=false; pending.confirmed=confirmed; independentSaves.set(id,pending);
        pending.original ??= original;
        pending.timer=null;
        renderIndependentOrders(); renderOrderBullets();
        flushIndependentSave(order,pending);
    }
    async function flushIndependentSave(order,pending) {
        const id=Number(order.id);
        if (independentSaves.get(id) !== pending || independentDeletes.has(id)) return;
        pending.timer=null;
        if (pending.running) { pending.due=true; return; }
        if (pending.confirming) return;
        const currentPrice=Number(renderedCandles[renderedCandles.length-1]?.close);
        if (!pending.confirmed && pending.original && shouldConfirmNearMarket(orderPayload(order), currentPrice)) {
            pending.confirming=true;
            confirmNearMarketOrder(orderPayload(order), () => { pending.confirming=false; pending.confirmed=true; flushIndependentSave(order,pending); }, () => { pending.confirming=false; order.state=pending.original; order.side=pending.original.side; independentSaves.delete(id); renderOrderBullets(); renderIndependentOrders(); scheduleScoreRefresh(); });
            return;
        }
        const version=pending.version, payload=orderPayload(order);
        pending.running=true;
        pending.abortController=new AbortController();
        try {
            const response=await fetch(independentUpdateTemplate.replace('__ID__',id), {method:'PUT',headers:orderHeaders,body:JSON.stringify(payload),signal:pending.abortController.signal});
            const result=await response.json().catch(()=>({}));
            if (!response.ok) throw new Error(result.message || 'ذخیره سفارش انجام نشد.');
            pending.running=false;
            if (independentSaves.get(id) !== pending) return;
            if (version !== pending.version) { if (pending.due && !pending.timer) flushIndependentSave(order,pending); return; }
            if (independentDrag?.id === id) { pending.original=structuredClone(result.data); return; }
            order.state=result.data; independentSaves.delete(id); renderOrderBullets(); renderIndependentOrders(); scheduleScoreRefresh();
        } catch (error) {
            pending.running=false;
            if (independentSaves.get(id) !== pending) return;
            if (version !== pending.version) { if (pending.due && !pending.timer) flushIndependentSave(order,pending); return; }
            if (independentDrag?.id === id) independentDrag=null;
            independentSaves.delete(id); order.state=pending.original; order.side=order.state.side; orderEditBaseline=null; renderOrderBullets(); renderIndependentOrders(); status.textContent='ذخیره تغییرات سفارش ناموفق بود؛ سفارش به حالت قبل بازگشت.'; await refreshSimulatedOrders();
        }
    }
    async function finishSelectedOrder(nextId = null) {
        if (selectedIndependentOrder === null || selectedIndependentOrder === nextId) return true;
        const order=independentOrders.get(selectedIndependentOrder), pending=independentSaves.get(selectedIndependentOrder);
        if (order && pending) await flushIndependentSave(order,pending);
        if (pending && independentSaves.has(Number(order?.id))) return false;
        selectedIndependentOrder=null;
        return true;
    }
    async function deselectBeforeBullet() {
        if (selectedShapeId === null && selectedIndependentOrder === null) return false;
        if (!await finishSelectedOrder()) return true;
        selectedShapeId=null; candidateShapeIds.clear(); syncCanvasInput(); drawShapes();
        return true;
    }
    window.addEventListener('pointermove', event => {
        if (!independentDrag) return;
        const order=independentOrders.get(independentDrag.id), point=valueAtPointer(event); if (!order || !point) return;
        const state=order.state, entry=Number(state.entries[0].price), epsilon=Math.max(entry*0.000001,0.00000001);
        if (independentDrag.mode === 'move') {
            const original=independentDrag.original, latest=candleTimes[candleTimes.length-1];
            const earliest=Math.max(Number(original.consumed_until || 0), Math.min(Number(original.initial_start_time ?? original.start_time), Number.isFinite(latest) ? latest : Number(original.start_time)));
            const deltaTime=Math.max(earliest-Number(original.start_time), point.time-independentDrag.origin.time);
            const deltaPrice=point.price-independentDrag.origin.price;
            if (Math.min(Number(original.entries[0].price)+deltaPrice, Number(original.stop_loss)+deltaPrice, Number(original.take_profit)+deltaPrice)>0) {
                state.start_time=Number(original.start_time)+deltaTime; state.end_time=Number(original.end_time)+deltaTime;
                state.entries[0].price=Number(original.entries[0].price)+deltaPrice;
                state.stop_loss=Number(original.stop_loss)+deltaPrice; state.take_profit=Number(original.take_profit)+deltaPrice;
            }
        }
        if (independentDrag.mode === 'width') state.end_time=Math.max(Number(state.start_time)+1, point.time);
        if (independentDrag.mode === 'entry') { const delta=point.price-entry; if (Math.min(Number(state.stop_loss)+delta, Number(state.take_profit)+delta, point.price)>0) { state.entries[0].price=point.price; state.stop_loss=Number(state.stop_loss)+delta; state.take_profit=Number(state.take_profit)+delta; } }
        if (['stop_loss', 'take_profit'].includes(independentDrag.mode) && point.price > epsilon && Math.abs(point.price-entry) > epsilon) {
            const side = independentDrag.mode === 'take_profit' ? (point.price > entry ? 'buy' : 'sell') : (point.price < entry ? 'buy' : 'sell');
            const opposite = independentDrag.mode === 'take_profit' ? 'stop_loss' : 'take_profit';
            const reflected = 2 * entry - Number(state[opposite]);
            if (side === order.side || reflected > 0) {
                if (side !== order.side) state[opposite] = reflected;
                state[independentDrag.mode] = point.price;
                order.side = state.side = side;
            }
        }
        state.drawing_updated_at=Date.now();
        independentScores.delete(Number(order.id)); renderIndependentOrders(); event.preventDefault();
    }, {passive:false});
    ['pointerup','pointercancel'].forEach(type => window.addEventListener(type, () => { if (!independentDrag) return; const order=independentOrders.get(independentDrag.id), original=independentDrag.original; independentDrag=null; if (order) scheduleIndependentSave(order,original); }));
    document.addEventListener('pointerdown', event => {
        if (event.button !== 0) return;
        const targetOrder = event.target.closest('.ttl-independent-order');
        if (event.target.closest('.ttl-line-item')) return;
        if (selectedIndependentOrder !== null && Number(targetOrder?.dataset.orderId) !== selectedIndependentOrder && !orderScoreDialog.open) {
            const order=independentOrders.get(selectedIndependentOrder), pending=independentSaves.get(selectedIndependentOrder);
            if (order && pending) {
                event.preventDefault(); event.stopPropagation();
                finishSelectedOrder().then(() => renderIndependentOrders());
                return;
            }
            selectedIndependentOrder=null; renderIndependentOrders();
        }
    });
    let analysisCandleTime = null;
    const lineColors = ['#f59e0b', '#38bdf8', '#f472b6', '#a78bfa', '#34d399'];
    const resultDialog = document.getElementById('ttl-result-dialog');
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
    let exchangeState = null;
    let simulatedSnapshot = {balance:1000, orders:[], history:[]};
    let exchangeBusy = false;
    const openOrders = () => { ordersDialog.showModal(); refreshExchange(); refreshSimulatedOrders(); };
    ordersButton.addEventListener('click', openOrders);
    document.getElementById('ttl-orders-close').addEventListener('click', () => ordersDialog.close());
    ordersDialog.addEventListener('close', () => { exchangeConfirm.hidden = true; });
    ordersDialog.querySelectorAll('[role="tab"]').forEach(tab => tab.addEventListener('click', () => {
        ordersDialog.querySelectorAll('[role="tab"]').forEach(item => {
            const selected = item === tab;
            item.setAttribute('aria-selected', String(selected));
            document.getElementById(item.getAttribute('aria-controls')).hidden = !selected;
        });
    }));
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
        const displayedBalance = data.connected ? data.balance : simulatedSnapshot.balance;
        document.getElementById('ttl-exchange-balance').textContent = displayedBalance == null ? '—' : formatProfitLoss(displayedBalance) + ' USDT';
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
    const formatProfitLoss = value => {
        if (value === null || value === undefined || value === '' || !Number.isFinite(Number(value))) return '—';
        const formatted = Number(value).toFixed(2);
        return formatted === '-0.00' ? '0.00' : formatted;
    };
    function addNumber(parent, value, reached = false) {
        const number = document.createElement('span');
        number.className = reached ? 'ttl-number ttl-entry-reached' : 'ttl-number';
        number.textContent = value;
        parent.appendChild(number);
    }

    function emptyTableIcon() {
        const empty = document.createElement('div'); empty.className = 'ttl-table-empty';
        empty.setAttribute('role', 'img'); empty.setAttribute('aria-label', 'داده‌ای وجود ندارد');
        empty.innerHTML = '<svg viewBox="0 0 48 48" aria-hidden="true"><rect x="6" y="9" width="36" height="30" rx="4"/><path d="M6 16h36M14 25h5M29 25h5M16 33h16M10 6l28 36"/></svg>';
        return empty;
    }
    function renderOrderTable(id, headings, rows, options = {}) {
        const container = document.getElementById(id);
        container.replaceChildren();
        if (!rows.length) { container.appendChild(emptyTableIcon()); return; }
        const table = document.createElement('table'); table.className = 'ttl-orders-table';
        if (headings.length) {
            const header = table.createTHead().insertRow();
            headings.forEach(label => { const cell = document.createElement('th'); cell.scope = 'col'; cell.textContent = label; header.appendChild(cell); });
        }
        const body = table.createTBody();
        rows.forEach((values, rowIndex) => {
            const row = body.insertRow();
            values.forEach((value, columnIndex) => {
                const cell = row.insertCell();
                cell.textContent = value ?? '—';
                if ((id !== 'ttl-account-status' && (columnIndex === 0 || columnIndex === 3 || (columnIndex === 2 && id !== 'ttl-orders-history') || (columnIndex === 4 && id === 'ttl-orders-history'))) || (id === 'ttl-account-status' && columnIndex === 1 && [1, 4].includes(rowIndex))) {
                    cell.setAttribute('dir', 'ltr');
                }
                if (columnIndex === options.sideColumn && (value === 'خرید' || value === 'فروش')) cell.classList.add(value === 'خرید' ? 'ttl-positive' : 'ttl-negative');
                if (columnIndex === options.profitColumn || (options.profitRow === rowIndex && columnIndex === 1)) {
                    const amount = Number.parseFloat(value);
                    if (amount > 0) cell.classList.add('ttl-positive');
                    if (amount < 0) cell.classList.add('ttl-negative');
                }
            });
        });
        container.appendChild(table);
    }

    function renderOrdersPreview() {
        const open = [], pending = [];
        if (!exchangeState?.connected) {
            simulatedSnapshot.orders.forEach(order => (order.state.entries || []).forEach(entry => {
                const target = entry.status === 'filled' ? open : entry.status === 'pending' ? pending : null;
                if (target) target.push([order.symbol, order.side === 'buy' ? 'خرید' : 'فروش', Number(entry.quantity).toLocaleString('en-US', {maximumFractionDigits:8}), formatPrice(entry.price), entry.score_disabled ? 'غیرفعال' : 'فعال']);
            }));
        } else {
            (exchangeState.positions || []).forEach(position => {
                const side = String(position.side || position.positionSide || '').toLowerCase();
                open.push([position.symbol || '—', side === 'buy' || side === 'long' || (!side && Number(position.positionAmt) > 0) ? 'خرید' : 'فروش', Math.abs(Number(position.size ?? position.positionAmt ?? position.positionSize ?? position.availableAmt ?? 0)), position.avgPrice ?? position.entryPrice ?? position.avg_entry_price ?? '—', 'باز']);
            });
            (exchangeState.orders || []).forEach(order => pending.push([order.symbol || '—', String(order.side || '').toLowerCase() === 'buy' ? 'خرید' : 'فروش', order.qty ?? order.origQty ?? order.quantity ?? '—', order.price ?? order.triggerPrice ?? '—', 'در انتظار']));
        }
        renderOrderTable('ttl-orders-reached', ['بازار', 'جهت', 'حجم', 'قیمت ورود', 'وضعیت'], open, {sideColumn:1});
        renderOrderTable('ttl-orders-pending', ['بازار', 'جهت', 'حجم', 'قیمت ورود', 'وضعیت'], pending, {sideColumn:1});
        const history = simulatedSnapshot.history || [];
        renderOrderTable('ttl-orders-history', ['بازار', 'جهت', 'وضعیت', 'سود و زیان', 'زمان'], history.map(order => [order.symbol, order.side === 'buy' ? 'خرید' : 'فروش', order.status === 'cancelled' ? 'لغوشده' : order.status === 'expired' ? 'منقضی‌شده' : order.status === 'closed' ? 'بسته‌شده' : order.status, formatProfitLoss(order.state.realized_profit), order.updated_at]), {sideColumn:1, profitColumn:3});
        const realized = history.reduce((sum, order) => sum + Number(order.state.realized_profit || 0), 0);
        const balance = exchangeState?.connected ? exchangeState.balance : simulatedSnapshot.balance;
        renderOrderTable('ttl-account-status', [], [['نوع حساب', exchangeState?.connected ? 'صرافی' : 'شبیه‌سازی'], ['موجودی', balance == null ? '—' : `${formatProfitLoss(balance)} USDT`], ['معاملات باز', open.length], ['سفارش‌های در انتظار', pending.length], ['سود و زیان تحقق‌یافته شبیه‌سازی', `${formatProfitLoss(realized)} USDT`]], {profitRow:4});
    }

    async function refreshSimulatedOrders() {
        try {
            const response = await fetch(@json(route('chart.simulated-orders')), {headers:{Accept:'application/json'}, cache:'no-store'});
            if (!response.ok) throw new Error('load failed');
            const data = await response.json();
            simulatedSnapshot = data;
            setIndependentOrders(data.orders);
            renderOrdersPreview();
            renderShapes(shapes); drawShapes();
            if (!exchangeState?.connected) document.getElementById('ttl-exchange-balance').textContent = data.balance == null ? '—' : `${formatProfitLoss(data.balance)} USDT`;
            return true;
        } catch (_) {
            showExchangeError('دریافت حساب داخلی ناموفق بود.');
            return false;
        }
    }

    let simulatedSyncRunning = false;
    let simulatedSyncAt = 0;
    let previousOrderWarnings = '';
    async function synchronizeSimulatedOrders() {
        if (simulatedSyncRunning || Date.now() - simulatedSyncAt < 10000 || !marketField.value || !timeframe || dragState || shapeSaves.size) return;
        simulatedSyncRunning = true;
        simulatedSyncAt = Date.now();
        try {
            const response = await fetch(@json(route('chart.simulated-orders.synchronize')), {
                method:'POST', headers:{Accept:'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
                body:JSON.stringify({symbol:marketField.value, timeframe, strategy:Number(strategyField.value)})
            });
            if (!response.ok) throw new Error('به‌روزرسانی سفارش‌های داخلی ناموفق بود.');
            const data = await response.json();
            setIndependentOrders(data.orders);
            renderOrdersPreview();
            drawShapes();
            const warningKey = JSON.stringify(data.warnings || []);
            if (data.warnings?.length && !candleOutageNotice && warningKey !== previousOrderWarnings) status.textContent = 'بررسی برخی سفارش‌ها ناموفق بود؛ داده کندل و وضعیت سفارش را بررسی کنید.';
            previousOrderWarnings = warningKey;
            if (ordersDialog.open) refreshSimulatedOrders();
        } catch (error) { status.textContent = error.message; }
        finally { simulatedSyncRunning = false; }
    }

    strategyField.addEventListener('change', () => {
        renderStrategyRules();
        updateStrategyPresentation();
        analysisRequestId++;
        linesRequestId++;
        analysisZones.clear();
        orderTradeZones.clear();
        analysisCandleTime = null;
        linesLoaded = false;
        dragState = null;
        selectedShapeId = null;
        trendLineZones = [];
        trendLineExtensions = {};
        trendLineContacts = [];
        trendLineQuality.clear();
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
        return runAnalysis(!periodic);
    }

    function runAnalysis(refreshScore) {
        document.getElementById('ttl-analysis-loading').hidden = false;
        analysisFailed = false;
        analysisRunning = (async () => {
            do {
                analysisPending = false;
                await performAnalysis(refreshScore);
                refreshScore = analysisPending;
            } while (analysisPending);
        })().finally(() => {
            analysisRunning = null;
            document.getElementById('ttl-analysis-loading').hidden = true;
        });
        return analysisRunning;
    }

    async function performAnalysis(refreshScore) {
        const id = ++analysisRequestId;
        const symbol = marketField.value, frame = timeframe, strategyNumber = strategyField.value;
        const revalidation = pendingTimeframeValidation;
        if (!symbol) return;
        const note = document.getElementById('ttl-result-note');
        const list = document.getElementById('ttl-strategy-results');
        try {
            const params = new URLSearchParams({symbol, timeframe: frame, strategy: strategyNumber});
            if (revalidation && revalidation.symbol === symbol && revalidation.frame === frame && revalidation.strategy === strategyNumber) params.set('revalidate_lines', '1');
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
            orderTradeZones = new Map(data.strategies.flatMap(strategy => strategy.order_trade_zones || []).map(zone => [Number(zone.id), zone]));
            if (ordersDialog.open) renderOrdersPreview();
            trendLineZones = data.strategies.flatMap(strategy => strategy.trend_line_zones || []);
            trendLineExtensions = data.strategies[0]?.trend_line_extensions || {};
            trendLineContacts = data.strategies[0]?.trend_line_contacts || [];
            trendLineQuality = new Map(data.strategies.flatMap(strategy => strategy.trend_line_quality || []).map(line => [Number(line.id), line]));
            analysisCandleTime = data.strategies.find(strategy => strategy.latest_candle_time != null)?.latest_candle_time ?? null;
            if (refreshScore) scheduleScoreRefresh();
            if (analysisZones.get(Number(selectedShapeId))?.expired) {
                const dragged = shapes.find(shape => Number(shape.id) === dragState?.id);
                if (dragged) Object.assign(dragged, dragState.initial);
                dragState = null; selectedShapeId = null;
            }
            renderShapes(shapes);
            if (!activeStrategyOptions().show_result) return;
            const signal = document.getElementById('ttl-result-side');
            signal.textContent = 'اعتبار شکل‌ها';
            signal.dataset.side = '';
            signal.setAttribute('aria-label', 'اعتبار شکل‌ها');
            const levels = document.getElementById('ttl-compact-levels');
            levels.replaceChildren();
            note.replaceChildren();
            list.replaceChildren();
            data.strategies.forEach(strategy => {
                if (!(strategy.trend_line_quality?.length || strategy.trend_line_diagnostics || strategy.zones?.length)) return;
                const qualitySection = document.createElement('section');
                qualitySection.className = 'ttl-analysis-group';
                (strategy.trend_line_quality || []).forEach(line => {
                    const detail = document.createElement('p');
                    const index = shapes.findIndex(shape => Number(shape.id) === Number(line.id));
                    detail.append('اعتبار ترند لاین '); addNumber(detail, index >= 0 ? index + 1 : line.id);
                    const lineState = trendLineState(line);
                    detail.append(lineState === 'valid' ? ' - معتبر' : lineState === 'invalid' ? ' - نامعتبر' : ' - عادی');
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
                            check(group, combination.second_intersection, 'تقاطع خط دوم یا امتداد آن در بخش ۱۰٪ تا ۹۰٪ خط اول');
                            check(group, combination.third_intersection, 'تقاطع خط سوم یا امتداد آن در بخش ۱۰٪ تا ۹۰٪ خط دوم');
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
                    const detail = document.createElement('p');
                    const index = shapes.findIndex(shape => Number(shape.id) === Number(zone.id));
                    const state = zone.expired ? 'منقضی' : (zone.in_analysis_range ? 'در بازه بررسی' : 'خارج از بازه بررسی');
                    detail.textContent = `محدوده معامله ${index >= 0 ? index + 1 : zone.id}: ${state}`;
                    list.appendChild(detail);
                });
            });
        } catch (_) {
            if (id !== analysisRequestId) return;
            analysisFailed = true;
            analysisZones.clear();
            orderTradeZones.clear();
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
        if (tool) orderConfirmLayer.replaceChildren();
        activeTool = tool;
        independentLayer.classList.toggle('is-drawing', !!tool);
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
    wrapper.addEventListener('pointerdown', event => {
        if (event.button !== 2 || activeTool) return;
        if (shapeEditBaseline && selectedShapeId === shapeEditBaseline.id) {
            event.preventDefault(); event.stopPropagation();
            const shape=shapes.find(item => Number(item.id) === shapeEditBaseline.id);
            dragState=null;
            if (shape) { Object.assign(shape, shapeEditBaseline.shape); scheduleShapeSave(shape); }
            shapeEditBaseline=null; selectedShapeId=null; candidateShapeIds.clear(); syncCanvasInput(); drawShapes();
        } else if (orderEditBaseline && selectedIndependentOrder === orderEditBaseline.id) {
            event.preventDefault(); event.stopPropagation();
            const order=independentOrders.get(orderEditBaseline.id);
            independentDrag=null;
            if (order) {
                const previous=structuredClone(order.state);
                order.state=orderEditBaseline.state; order.side=order.state.side;
                scheduleIndependentSave(order, previous, true);
            }
            orderEditBaseline=null; selectedIndependentOrder=null; drawShapes();
        }
    }, true);
    wrapper.addEventListener('contextmenu', event => {
        event.preventDefault();
        if (activeTool) {
            setActiveTool(null);
            return;
        }
        if (dragState) {
            const shape = shapes.find(item => Number(item.id) === dragState.id);
            if (shape) Object.assign(shape, dragState.initial);
            dragState = null;
            drawShapes();
            return;
        }
        if (independentDrag) {
            const order = independentOrders.get(independentDrag.id);
            if (order) { order.state = independentDrag.original; order.side = order.state.side; }
            independentDrag = null;
            renderIndependentOrders();
            return;
        }
        if (event.target !== canvas && !el.contains(event.target)) return;
    }, true);
    document.addEventListener('keydown', event => {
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

    function trendLineState(quality) {
        if (!quality) return 'normal';
        if (quality.stopped_at != null) return 'invalid';
        const invalid = (quality.contact_points || []).filter(point => point.valid === false && !point.ignored && point.actual_contact !== false).length;
        if (Number(quality.contacts || 0) + invalid <= 1) return 'normal';
        if (invalid || quality.has_invalid_contacts) return 'invalid';
        return quality.valid ? 'valid' : 'normal';
    }

    function shapeColor(shape, index) {
        if (shape.shape_type === 'trade_zone') return zoneColor(analysisZones.get(Number(shape.id)));
        if (shape.shape_type !== 'trendline') return lineColors[index % lineColors.length];
        const quality = trendLineQuality.get(Number(shape.id));
        const state = trendLineState(quality);
        if (state === 'valid') return '#38bdf8';
        if (state === 'invalid') return '#ef4444';
        return '#475569';
    }

    function renderSelectedHandles() {
        const layer = document.getElementById('ttl-handle-layer');
        layer.replaceChildren();
        const index = shapes.findIndex(item => Number(item.id) === Number(selectedShapeId));
        if (index < 0 || activeTool || shapeDeletes.has(Number(selectedShapeId))) return;
        const shape = shapes[index];
        if (usesGoldenZones() && shape.shape_type === 'trade_zone' && (!analysisZones.has(Number(shape.id)) || analysisZones.get(Number(shape.id)).expired)) return;
        const start = pointFor(shape, false), end = pointFor(shape, true), geometry = shapeGeometry(shape);
        if (!start || !end || !geometry) return;
        const color = shapeColor(shape, index);
        const handles = [{...start, mode:'start', color}, {...end, mode:'end', color}];
        if (shape.shape_type === 'trade_zone') {
            handles.push(
                {x:start.x, y:end.y, mode:'start-time-end-price', color},
                {x:end.x, y:start.y, mode:'end-time-start-price', color},
                {x:(start.x + end.x) / 2, y:start.y, mode:'start-price', color},
                {x:(start.x + end.x) / 2, y:end.y, mode:'end-price', color},
                {x:start.x, y:(start.y + end.y) / 2, mode:'start-time', color},
                {x:end.x, y:(start.y + end.y) / 2, mode:'end-time', color}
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
    function drawShapes() {
        if (!ctx) return;
        if (shapeEditBaseline && selectedShapeId !== shapeEditBaseline.id) shapeEditBaseline=null;
        if (orderEditBaseline && selectedIndependentOrder !== orderEditBaseline.id) orderEditBaseline=null;
        renderIndependentOrders();
        renderSelectedHandles();
        linesList.querySelectorAll('.ttl-line-item').forEach(item => {
            if (item.dataset.orderId) { item.classList.toggle('is-selected', Number(item.dataset.orderId) === selectedIndependentOrder); return; }
            const id = Number(item.dataset.shapeId);
            item.classList.toggle('is-selected', selectedShapeId !== null && id === Number(selectedShapeId));
            item.classList.toggle('is-candidate', candidateShapeIds.has(id) || (selectedShapeId !== null && id === Number(selectedShapeId)));
        });
        const ratio = window.devicePixelRatio || 1;
        const plotWidth = chart.timeScale().width();
        const priceWidth = Math.max(0, el.clientWidth - plotWidth);
        const timeHeight = chart.timeScale().height();
        canvas.style.clipPath = `inset(0 ${priceWidth}px ${timeHeight}px 0)`;
        independentLayer.style.clipPath = `inset(0 ${priceWidth}px ${timeHeight}px 0)`;
        orderConfirmLayer.style.clipPath = `inset(0 ${priceWidth}px ${timeHeight}px 0)`;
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

        shapes.forEach((shape, index) => {
            const geometry = shapeGeometry(shape);
            if (!geometry) return;
            const { start, end } = geometry;
            const color = shapeColor(shape, index);
            if (shape.shape_type === 'trade_zone') {
                const left = Math.min(start.x, end.x), top = Math.min(start.y, end.y);
                const width = Math.abs(end.x - start.x), height = Math.abs(end.y - start.y);
                const zone = analysisZones.get(Number(shape.id));
                const zoneStroke = zoneColor(zone);
                const remaining = orderTradeZones.get(Number(shape.id));
                const direction = remaining?.direction || remaining?.preview_direction;
                const fill = direction === 'buy' ? '34, 197, 94' : direction === 'sell' ? '239, 68, 68' : '148, 163, 184';
                ctx.fillStyle = `rgba(${fill}, ${shape.id === selectedShapeId ? 0.22 : 0.14})`;
                ctx.strokeStyle = zoneStroke; ctx.lineWidth = shape.id === selectedShapeId ? 3 : 2.5;
                const oldLower=Number(remaining?.lower), oldUpper=Number(remaining?.upper);
                const newLower=Math.min(Number(shape.start_price),Number(shape.end_price)), newUpper=Math.max(Number(shape.start_price),Number(shape.end_price));
                const projectPrice = price => oldUpper > oldLower ? newLower + (Number(price)-oldLower)*(newUpper-newLower)/(oldUpper-oldLower) : Number(price);
                const remainingTop = remaining ? series.priceToCoordinate(projectPrice(remaining.remaining_upper)) : top;
                const remainingBottom = remaining ? series.priceToCoordinate(projectPrice(remaining.remaining_lower)) : top + height;
                if (!remaining || (!remaining.history_incomplete && Number.isFinite(remainingTop) && Number.isFinite(remainingBottom) && remainingBottom > remainingTop)) ctx.fillRect(left, remainingTop, width, remainingBottom - remainingTop);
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
            } else {
                ctx.strokeStyle = color; ctx.lineWidth = shape.id === selectedShapeId ? 4 : 3;
                const anchors = orderedAnchors(shape);
                const drawnEnd = shape.shape_type === 'trendline' ? pointAt(anchors.endTime, anchors.endPrice) : end;
                ctx.beginPath(); ctx.moveTo(start.x, start.y); ctx.lineTo(drawnEnd?.x ?? end.x, drawnEnd?.y ?? end.y);
                if (shape.shape_type === 'dashed_line') ctx.setLineDash([8, 6]);
                ctx.stroke(); ctx.setLineDash([]);
                if (shape.shape_type === 'trendline' && drawnEnd && Number(trendLineExtensions[shape.id] || 0) > anchors.endTime) {
                    ctx.beginPath(); ctx.moveTo(drawnEnd.x, drawnEnd.y); ctx.lineTo(end.x, end.y);
                    ctx.setLineDash([8, 6]); ctx.stroke(); ctx.setLineDash([]);
                }
                if (shape.id === selectedShapeId) {
                    const firstAnchor = pointFor(shape, false), secondAnchor = pointFor(shape, true);
                    if (firstAnchor) drawAnchor(firstAnchor, color, 6);
                    if (secondAnchor) drawAnchor(secondAnchor, color, 6);
                }
            }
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
                if (activeTool === 'independent_order') {
                    const targetY = endY, stopY = 2 * startY - targetY;
                    const left = Math.min(startX, endX), width = Math.abs(endX - startX);
                    ctx.fillStyle = 'rgba(34,197,94,.3)'; ctx.fillRect(left, Math.min(startY,targetY), width, Math.abs(startY-targetY));
                    ctx.fillStyle = 'rgba(239,68,68,.3)'; ctx.fillRect(left, Math.min(startY,stopY), width, Math.abs(startY-stopY));
                    ctx.strokeStyle = '#94a3b8'; ctx.lineWidth = 1; ctx.strokeRect(left, Math.min(targetY,stopY), width, Math.abs(targetY-stopY));
                    ctx.beginPath(); ctx.moveTo(left,startY); ctx.lineTo(left+width,startY); ctx.strokeStyle='#f8fafc'; ctx.lineWidth=2; ctx.stroke();
                } else if (activeTool === 'trade_zone') {
                    ctx.fillStyle = 'rgba(34, 197, 94, 0.12)';
                    ctx.fillRect(Math.min(startX, endX), Math.min(startY, endY), Math.abs(endX - startX), Math.abs(endY - startY));
                    ctx.strokeStyle = '#22c55e';
                    ctx.setLineDash([6, 4]); ctx.lineWidth = 2.5;
                    ctx.strokeRect(Math.min(startX, endX), Math.min(startY, endY), Math.abs(endX - startX), Math.abs(endY - startY));
                    ctx.setLineDash([]);
                } else {
                    ctx.beginPath(); ctx.moveTo(startX, startY); ctx.lineTo(endX, endY);
                    ctx.strokeStyle = activeTool === 'trendline' ? '#a78bfa' : lineColors[shapes.length % lineColors.length];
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
            const color = shapeColor(shape, index);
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
            item.addEventListener('click', async () => {
                if (usesGoldenZones() && shape.shape_type === 'trade_zone' && (!zone || zone.expired)) return;
                if (await deselectBeforeBullet()) return;
                const candidates = new Set(candidateShapeIds);
                setActiveTool(null);
                candidateShapeIds = candidates;
                candidateShapeIds.add(Number(shape.id));
                selectedShapeId = Number(shape.id);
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
                linesRequestId++;
                renderShapes(shapes);
                try {
                    if (pending?.running) await pending.running;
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
                    if (strategy !== strategyField.value || symbol !== marketField.value) return;
                    renderShapes(shapes.filter(item => Number(item.id) !== Number(shape.id)));
                    if (shape.shape_type !== 'dashed_line') refreshAnalysis();
                    else scheduleScoreRefresh();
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
            }
            item.append(remove); linesList.appendChild(item);
        });
        renderOrderBullets(); syncCanvasInput(); drawShapes();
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
        shapeDrawnAt.set(Number(result.id), Date.now());
        selectedShapeId = Number(result.id);
        await loadTrendLines();
        if (shapeType !== 'dashed_line') refreshAnalysis();
        else scheduleScoreRefresh();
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

    function shapePriority(shape) {
        return Math.max(Number(shape.drawing_updated_at || 0), Number(shapeDrawnAt.get(Number(shape.id)) || 0));
    }

    function selectionCandidateAt(point) {
        const candidates = shapesAt(point).map(shape => {
            const geometry = shapeGeometry(shape);
            const width = Math.abs(geometry.end.x - geometry.start.x), height = Math.abs(geometry.end.y - geometry.start.y);
            const area = shape.shape_type === 'trade_zone' ? width * height : Math.hypot(width, height) * 24;
            return {kind:'shape', item:shape, area:Math.max(1, area), updatedAt:shapePriority(shape), key:`shape:${shape.id}`};
        });
        independentOrders.forEach(order => {
            const state=order.state, entry=state.entries?.[0];
            if (!entry || order.symbol !== marketField.value || state.exchange !== renderedTimeframe?.split('|')[0] || Number(state.strategy || 1) !== Number(strategyField.value)) return;
            const firstX=coordinateForTime(state.start_time), lastX=coordinateForTime(state.end_time);
            const firstY=series.priceToCoordinate(Number(state.stop_loss)), lastY=series.priceToCoordinate(Number(state.take_profit));
            if (![firstX,lastX,firstY,lastY].every(Number.isFinite)) return;
            const width=Math.abs(lastX-firstX), height=Math.abs(lastY-firstY);
            if (point.x < Math.min(firstX,lastX) || point.x > Math.max(firstX,lastX) || point.y < Math.min(firstY,lastY) || point.y > Math.max(firstY,lastY)) return;
            candidates.push({kind:'order', item:order, area:Math.max(1,width*height), updatedAt:Number(state.drawing_updated_at || 0), key:`order:${order.id}`});
        });
        return window.selectChartCandidate(candidates);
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

    function submitDrawnOrder(payload) {
        status.textContent='در حال ثبت سفارش…';
        fetch(independentOrderUrl,{method:'POST',headers:orderHeaders,body:JSON.stringify(payload)})
            .then(async response => { const result=await response.json(); if (!response.ok) throw new Error(result.message || 'ثبت سفارش انجام نشد.'); return result; })
            .then(async result => { selectedIndependentOrder=Number(result.data.id); await refreshSimulatedOrders(); scheduleScoreRefresh(); status.textContent='سفارش ثبت شد.'; })
            .catch(error => { status.textContent=error.message; });
    }

    function confirmNearMarketOrder(payload, onAccept = () => submitDrawnOrder(payload), onCancel = () => {}) {
        orderConfirmLayer.replaceChildren();
        const context = {symbol:marketField.value, timeframe, strategy:Number(strategyField.value)};
        const left=coordinateForTime(payload.start_time), right=coordinateForTime(payload.end_time);
        const entryY=series.priceToCoordinate(payload.entry), targetY=series.priceToCoordinate(payload.take_profit), stopY=series.priceToCoordinate(payload.stop_loss);
        if (![left,right,entryY,targetY,stopY].every(Number.isFinite)) { status.textContent='نمایش سفارش ممکن نیست.'; onCancel(); return; }
        const box=document.createElement('div'); box.className='ttl-independent-order';
        const top=Math.min(targetY,stopY), width=Math.max(2,Math.abs(right-left));
        box.style.cssText=`left:${Math.min(left,right)}px;top:${top}px;width:${width}px;height:${Math.max(2,Math.abs(targetY-stopY))}px;pointer-events:none`;
        const area=(end,color) => { const node=document.createElement('div'); node.className='ttl-independent-area'; node.style.cssText=`top:${Math.min(entryY,end)-top}px;height:${Math.abs(entryY-end)}px;background:${color}`; box.appendChild(node); };
        area(targetY,'rgba(34,197,94,.3)'); area(stopY,'rgba(239,68,68,.3)');
        const confirm=document.createElement('div'); confirm.className='ttl-order-confirm'; confirm.style.cssText=`left:${Math.max(0,Math.min(chart.timeScale().width()-90,Math.min(left,right)))}px;top:${Math.max(0,Math.min(el.clientHeight-chart.timeScale().height()-45,entryY-20))}px`;
        const accept=document.createElement('button'); accept.type='button'; accept.title='تأیید ثبت سفارش'; accept.setAttribute('aria-label',accept.title); accept.innerHTML='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7"/></svg>';
        const cancel=document.createElement('button'); cancel.type='button'; cancel.title='انصراف از ثبت سفارش'; cancel.setAttribute('aria-label',cancel.title); cancel.innerHTML='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
        accept.addEventListener('click',event => { event.stopPropagation(); orderConfirmLayer.replaceChildren(); if (marketField.value !== context.symbol || timeframe !== context.timeframe || Number(strategyField.value) !== context.strategy) { status.textContent='بازار یا تایم‌فریم تغییر کرده است.'; onCancel(); return; } onAccept(); });
        cancel.addEventListener('click',event => { event.stopPropagation(); orderConfirmLayer.replaceChildren(); onCancel(); status.textContent='ثبت سفارش لغو شد.'; });
        confirm.append(accept,cancel); orderConfirmLayer.append(box,confirm);
        status.textContent='قیمت ورود به قیمت فعلی نزدیک است؛ ثبت سفارش را تأیید کنید.';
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

        if (activeTool === 'independent_order' && (!candleTimes.length || point.time < candleTimes[candleTimes.length-1])) {
            status.textContent = 'سفارش را روی کندل جاری یا در آینده رسم کنید.';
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
        if (shapeType === 'independent_order') {
            const distance = Math.abs(first.price - point.price), start = Math.min(first.time, point.time), end = Math.max(first.time, point.time);
            const side = point.price > first.price ? 'buy' : 'sell';
            const stop = 2 * first.price - point.price;
            const target = point.price;
            if (distance <= 0 || stop <= 0 || target <= 0 || (candleTimes.length && end <= candleTimes[candleTimes.length-1])) { status.textContent='عرض سفارش باید به آینده برسد و سطوح آن معتبر باشند.'; return; }
            const payload={symbol:marketField.value, timeframe, strategy:Number(strategyField.value), side, risk:independentRisk, entry:first.price, stop_loss:stop, take_profit:target, start_time:start, end_time:end};
            setActiveTool(null);
            const latestPrice=Number(renderedCandles[renderedCandles.length-1]?.close);
            if (!Number.isFinite(latestPrice) || latestPrice <= 0) { status.textContent='قیمت فعلی در دسترس نیست.'; return; }
            if (shouldConfirmNearMarket(payload, latestPrice)) confirmNearMarketOrder(payload);
            else submitDrawnOrder(payload);
            return;
        }
        if (shapeType === 'trade_zone') {
            const latest = candleTimes[candleTimes.length - 1];
            if (Math.max(first.time, point.time) <= latest) { status.textContent = 'محدوده باید بخشی بعد از آخرین کندل داشته باشد.'; return; }
            first = {...first, time:Math.max(first.time, latest)};
            point.time = Math.max(point.time, latest);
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

    async function persistShape(shape, context) {
        const response = await fetch(updateUrlTemplate.replace('__ID__', encodeURIComponent(String(shape.id))), {
            method: 'PUT',
            headers: { 'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: JSON.stringify({
                shape_type: shape.shape_type,
                timeframe: context.timeframe,
                strategy: context.strategy,
                auto_extend: !!shape.auto_extend,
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
        return result;
    }

    function scheduleShapeSave(shape) {
        const id = Number(shape.id);
        if (shapeDeletes.has(id)) return;
        shapeDrawnAt.set(id, Date.now());
        independentScores.clear();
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
        scheduleScoreRefresh();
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
        if (failed) {
            shapeDrawnAt.delete(id);
            status.textContent = failureMessage || 'ذخیره تغییرات شکل انجام نشد.';
        }
        await loadTrendLines(true);
        if (!failed && shape.shape_type !== 'dashed_line') {
            await refreshAnalysis();
            if (!shapeSaves.has(id) && dragState?.id !== id) drawShapes();
        }
    }

    function handleCanvasPointerDown(event, forcedMode = null) {
        if (event.pointerType === 'mouse' && event.button !== 0) return;
        const point = valueAtPointer(event);
        if (!point) return;

        const shape = shapes.find(item => Number(item.id) === Number(selectedShapeId));
        if (!shape) { if (toggleContactAt(point)) { event.preventDefault(); event.stopPropagation(); } return; }
        if (shapeDeletes.has(Number(shape.id))) return;
        if (usesGoldenZones() && shape.shape_type === 'trade_zone' && (!analysisZones.has(Number(shape.id)) || analysisZones.get(Number(shape.id)).expired)) return;
        const start = pointFor(shape, false), end = pointFor(shape, true);
        if (!start || !end) return;
        let mode = forcedMode;
        const geometry = shapeGeometry(shape);
        if (!mode) {
        if (distance(point, start) <= 12) mode = 'start';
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
        if (!shapeEditBaseline || shapeEditBaseline.id !== Number(shape.id)) shapeEditBaseline={id:Number(shape.id), shape:{...shape}};
        if (shape.shape_type === 'trade_zone' && shape.auto_extend && candleTimes.length) {
            shape.end_time = Math.max(Number(shape.end_time), candleTimes[candleTimes.length - 1]);
        }
        event.preventDefault();
        canvas.setPointerCapture(event.pointerId);
        dragState = {
            id: Number(shape.id), mode,
            origin: { time: point.time, price: point.price },
            initial: { start_time: Number(shape.start_time), start_price: Number(shape.start_price), end_time: Number(shape.end_time), end_price: Number(shape.end_price), auto_extend: shape.auto_extend }
        };
    }

    function handleCanvasPointerMove(event) {
        if (!dragState) return;
        independentScores.clear();
        const point = valueAtPointer(event);
        const shape = shapes.find(item => Number(item.id) === dragState.id);
        if (!point || !shape) return;
        const initial = dragState.initial;
        if (shape.shape_type === 'trade_zone' && ['end', 'end-time-start-price', 'end-time'].includes(dragState.mode)) shape.auto_extend = false;
        if (dragState.mode === 'move') {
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
            if (shapeSaves.has(Number(shape.id))) scheduleShapeSave(shape);
            return;
        }
        scheduleShapeSave(shape);
    }

    function changeTimeframe(frame) {
        if (timeframe === frame) return;
        document.getElementById('ttl-history-link').hidden = true;
        timeframe = frame;
        pendingTimeframeValidation = {symbol:marketField.value, frame, strategy:strategyField.value};
        linesLoaded = false;
        trendLineContacts = []; trendLineZones = []; trendLineExtensions = {}; trendLineQuality.clear();
        try { localStorage.setItem('chart.timeframe', frame); } catch (_) {} candleInfo.hidden = true; analysisRequestId++; analysisZones.clear(); orderTradeZones.clear(); setActiveTool(null); refresh();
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
            clearTimeout(chartConnectionTimer); chartConnectionTimer=null;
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
                candles = Array.from(merged.values()).sort((left, right) => left.time - right.time).slice(-5000);
            } else {
                hasMoreHistory = !!data.has_more;
            }
            const timeline = chartTimeline(candles);
            candleTimes = timeline.map(candle => candle.time);
            const latest = candles[candles.length - 1];
            const newSeries = renderedTimeframe !== seriesKey;
            const newCandle = !newSeries && renderedCandles.length > 0 && latest.time > renderedCandles[renderedCandles.length - 1].time;
            if (newSeries) { scoreOrdersContext = null; pendingCandleScore = false; }
            if (newCandle) pendingCandleScore = true;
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
                const previousLast = renderedCandles[renderedCandles.length - 1];
                const additions = timeline.filter(candle => candle.time > (previousLast?.time ?? 0));
                const range = chart.timeScale().getVisibleLogicalRange();
                if (additions.length > 1) series.setData(timeline);
                else series.update(latest);
                if (range) chart.timeScale().setVisibleLogicalRange(range);
                drawShapes();
            }
            renderedCandles = candles;
            synchronizeSimulatedOrders();
            drawShapes();
            updateCountdown();
            if (newSeries && chart.timeScale().getVisibleLogicalRange()?.from < 0) loadOlderCandles();
            if (!linesLoaded) await loadTrendLines();
            if (scoreOrdersContext !== seriesKey) {
                const ordersLoaded = await refreshSimulatedOrders();
                if (id !== requestId || symbol !== marketField.value || seriesKey !== renderedTimeframe) return;
                if (ordersLoaded) {
                    scoreOrdersContext = seriesKey;
                    pendingCandleScore = false;
                    refreshAnalysis();
                }
            } else if (pendingCandleScore) {
                pendingCandleScore = false;
                refreshAnalysis();
            }
            if (activeTool && activeTool !== 'dashed_line') {
                status.textContent = pendingAnchor
                    ? 'نقطهٔ اول ثبت شد؛ برای نقطهٔ دوم روی زمان دیگری از نمودار کلیک کنید.'
                    : 'دو نقطه روی نمودار انتخاب کنید.';
            } else {
                status.textContent = '';
            }
        } catch (_) {
            if (id === requestId && !chartConnectionTimer) {
                status.textContent = 'دریافت داده‌های نمودار با خطا روبه‌رو شد.';
                chartConnectionTimer=setTimeout(() => { status.textContent='هشدار: ارتباط چارت بیش از یک دقیقه قطع شده است؛ وضعیت سفارش‌ها در سرور بررسی می‌شود.'; }, 60000);
            }
        }
    }
    async function loadOlderCandles() {
        if (renderedCandles.length >= 5000) {
            document.getElementById('ttl-history-link').hidden = false;
            return;
        }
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
            const older = (result.data?.candles || []).slice(-Math.max(0, 5000 - renderedCandles.length)).map(c => ({time:Number(c.time), open:Number(c.open), high:Number(c.high), low:Number(c.low), close:Number(c.close)}));
            const merged = new Map(older.map(candle => [candle.time, candle]));
            renderedCandles.forEach(candle => merged.set(candle.time, candle));
            const range = chart.timeScale().getVisibleLogicalRange();
            const previousFirst = renderedCandles[0].time;
            renderedCandles = Array.from(merged.values()).sort((left, right) => left.time - right.time);
            if (renderedCandles.length >= 5000) document.getElementById('ttl-history-link').hidden = false;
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
    marketField.addEventListener('change', () => {
        document.getElementById('ttl-history-link').hidden = true;
        candleInfo.hidden = true;
        requestId++;
        analysisRequestId++;
        analysisZones.clear();
        orderTradeZones.clear();
        document.getElementById('ttl-result-side').textContent = 'در حال بررسی';
        renderedTimeframe = null; renderedCandles = []; candleTimes = []; linesLoaded = false;
        selectedShapeId = null; setActiveTool(null); renderShapes([]); series.setData([]);
        refresh();
    });
    document.getElementById('ttl-history-link').addEventListener('click', event => {
        event.currentTarget.href = @json(route('chart.history.index')) + '?' + new URLSearchParams({symbol:marketField.value, timeframe});
    });
    zoneButton.addEventListener('click', () => setActiveTool(activeTool === 'trade_zone' ? null : 'trade_zone'));
    canvas.addEventListener('pointerdown', handleCanvasPointerDown);
    canvas.addEventListener('pointermove', handleCanvasPointerMove);
    canvas.addEventListener('pointerup', handleCanvasPointerUp);
    canvas.addEventListener('pointercancel', handleCanvasPointerUp);
    wrapper.addEventListener('wheel', event => {
        if (!wrapper.contains(event.target)) return;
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
                dragState.initial = {start_time: Number(shape.start_time), start_price: Number(shape.start_price), end_time: Number(shape.end_time), end_price: Number(shape.end_price), auto_extend: shape.auto_extend};
            }
        }
    }, {passive: false, capture: true});
    let chartPointer = null;
    el.addEventListener('pointerdown', event => {
        if (event.button === 0) chartPointer = {id:event.pointerId, x:event.clientX, y:event.clientY, moved:false};
        const bounds = el.getBoundingClientRect();
        if (event.button === 0 && !activeTool && selectedShapeId === null && event.clientX - bounds.left < chart.timeScale().width() && event.clientY - bounds.top < el.clientHeight - chart.timeScale().height()) el.classList.add('is-panning');
    });
    window.addEventListener('pointerup', () => el.classList.remove('is-panning'));
    window.addEventListener('pointermove', event => {
        if (chartPointer && chartPointer.id === event.pointerId && Math.hypot(event.clientX - chartPointer.x, event.clientY - chartPointer.y) >= 6) chartPointer.moved = true;
    });
    window.addEventListener('pointercancel', () => el.classList.remove('is-panning'));
    window.addEventListener('blur', () => el.classList.remove('is-panning'));
    let touchStart = null;
    let lastShapeTouch = 0;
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
        const hits = point ? shapesAt(point) : [];
        candidateShapeIds = new Set(hits.map(shape => Number(shape.id)));
        const winner = point ? selectionCandidateAt(point) : null;
        selectedShapeId = winner?.kind === 'shape' ? Number(winner.item.id) : null;
        selectedIndependentOrder = winner?.kind === 'order' ? Number(winner.item.id) : null;
        syncCanvasInput(); drawShapes();
    }
    el.addEventListener('pointerdown', event => {
        if (event.pointerType === 'touch' && !activeTool && selectedShapeId === null) touchStart = {x:event.clientX, y:event.clientY};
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
        if (!activeTool && chartPointer?.moved) { chartPointer = null; return; }
        chartPointer = null;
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
            const targetTime = timeAtX(x);
            let low = 0, high = renderedCandles.length;
            while (low < high) {
                const middle = Math.floor((low + high) / 2);
                if (renderedCandles[middle].time < targetTime) low = middle + 1;
                else high = middle;
            }
            const nearby = [renderedCandles[low - 1], renderedCandles[low]].filter(Boolean)
                .map(candle => chart.timeScale().timeToCoordinate(candle.time)).filter(Number.isFinite);
            const candleX = nearby.length ? nearby.reduce((closest, coordinate) => Math.abs(coordinate - x) < Math.abs(closest - x) ? coordinate : closest) : null;
            const candleUnderPointer = Number.isFinite(candleX) && Math.abs(candleX - x) <= chart.timeScale().options().barSpacing / 2;
            crosshairX.hidden = !candleUnderPointer;
            if (candleUnderPointer) crosshairX.style.left = `${candleX}px`;
            crosshairY.style.top = `${y}px`;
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
    window.setInterval(() => { if (!document.hidden) refreshAnalysis(true); }, 10000);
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
            cell.colSpan = 5; cell.appendChild(emptyTableIcon()); row.appendChild(cell); newsRows.appendChild(row);
            return;
        }
        events.forEach(({event, time}) => {
            const row = document.createElement('tr');
            row.classList.toggle('is-near', time >= now - 15 * 60 * 1000 && time <= now + 30 * 60 * 1000);
            [newsRelativeTime(event, now), event.event, event.impact || '—', event.estimate || '—', event.previous || '—'].forEach((value, index) => {
                const cell = document.createElement('td'); cell.textContent = value; if (index >= 3) cell.setAttribute('dir', 'ltr'); row.appendChild(cell);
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
@endif
@endpush
