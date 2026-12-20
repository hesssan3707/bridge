<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Bybit Trading Helper')</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
    <style>
        :root {
            --site-font: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            --primary-color: #007bff;
            --primary-hover: #0056b3;
            --text-color: #000000;
            --muted-text: #cbd5e1;
            --bg-overlay: rgba(2, 6, 23, 0.55); /* overlay for readability */
            --admin-bg: #0f172a; /* slate-900 */
            --docs-bg: #08234a; /* light neutral */
            --glass-bg: rgba(255, 255, 255, 0.08);
            --glass-border: rgba(255, 255, 255, 0.18);
            --modal-bg: #111827;
            --modal-border: #475569;
            --modal-text: #e2e8f0;
            --modal-muted: #cbd5e1;
        }
        input, textarea, select, button
        {
            font-family: var(--site-font);
        }
        body {
            font-family: var(--site-font);
            margin: 0;
            padding: 80px 20px 20px 20px; /* Add padding for header */
            direction: rtl;
            color: var(--text-color);
            min-height: 100vh;
            background-attachment: fixed;
            background-size: cover;
            background-position: center;
            position: relative;
        }
        /* Background themes */
        body.bg-general {
            background-image:
                linear-gradient(rgba(2,6,23,0.65), rgba(2,6,23,0.65)),
                url("{{ asset('images/background.webp') }}");
        }
        body.bg-spot {
            background-image:
                linear-gradient(rgba(2,6,23,0.65), rgba(2,6,23,0.65)),
                url("{{ asset('images/background2.webp') }}");
        }
        body.bg-auth {
            background-image:
                linear-gradient(rgba(2,6,23,0.55), rgba(2,6,23,0.55)),
                url("{{ asset('images/auth-background2.webp') }}");
        }
        body.bg-admin {
            background: var(--admin-bg);
            color: #000000;
        }
        body.bg-docs {
            background: var(--docs-bg);
            color: #1f2937;
        }

        input[type="email"], input[type="password"], input[type="text"], input[type="number"] {
            padding-right: 12px;
            padding-left: 12px;
        }
        input[type="number"]::-webkit-inner-spin-button,
        input[type="number"]::-webkit-outer-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        input[type=number] {
            -moz-appearance: textfield;
        }
        input::placeholder, textarea::placeholder { color: #64748b; opacity: 1; }
        h1,h2
        {
            color : white;
        }

        /* Form elements */
        .form-group { text-align: right; }
        label { text-align: right; display: block; }
        .invalid-feedback { text-align: right; }
        .help-text { text-align: right; color: var(--muted-text); }

        main {
            width: 100%;
            max-width: 1200px;
            margin: auto;
        }

        /* Glassmorphism utility */
        .glass-card {
            background: var(--glass-bg);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border-radius: 16px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }

        .trade-table-wrap { overflow-x: auto; }
        .trade-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        :where(.trade-table) th, :where(.trade-table) td { padding: 12px 15px; border: 1px solid rgba(222, 226, 230, .05); text-align: right; }
        :where(.trade-table) thead { background-color: rgba(253, 253, 253, .05); }
        :where(.trade-table) tbody tr:nth-of-type(odd) { background-color: rgba(249, 249, 249, .2); }

        /* Simplified alert styles */
        .alert {
            padding: 12px 16px;
            border-radius: 10px;
            margin: 10px 0 20px;
            border: 1px solid transparent;
        }
        .alert-success { background: #d1e7dd; color: #0f5132; }
        .alert-danger, .alert-error { background: #f8d7da; color: #721c24; }
        .alert-warning { background: #fff3cd; color: #856404; }
        .alert-info { background: rgba(59,130,246,0.12); color: #3b82f6; }
        .order-form-container input:not([type=checkbox]):not([type=radio]):not([type=hidden]), .order-form-container select {
            width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 8px;
            font-size: 14px; box-sizing: border-box; background-color: #fff; color: #333;
            transition: border-color .3s, box-shadow .3s;
        }
        .order-form-container input:not([type=checkbox]):not([type=radio]):focus, .order-form-container select:focus {
            border-color: var(--primary-color); box-shadow: 0 0 8px rgba(0,123,255,.25); outline: none;
        }
        .order-form-container input[type=number] { direction: ltr; text-align: left; }
        .order-form-container input::placeholder { color: #64748b; opacity: 1; }
        .order-form-container input:not([type=checkbox]):not([type=radio]):not([type=hidden]):disabled, .order-form-container select:disabled {
            background-color: #e5e7eb; color: #64748b; border-color: #cbd5e1; cursor: not-allowed;
            -webkit-text-fill-color: #64748b;
        }
        .submit-form-button {
            width: 100%; padding: 14px; margin-top: 20px; border: 0; border-radius: 8px;
            background: linear-gradient(90deg, var(--primary-color), var(--primary-hover));
            color: #fff; font-size: 16px; font-weight: bold; cursor: pointer; transition: opacity .3s;
        }
        .submit-form-button:hover { opacity: .9; }
        .submit-form-button:disabled { opacity: .55; cursor: not-allowed; }
        .status-badge, .badge-status-active, .badge-status-ended {
            display: inline-block; padding: 4px 10px; border-radius: 8px;
            font-size: 12px; font-weight: 600;
        }
        .badge-status-active { background: #d1e7dd; color: #0f5132; }
        .badge-status-ended { background: #f8d7da; color: #721c24; }
        /* CTA link inside alerts - simple button look */
        .alert .alert-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 10px;
            text-decoration: none;
            background: var(--primary-color);
            color: #020202;
            font-weight: 600;
            transition: transform .15s ease, opacity .2s ease;
        }
        .alert .alert-link:hover { opacity: .92; text-decoration: none; transform: translateY(-1px); }

        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes fadeOut {
            from { opacity: 1; transform: translateY(0); }
            to { opacity: 0; transform: translateY(6px); }
        }
        .fade-in { animation: fadeIn 0.5s ease-out; }
        .fade-out { animation: fadeOut 0.35s ease-in forwards; }

        /* Mobile-specific padding for bottom nav */
        @media screen and (max-width: 768px) {
            body { padding: 20px 10px 80px 10px; }
        }
        main.is-loading {
            opacity: 0;
            visibility: hidden;
        }

        /* Glass theme buttons */
        .btn-glass {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 14px;
            border-radius: 10px;
            font-weight: 600;
            border: 1px solid var(--glass-border);
            background: linear-gradient(135deg, rgba(255,255,255,0.10), rgba(255,255,255,0.06));
            color: #e5e7eb;
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.15);
            transition: background .2s ease, transform .12s ease, box-shadow .2s ease, opacity .2s ease;
        }
        .btn-glass:hover { background: linear-gradient(135deg, rgba(255,255,255,0.14), rgba(255,255,255,0.10)); transform: translateY(-1px); }
        .btn-glass:disabled { opacity: .55; cursor: not-allowed; filter: grayscale(60%) contrast(0.9) saturate(0.7); }
        .btn-glass.is-active {
            background: linear-gradient(135deg, rgba(255,255,255,0.20), rgba(255,255,255,0.12));
            border-color: rgba(59,130,246,0.45);
            box-shadow: 0 10px 24px rgba(0,0,0,0.22);
            color: #ffffff;
        }
        .btn-glass.is-disabled {
            opacity: .45;
            filter: grayscale(80%) contrast(0.85) saturate(0.6);
            pointer-events: none;
        }

        .btn-glass-primary   { background: linear-gradient(135deg, rgba(59,130,246,0.22), rgba(255,255,255,0.06)); border-color: rgba(59,130,246,0.35); }
        .btn-glass-success   { background: linear-gradient(135deg, rgba(34,197,94,0.22), rgba(255,255,255,0.06)); border-color: rgba(34,197,94,0.35); }
        .btn-glass-danger    { background: linear-gradient(135deg, rgba(239,68,68,0.22), rgba(255,255,255,0.06)); border-color: rgba(239,68,68,0.35); }
        .btn-glass-warning   { background: linear-gradient(135deg, rgba(245,158,11,0.22), rgba(255,255,255,0.06)); border-color: rgba(245,158,11,0.35); }
        .btn-glass-info      { background: linear-gradient(135deg, rgba(14,165,233,0.22), rgba(255,255,255,0.06)); border-color: rgba(14,165,233,0.35); }
        .btn-glass-muted     { background: linear-gradient(135deg, rgba(31,41,55,0.50), rgba(255,255,255,0.06)); border-color: rgba(255,255,255,0.12); }

        /* Radio / toggle glass styles */
        .radio-glass-group { display: flex; gap: 10px; flex-wrap: wrap; }
        .radio-glass {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 14px;
            border-radius: 22px;
            border: 1px solid var(--glass-border);
            background: linear-gradient(135deg, rgba(255,255,255,0.10), rgba(255,255,255,0.06));
            color: #e5e7eb;
            cursor: pointer;
            user-select: none;
            transition: background .2s ease, box-shadow .2s ease, transform .12s ease, border-color .2s ease;
        }
        .radio-glass:hover { background: linear-gradient(135deg, rgba(255,255,255,0.14), rgba(255,255,255,0.10)); transform: translateY(-1px); }
        .radio-glass input[type="radio"], .radio-glass input[type="checkbox"] { position: absolute; opacity: 0; pointer-events: none; }
        .radio-glass.is-active {
            background: linear-gradient(135deg, rgba(255,255,255,0.18), rgba(255,255,255,0.10));
            border-color: rgba(59,130,246,0.35);
            box-shadow: 0 6px 16px rgba(0,0,0,0.18);
            color: #f3f4f6;
        }
        .radio-dot {
            width: 10px; height: 10px; border-radius: 50%;
            background: #6b7280; box-shadow: inset 0 0 0 2px rgba(255,255,255,0.25);
        }
        .radio-glass.is-active .radio-dot { background: #111827; box-shadow: inset 0 0 0 2px rgba(0,0,0,0.20); }
    </style>
    @stack('styles')
    <style>
        .warning-box {
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
            color: #d6ab30;
            line-height: 1.7;
        }
        .warning-box h4 { margin: 0 0 10px; color: inherit; }
        .warning-box ul { margin: 0; padding-right: 20px; color: inherit; }
        .warning-box .muted { color: inherit; }
        :is(.alert-modal-content, .ticket-modal-content, .modal__dialog, .goals-modal) :is(input:not([type=checkbox]):not([type=radio]):not([type=hidden]), select, textarea) {
            background: #1e293b;
            color: #f1f5f9;
            border: 1px solid #475569;
            border-radius: 8px;
            font-family: var(--site-font);
        }
        :is(.alert-modal-content, .ticket-modal-content, .modal__dialog, .goals-modal) :is(input, textarea)::placeholder { color: #a8b6c9; opacity: 1; }
        :is(.alert-modal-content, .ticket-modal-content, .modal__dialog, .goals-modal) :is(input, select, textarea):focus { border-color: #60a5fa; outline: none; }
        :is(.alert-modal-content, .ticket-modal-content, .modal__dialog, .goals-modal) select option { background: #1e293b; color: #f1f5f9; }
        :is(.alert-modal-content, .ticket-modal-content, .modal__dialog, .goals-modal) :is(.btn-primary, .btn-submit, .btn-glass-primary) {
            background: #315b87;
            border: 1px solid #527aa3;
            color: #fff;
        }
        :is(.alert-modal-content, .ticket-modal-content, .modal__dialog, .goals-modal) :is(.btn-secondary, .btn-glass-muted) {
            background: #334155;
            border: 1px solid #64748b;
            color: #f1f5f9;
        }
        :where(.order-form-container, .form-card, .password-card, #spotOrderForm) h2 {
            color: #f1f5f9;
        }
        :where(.order-form-container, .form-card, .password-card, #spotOrderForm) .form-group > label {
            color: #f1f5f9;
            font-size: 14px;
            font-weight: 500;
            line-height: 1.5;
        }
        :where(.order-form-container, .form-card, .password-card, #spotOrderForm) :is(input:not([type=checkbox]):not([type=radio]):not([type=hidden]), select, textarea) {
            color: #333;
            background-color: #fff;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-family: var(--site-font);
            font-size: 14px;
        }
        :where(.order-form-container, .form-card, .password-card, #spotOrderForm) :is(input, textarea)::placeholder {
            color: #64748b;
            opacity: 1;
        }
        :where(.order-form-container, .form-card, .password-card, #spotOrderForm) :is(input:not([type=checkbox]):not([type=radio]):not([type=hidden]), select, textarea):disabled {
            background-color: #e5e7eb;
            color: #64748b;
            border-color: #cbd5e1;
            cursor: not-allowed;
            -webkit-text-fill-color: #64748b;
        }
        :where(.order-form-container, .form-card, .password-card, #spotOrderForm) button[type=submit]:not(.btn-glass-danger) {
            background: linear-gradient(135deg, rgba(255,255,255,.20), rgba(255,255,255,.12));
            border: 1px solid rgba(59,130,246,.45);
            border-radius: 10px;
            color: #fff;
            font-family: var(--site-font);
            font-size: 16px;
            font-weight: 600;
        }
        :where(.order-form-container, .form-card, .password-card, #spotOrderForm) button[type=submit]:disabled {
            opacity: .55;
            cursor: not-allowed;
        }
    </style>
    @if(request()->is('admin*'))
        <link rel="stylesheet" href="{{ asset('css/admin-panel.css') }}?v=7">
    @endif
</head>

@php
    $bodyClass = (request()->is('login') || request()->is('register') || request()->is('password/forgot') || request()->is('password/reset*'))
        ? 'bg-auth'
        : (request()->is('spot*') ? 'bg-spot'
        : (request()->is('admin*') ? 'bg-admin'
        : (request()->routeIs('api.documentation') ? 'bg-docs' : 'bg-general')));
@endphp
<body class="{{ $bodyClass }}">

    @include('layouts.navigation')

    <main class="is-loading">
        @yield('content')
    </main>

    {{-- Include Modern Alert Modal --}}
    @include('partials.alert-modal')

    @stack('scripts')

    <script>
    function togglePassword(fieldId) {
        const field = document.getElementById(fieldId);
        const icon = document.getElementById(fieldId + '-icon');

        if (field.type === 'password') {
            field.type = 'text';
            icon.className = 'fas fa-eye-slash';
        } else {
            field.type = 'password';
            icon.className = 'fas fa-eye';
        }
    }
        // Auto-dismiss alerts with fade-out when marked
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert.auto-dismiss');
            alerts.forEach(function(el) {
                setTimeout(() => {
                    el.classList.add('fade-out');
                    setTimeout(() => el.remove(), 400);
                }, 4000);
            });

            // Auto-upgrade links inside alerts with specific texts to styled CTAs
            const matchTexts = [
                'برای فعال‌سازی صرافی کلیک کنید',
                'رفتن به صفحه پروفایل'
            ];
            document.querySelectorAll('.alert a').forEach(a => {
                const t = (a.textContent || '').trim();
                if (matchTexts.some(m => t.includes(m))) {
                    a.classList.add('alert-link');
                }
            });
        });
    </script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const body = document.body;
            const mainContent = document.querySelector('main');

            const bodyStyle = window.getComputedStyle(body);
            const bgImage = bodyStyle.backgroundImage;
            const imageUrlMatch = bgImage.match(/url\\("?(.+?)"?\\)/);

            const showContent = () => {
                mainContent.classList.remove('is-loading');
                mainContent.classList.add('fade-in');
            };

            if (imageUrlMatch && imageUrlMatch[1]) {
                const img = new Image();
                img.src = imageUrlMatch[1];
                img.onload = showContent;
                img.onerror = showContent; // Also show content if image fails to load
            } else {
                // If no background image, show content immediately
                showContent();
            }
        });
    </script>
    @if(request()->is('admin*'))
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const notices = document.querySelectorAll('main .admin-container .alert, main .markets-admin .markets-alert');
                if (notices.length) {
                    const region = document.createElement('div');
                    region.className = 'admin-toast-region';
                    region.setAttribute('aria-label', 'اعلان‌ها');
                    document.body.appendChild(region);

                    notices.forEach(function(notice) {
                        const isError = notice.matches('.alert-error, .alert-danger, .markets-alert-error');
                        const isWarning = notice.matches('.alert-warning, .markets-alert-warning');
                        const isInfo = notice.matches('.alert-info, .markets-alert-info');
                        const kind = isError ? 'error' : (isWarning ? 'warning' : (isInfo ? 'info' : 'success'));
                        const toast = document.createElement('div');
                        toast.className = 'admin-toast is-' + kind;
                        toast.setAttribute('role', isError ? 'alert' : 'status');
                        toast.setAttribute('aria-live', isError ? 'assertive' : 'polite');

                        const icon = document.createElement('i');
                        icon.className = 'admin-toast-icon fas ' + (isError ? 'fa-circle-exclamation' : (isWarning ? 'fa-triangle-exclamation' : (isInfo ? 'fa-circle-info' : 'fa-circle-check')));
                        icon.setAttribute('aria-hidden', 'true');

                        const message = document.createElement('div');
                        message.className = 'admin-toast-message';
                        while (notice.firstChild) message.appendChild(notice.firstChild);

                        const close = document.createElement('button');
                        close.type = 'button';
                        close.className = 'admin-toast-close';
                        close.setAttribute('aria-label', 'بستن اعلان');
                        const closeIcon = document.createElement('i');
                        closeIcon.className = 'fas fa-xmark';
                        closeIcon.setAttribute('aria-hidden', 'true');
                        close.appendChild(closeIcon);

                        toast.append(icon, message, close);
                        region.appendChild(toast);
                        notice.remove();

                        let removeTimer;
                        const dismiss = function() {
                            if (toast.classList.contains('is-leaving')) return;
                            window.clearTimeout(removeTimer);
                            toast.classList.add('is-leaving');
                            window.setTimeout(function() { toast.remove(); }, 240);
                        };
                        close.addEventListener('click', dismiss);
                        removeTimer = window.setTimeout(dismiss, 3760);
                    });
                }

                const cells = Array.from(document.querySelectorAll('main .admin-container table td:not(.admin-empty-state), main .markets-table td:not(.admin-empty-state)'));
                cells.forEach(function(cell) {
                    let value = cell.querySelector(':scope > .admin-cell-value');
                    if (!value) {
                        value = document.createElement('div');
                        value.className = 'admin-cell-value';
                        cell.insertBefore(value, cell.firstChild);
                    }
                    Array.from(cell.childNodes).forEach(function(node) {
                        if (node === value) return;
                        if (node.nodeType === Node.ELEMENT_NODE && node.matches('.admin-cell-tooltip-source')) return;
                        value.appendChild(node);
                    });
                });

                const tooltipSources = Array.from(document.querySelectorAll('main .admin-container table .admin-cell-tooltip-source, main .markets-table .admin-cell-tooltip-source'));
                const tooltipCells = Array.from(new Set(tooltipSources.map(function(source) { return source.closest('td'); }).filter(Boolean)));
                if (!tooltipCells.length) return;

                const tooltip = document.createElement('div');
                tooltip.className = 'admin-data-tooltip';
                tooltip.setAttribute('role', 'tooltip');
                document.body.appendChild(tooltip);
                let tooltipTarget = null;
                let tooltipSequence = 0;

                const hideTooltip = function(button) {
                    if (button && tooltipTarget !== button) return;
                    if (tooltipTarget) {
                        tooltipTarget.setAttribute('aria-expanded', 'false');
                        tooltipTarget.removeAttribute('aria-describedby');
                    }
                    tooltipTarget = null;
                    tooltip.classList.remove('is-visible');
                };

                const showTooltip = function(button) {
                    const content = button.dataset.tooltipText;
                    if (!content) return;
                    tooltipTarget = button;
                    tooltip.textContent = content;
                    tooltip.id = button.id + '-tooltip';
                    button.setAttribute('aria-describedby', tooltip.id);
                    button.setAttribute('aria-expanded', 'true');
                    tooltip.classList.add('is-visible');

                    const buttonRect = button.getBoundingClientRect();
                    const tooltipRect = tooltip.getBoundingClientRect();
                    const margin = 12;
                    const left = Math.min(Math.max(margin, buttonRect.right - tooltipRect.width), window.innerWidth - tooltipRect.width - margin);
                    let top = buttonRect.bottom + 8;
                    if (top + tooltipRect.height > window.innerHeight - margin) top = buttonRect.top - tooltipRect.height - 8;
                    top = Math.max(margin, top);
                    tooltip.style.left = left + 'px';
                    tooltip.style.top = top + 'px';
                };

                tooltipCells.forEach(function(cell) {
                    const sources = Array.from(cell.querySelectorAll('.admin-cell-tooltip-source'));
                    const fullText = sources.map(function(source) {
                        return (source.textContent || '').replace(/\s+/g, ' ').trim();
                    }).filter(Boolean).join(' · ');
                    if (!fullText) return;

                    sources.forEach(function(source) { source.hidden = true; });

                    cell.classList.add('has-tooltip');
                    const trigger = document.createElement('button');
                    trigger.type = 'button';
                    trigger.id = 'admin-cell-tooltip-' + (++tooltipSequence);
                    trigger.className = 'admin-cell-tooltip-trigger' + (cell.classList.contains('admin-cell-tooltip-only') ? ' admin-cell-tooltip-trigger--note' : '');
                    const noteOnly = cell.classList.contains('admin-cell-tooltip-only');
                    trigger.setAttribute('aria-label', noteOnly ? 'نمایش متن کامل' : 'نمایش اطلاعات تکمیلی');
                    trigger.setAttribute('aria-expanded', 'false');
                    trigger.dataset.tooltipText = fullText;

                    const icon = document.createElement('i');
                    icon.className = 'fas ' + (noteOnly ? 'fa-sticky-note' : 'fa-ellipsis');
                    icon.setAttribute('aria-hidden', 'true');
                    trigger.appendChild(icon);
                    trigger.addEventListener('mouseenter', function() { showTooltip(trigger); });
                    trigger.addEventListener('mouseleave', function() {
                        if (document.activeElement !== trigger) hideTooltip(trigger);
                    });
                    trigger.addEventListener('focus', function() { showTooltip(trigger); });
                    trigger.addEventListener('blur', function() { hideTooltip(trigger); });
                    trigger.addEventListener('click', function() { showTooltip(trigger); });
                    trigger.addEventListener('keydown', function(event) {
                        if (event.key === 'Escape') {
                            hideTooltip(trigger);
                            trigger.blur();
                        }
                    });
                    cell.appendChild(trigger);
                });

                window.addEventListener('resize', function() {
                    if (tooltipTarget) showTooltip(tooltipTarget);
                });
                window.addEventListener('scroll', function() { hideTooltip(); }, true);
                document.addEventListener('click', function(event) {
                    if (!event.target.closest('.admin-cell-tooltip-trigger')) hideTooltip();
                });
            });
        </script>
    @endif
</body>
</html>
