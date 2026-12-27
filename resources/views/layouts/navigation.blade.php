<style>
    /* Web Header */
    .main-header {
        padding: 0 20px;
        position: fixed;
        top: 0;
        right: 0;
        left: 0;
        z-index: 1000;
        display: flex;
        justify-content: space-between;
        align-items: center;
        height: 60px;
    }
    .main-header .logo {
        display: flex;
        align-items: center;
        gap: 8px;
        height: 60px;
    }
    .main-header .logo img {
        height: 36px; /* fits nicely in 60px header */
        width: auto;
        display: block;
    }
    .main-header .nav-links {
        display: flex;
        align-items: center;
        margin: auto; /* This will center the nav */
    }
    .main-header .header-right {
        display: flex;
        align-items: center;
    }
    .main-header a {
        text-decoration: none;
        margin: 0 15px;
        cursor: pointer;
    }
    .main-header .dropdown-list {
        position: absolute;
        z-index: 1001;
    }
    .main-header .dropdown-list a{
        display: block;
    }
    .admin-menu-wrapper .admin-menu-toggle {
        border: 0;
        background: transparent;
        margin: 0 8px;
        cursor: pointer;
    }
    .admin-menu-wrapper .admin-menu-toggle:focus-visible,
    .admin-menu-wrapper .dropdown-list a:focus-visible,
    .admin-panel-nav a:focus-visible {
        outline: 3px solid #38bdf8;
        outline-offset: 2px;
    }
    .admin-panel-nav {
        display: flex;
        flex-wrap: nowrap;
        align-items: center;
        gap: 5px;
        overflow-x: auto;
        margin: 0 auto 14px;
        padding: 7px;
        border: 1px solid rgba(148, 163, 184, .22);
        border-radius: 12px;
        background: rgba(15, 23, 42, .82);
        scrollbar-width: thin;
    }
    .admin-panel-nav a {
        flex: 0 0 auto;
        margin: 0 !important;
        padding: 8px 11px !important;
        border-radius: 8px !important;
        color: #cbd5e1 !important;
        font-size: .88rem;
        text-decoration: none;
        text-shadow: none !important;
        white-space: nowrap;
    }
    .admin-panel-nav a:hover,
    .admin-panel-nav a[aria-current="page"] {
        background: rgba(59, 130, 246, .2) !important;
        color: #fff !important;
    }
    .markets-admin .sr-only {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }
    .main-header .equity {
        font-weight: bold;
        color: var(--primary-color);
    }

    .main-header {
        background: rgba(71, 85, 105, .3);
        border-bottom: 1px solid rgba(255, 255, 255, .18);
        box-shadow: 0 8px 24px rgba(15, 23, 42, .12);
        backdrop-filter: blur(20px) saturate(140%);
        -webkit-backdrop-filter: blur(20px) saturate(140%);
    }
    .main-header .nav-links > a,
    .main-header .nav-links > div > a,
    .main-header .nav-links > div > button,
    .main-header .header-right > a {
        display: inline-flex;
        position: relative;
        align-items: center;
        gap: 7px;
        padding: 9px 12px;
        border: 0;
        border-radius: 9px;
        background: transparent;
        box-shadow: none;
        color: #f1f5f9;
        font: inherit;
        font-size: .9rem;
        font-weight: 600;
        line-height: 1.5;
        white-space: nowrap;
        text-shadow: none;
        transition: color .25s ease, text-shadow .25s ease;
    }
    .main-header .nav-links > a:hover,
    .main-header .nav-links > div > a:hover,
    .main-header .nav-links > div > button:hover,
    .main-header .header-right > a:hover {
        color: #ffb86b;
        background: transparent;
        text-shadow: 0 0 10px rgba(255, 145, 46, .55);
    }
    .main-header .nav-links > a.selected,
    .main-header .nav-links > div > a.selected,
    .main-header .nav-links > div > button.selected,
    .main-header .header-right > a.selected {
        color: #ffb86b;
        background: transparent;
        box-shadow: none;
        text-shadow: 0 0 10px rgba(255, 145, 46, .55);
    }
    .main-header .nav-chevron {
        width: 15px;
        height: 15px;
        flex: none;
        stroke: currentColor;
        fill: none;
        stroke-width: 1.8;
        stroke-linecap: round;
        stroke-linejoin: round;
        opacity: .75;
        transition: transform .18s ease;
    }
    .main-header [aria-expanded="true"] .nav-chevron { transform: rotate(180deg); }
    .main-header .dropdown-list {
        top: calc(100% + 8px);
        left: auto;
        right: 0;
        min-width: 225px;
        margin: 0;
        padding: 6px;
        border: 1px solid rgba(148, 163, 184, .2);
        border-radius: 12px;
        background: rgba(71, 85, 105, .95);
        backdrop-filter: blur(6px);
        -webkit-backdrop-filter: blur(6px);
        box-shadow: 0 16px 35px rgba(2, 6, 23, .35);
    }
    .main-header .dropdown-list a {
        margin: 0;
        padding: 10px 12px;
        border-radius: 7px;
        color: #cbd5e1;
        font-size: .88rem;
        font-weight: 500;
        text-align: right;
        text-shadow: none;
        transition: color .25s ease, text-shadow .25s ease;
    }
    .main-header .dropdown-list a:hover {
        margin: 0;
        padding: 10px 12px;
        color: #ffb86b;
        background: transparent;
        text-shadow: 0 0 10px rgba(255, 145, 46, .55);
        transition: color .25s ease, text-shadow .25s ease;
    }
    .main-header .dropdown-list a.selected {
        color: #ffb86b;
        background: transparent;
        text-shadow: 0 0 10px rgba(255, 145, 46, .55);
    }
    .main-header a:focus-visible,
    .main-header button:focus-visible {
        outline: 2px solid #67e8f9;
        outline-offset: 2px;
    }

    /* Mobile Sticky Footer */
    .mobile-footer-nav {
        display: none; /* Hidden by default */
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        height: 60px;
        background-color: #fff;
        box-shadow: 0 -2px 5px rgba(0,0,0,0.1);
        z-index: 1000;
        justify-content: space-around;
        align-items: center;
    }
    .mobile-footer-nav a, .mobile-footer-nav .dropup-toggle {
        display: flex;
        flex-direction: column;
        align-items: center;
        text-decoration: none;
        color: #555;
        font-size: 11px;
        flex-grow: 1;
        background: none;
        border: none;
        cursor: pointer;
    }
    .mobile-footer-nav a.selected {
        color: #036e80;
        font-weight: 700;
    }
    .mobile-footer-nav a.selected .icon {
        padding: 3px 12px;
        margin-bottom: 0;
        border-radius: 10px;
        background: #cffafe;
    }
    .mobile-footer-nav .icon {
        font-size: 22px;
        margin-bottom: 2px;
    }
    .mobile-footer-nav .icon svg {
        width: 22px;
        height: 22px;
        display: block;
        stroke: currentColor;
        fill: none;
        stroke-width: 1.8;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .dropup-menu {
        position: fixed;
        bottom: 60px;
        left: 0;
        right: 0;
        background-color: #fff;
        box-shadow: 0 -2px 5px rgba(0,0,0,0.1);
        z-index: 999;
        flex-direction: column;
    }
    .dropup-menu a {
        padding: 15px;
        text-align: center;
        border-bottom: 1px solid #eee;
        text-decoration: none;
        color: #333;
        font-weight: 500;
        transition: background-color 0.3s;
    }
    .dropup-menu a:hover {
        background-color: #f5f5f5;
    }
    .dropup-menu a:last-child {
        border-bottom: none;
    }


    /* Responsive Toggle */
    @media screen and (max-width: 768px) {
        .main-header {
            display: none;
        }
        .mobile-footer-nav {
            display: flex;
        }
    }
</style>

<!-- Web Header -->
<header class="main-header">
    <div class="logo">
        <img src="{{ asset('logos/bridge-logo.png') }}" alt="Bridge" decoding="async">
    </div>
    <nav class="nav-links">
        <!-- Balance Menu -->
        <a href="{{ route('balance') }}" style="margin: 0 15px;">موجودی‌ها</a>

        <!-- Futures Trading Menu -->
        <div style="display: inline-block; position: relative; margin: 0 15px;">
            <a href="#" onclick="toggleFuturesMenu(event)" aria-expanded="false" aria-controls="futuresMenu">معاملات آتی <svg class="nav-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></a>
            <div id="futuresMenu" class="dropdown-list">
                <a href="{{ route('futures.orders') }}">تاریخچه سفارش‌ها</a>
                <a href="{{ route('futures.pnl_history') }}">سود و زیان</a>
                <a href="{{ route('futures.journal') }}">ژورنال</a>
                @if(!auth()->user()?->isInvestor())
                    <a href="{{ route('futures.order.create') }}">سفارش آتی جدید</a>
                @endif
            </div>
        </div>

        <!-- Strategies Menu -->
        <div style="display: inline-block; position: relative; margin: 0 15px;">
            <a href="#" onclick="toggleStrategiesMenu(event)" aria-expanded="false" aria-controls="strategiesMenu">استراتژی‌ها <svg class="nav-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></a>
            <div id="strategiesMenu" class="dropdown-list">
                <a href="{{ route('strategies.macd') }}">MACD Strategy</a>
                <a href="{{ route('strategies.funding') }}">تحلیل فاندینگ و اوپن اینترست</a>
            </div>
        </div>

        @if(strtolower((string) auth()->user()?->email) === 'hesssan3506@gmail.com')
            <div style="display: inline-block; position: relative; margin: 0 15px;">
                <button type="button" onclick="toggleChartMenu(event)" aria-expanded="false" aria-controls="chartMenu">چارت <svg class="nav-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>
                <div id="chartMenu" class="dropdown-list">
                    <a href="{{ route('chart.index') }}">چارت</a>
                    <a href="{{ route('chart.history.index') }}">تاریخچه</a>
                </div>
            </div>
        @endif

        @if(!auth()->user()?->isInvestor())
            <!-- Spot Trading Menu -->
            <div style="display: inline-block; position: relative; margin: 0 15px;">
                <a href="#" onclick="toggleSpotMenu(event)" aria-expanded="false" aria-controls="spotMenu">معاملات اسپات <svg class="nav-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></a>
                <div id="spotMenu" class="dropdown-list">
                    <a href="{{ route('spot.orders.view') }}">سفارش‌های اسپات</a>
                    <a href="{{ route('spot.order.create.view') }}">سفارش اسپات جدید</a>
                </div>
            </div>

            <!-- API Documentation Link -->
            <a href="{{ route('api.documentation') }}" style="margin: 0 15px;" title="مستندات API">مستندات API</a>
        @endif

        @if(auth()->user()?->isAdmin())
        <!-- Admin Menu (only for admin users) -->
        <div class="admin-menu-wrapper" style="display: inline-block; position: relative; margin: 0 7px;">
            <button type="button" class="admin-menu-toggle" id="adminMenuToggle" aria-expanded="false" aria-controls="adminMenu" onclick="toggleAdminMenu(event)">مدیریت <svg class="nav-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>
            <div id="adminMenu" class="dropdown-list">
                <a href="{{ route('admin.pending-users') }}">کاربران در انتظار</a>
                <a href="{{ route('admin.all-users') }}">همه کاربران</a>
                <a href="{{ route('admin.pending-exchanges') }}">درخواست‌های صرافی</a>
                <a href="{{ route('admin.all-exchanges') }}">همه صرافی‌ها</a>
                <a href="{{ route('admin.company-requests.pending') }}">درخواست‌های صرافی شرکت</a>
                <a href="{{ route('admin.company-requests.all') }}">همه درخواست‌های شرکت</a>
                <a href="{{ route('admin.tickets') }}">تیکت‌ها</a>
                <a href="{{ route('admin.markets') }}">مدیریت بازارها</a>
            </div>
        </div>
        @endif
    </nav>
    <div class="header-right">
        <a href="{{ route('profile.index') }}">پروفایل</a>
        <a href="#" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">خروج</a>
        <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display: none;">
            @csrf
        </form>
    </div>
</header>

<!-- Mobile Sticky Footer -->
<div id="dropup-menu" class="dropup-menu">
    @if(auth()->user()?->isAdmin())
        <a href="{{ route('admin.markets') }}">مدیریت بازارها</a>
    @endif
    <a href="{{ route('futures.orders') }}">سفارش‌ها</a>
    <a href="{{ route('futures.pnl_history') }}">سود و زیان</a>
    <a href="{{ route('futures.journal') }}">ژورنال</a>
    <a href="{{ route('strategies.macd') }}">استراتژی MACD</a>
    <a href="{{ route('strategies.funding') }}">تحلیل فاندینگ و اوپن اینترست</a>
    @if(!auth()->user()?->isInvestor())
        <a href="{{ route('api.documentation') }}">مستندات</a>
    @endif
</div>
@if(strtolower((string) auth()->user()?->email) === 'hesssan3506@gmail.com')
<div id="chart-mobile-menu" class="dropup-menu">
    <a href="{{ route('chart.index') }}">چارت</a>
    <a href="{{ route('chart.history.index') }}">تاریخچه</a>
</div>
@endif
<nav class="mobile-footer-nav">
    @if(strtolower((string) auth()->user()?->email) === 'hesssan3506@gmail.com')
        <button type="button" class="dropup-toggle" onclick="toggleChartMenu(event)" aria-controls="chart-mobile-menu" aria-expanded="false"><span class="icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 20h18M5 16l4-5 3 2 7-8"/></svg></span><span>چارت</span></button>
    @endif
    @if(!auth()->user()?->isInvestor())
        <a href="{{ route('futures.order.create') }}">
            <span class="icon">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"></circle>
                    <path d="M12 8v8M8 12h8"></path>
                </svg>
            </span>
            <span>جدید</span>
        </a>
        <a href="{{ route('spot.orders.view') }}">
            <span class="icon">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="10" cy="12" r="5"></circle>
                    <circle cx="15" cy="10" r="5"></circle>
                </svg>
            </span>
            <span>اسپات</span>
        </a>
    @endif
    <a href="{{ route('balance') }}">
        <span class="icon">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <rect x="3" y="6" width="18" height="12" rx="3"></rect>
                <path d="M3 10h18"></path>
                <path d="M7 14h5"></path>
            </svg>
        </span>
        <span>موجودی</span>
    </a>
    <a href="{{ route('profile.index') }}">
        <span class="icon">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="12" cy="8" r="4"></circle>
                <path d="M6 20c0-3 3-5 6-5s6 2 6 5"></path>
            </svg>
        </span>
        <span>پروفایل</span>
    </a>
    <button class="dropup-toggle" onclick="toggleDropUpMenu()">
        <span class="icon">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M4 7h16"></path>
                <path d="M4 12h16"></path>
                <path d="M4 17h16"></path>
            </svg>
        </span>
        <span>بیشتر</span>
    </button>
</nav>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const normalizePath = path => path.replace(/\/+$/, '') || '/';
        const currentPath = normalizePath(window.location.pathname);
        document.querySelectorAll('.main-header a[href], .mobile-footer-nav a[href]').forEach(link => {
            if (link.getAttribute('href').startsWith('#')) return;
            const url = new URL(link.href, window.location.href);
            if (url.origin !== window.location.origin || normalizePath(url.pathname) !== currentPath) return;
            link.classList.add('selected');
            link.setAttribute('aria-current', 'page');
            const dropdown = link.closest('.dropdown-list');
            dropdown?.parentElement.querySelector(':scope > a, :scope > button')?.classList.add('selected');
        });
        const dropdowns = document.getElementsByClassName('dropdown-list');

        for (let i = 0; i < dropdowns.length; i++) {
            dropdowns[i].style.display = 'none';
        }
        const mobile_dropups = document.getElementsByClassName('dropup-menu');

        for (let i = 0; i < mobile_dropups.length; i++) {
            mobile_dropups[i].style.display = 'none';
        }


        // Close dropdown when clicking outside
        document.addEventListener('click', function(event) {
            const spotMenu = document.getElementById('spotMenu');
            const adminMenu = document.getElementById('adminMenu');
            const futuresMenu = document.getElementById('futuresMenu');
            const strategiesMenu = document.getElementById('strategiesMenu');
            const spotMenuToggle = event.target.closest('[onclick*="toggleSpotMenu"]');
            const adminMenuToggle = event.target.closest('[onclick*="toggleAdminMenu"]');
            const futuresMenuToggle = event.target.closest('[onclick*="toggleFuturesMenu"]');
            const strategiesMenuToggle = event.target.closest('[onclick*="toggleStrategiesMenu"]');
            const chartMenuToggle = event.target.closest('[onclick*="toggleChartMenu"]');
            if (!chartMenuToggle) {
                ['chartMenu', 'chart-mobile-menu'].forEach(id => {
                    const menu = document.getElementById(id);
                    if (menu && !menu.contains(event.target)) {
                        menu.style.display = 'none';
                        document.querySelector(`[aria-controls="${id}"]`)?.setAttribute('aria-expanded', 'false');
                    }
                });
            }

            if (!spotMenuToggle && spotMenu) {
                spotMenu.style.display = 'none';
                document.querySelector('[aria-controls="spotMenu"]')?.setAttribute('aria-expanded', 'false');
            }

            if (!adminMenuToggle && adminMenu) {
                adminMenu.style.display = 'none';
                document.getElementById('adminMenuToggle')?.setAttribute('aria-expanded', 'false');
            }

            if (!futuresMenuToggle && futuresMenu) {
                futuresMenu.style.display = 'none';
                document.querySelector('[aria-controls="futuresMenu"]')?.setAttribute('aria-expanded', 'false');
            }

            if (!strategiesMenuToggle && strategiesMenu) {
                strategiesMenu.style.display = 'none';
                document.querySelector('[aria-controls="strategiesMenu"]')?.setAttribute('aria-expanded', 'false');
            }
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                const adminMenu = document.getElementById('adminMenu');
                const adminMenuToggle = document.getElementById('adminMenuToggle');
                if (adminMenu && adminMenu.style.display !== 'none') {
                    adminMenu.style.display = 'none';
                    adminMenuToggle?.setAttribute('aria-expanded', 'false');
                    adminMenuToggle?.focus();
                }
            }
        });
    });

    function toggleSpotMenu(event) {
        event.preventDefault();
        event.stopPropagation();
        const menu = document.getElementById('spotMenu');
        menu.style.display = menu.style.display === 'none' ? 'block' : 'none';
        event.currentTarget.setAttribute('aria-expanded', String(menu.style.display !== 'none'));
    }

    function toggleAdminMenu(event) {
        event.preventDefault();
        event.stopPropagation();
        const menu = document.getElementById('adminMenu');
        const isOpening = menu.style.display === 'none';
        menu.style.display = isOpening ? 'block' : 'none';
        document.getElementById('adminMenuToggle')?.setAttribute('aria-expanded', String(isOpening));
    }

    function toggleFuturesMenu(event) {
        event.preventDefault();
        event.stopPropagation();
        const menu = document.getElementById('futuresMenu');
        menu.style.display = menu.style.display === 'none' ? 'block' : 'none';
        event.currentTarget.setAttribute('aria-expanded', String(menu.style.display !== 'none'));
    }

    function toggleStrategiesMenu(event) {
        event.preventDefault();
        event.stopPropagation();
        const menu = document.getElementById('strategiesMenu');
        menu.style.display = menu.style.display === 'none' ? 'block' : 'none';
        event.currentTarget.setAttribute('aria-expanded', String(menu.style.display !== 'none'));
    }

    function toggleChartMenu(event) {
        event.preventDefault();
        event.stopPropagation();
        const menu = document.getElementById(event.currentTarget.getAttribute('aria-controls'));
        const opening = menu.style.display === 'none';
        menu.style.display = opening ? (menu.id === 'chartMenu' ? 'block' : 'flex') : 'none';
        event.currentTarget.setAttribute('aria-expanded', String(opening));
    }

    function toggleDropUpMenu() {
        const menu = document.getElementById('dropup-menu');
        menu.style.display = menu.style.display === 'none' ? 'flex' : 'none';
    }
</script>
