<!DOCTYPE html>
@php $watheeqLocale = app()->getLocale() === 'en' ? 'en' : 'ar'; @endphp
<html lang="{{ $watheeqLocale }}" dir="{{ $watheeqLocale === 'ar' ? 'rtl' : 'ltr' }}" class="font-sans">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ page_title($__env->yieldContent('title', t('منظومة وثيق لإدارة الأعمال | Watheeq ERP'))) }}</title>
    <!-- Local Fast Cached Tailwind Engine -->
    <script src="/js/tailwind.js"></script>
    <!-- Instant Page Prefetcher for Instant Navigation -->
    <script src="/js/instantpage.js" type="module"></script>
    <!-- Offline Barcode & QR Scanner Engine (Zero Dependencies) -->
    <script src="/js/html5-qrcode.min.js"></script>
    <script src="/js/watheeq-scanner.js"></script>
    <!-- Google Fonts: Official Almarai + Plus Jakarta Sans Architecture -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Almarai:wght@300;400;700;800&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 RTL & Bootstrap Icons (Scoped for Enterprise Hubs & Modals) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        tailwind.config = {
            theme: {
                fontFamily: {
                    sans: ['"Plus Jakarta Sans"', '"Almarai"', 'sans-serif'],
                    mono: ['"Plus Jakarta Sans"', '"Almarai"', 'sans-serif']
                },
                extend: {
                    colors: {
                        ssc: {
                            green: '{{ $tenant->primary_color ?? "#1F2E4A" }}',
                            gold: '{{ $tenant->accent_color ?? "#1F2E4A" }}',
                            surface: '#CED4DA'
                        }
                    }
                }
            }
        }
    </script>
    <style>
        /* Map weights 500 and 600 directly to Almarai Bold to guarantee identical typeface everywhere */
        @font-face {
            font-family: 'Almarai';
            font-style: normal;
            font-weight: 500;
            font-display: swap;
            src: url(https://fonts.gstatic.com/s/almarai/v19/tssoApxBaigK_hnnS-aghng.ttf) format('truetype');
        }
        @font-face {
            font-family: 'Almarai';
            font-style: normal;
            font-weight: 600;
            font-display: swap;
            src: url(https://fonts.gstatic.com/s/almarai/v19/tssoApxBaigK_hnnS-aghng.ttf) format('truetype');
        }

        /* ── Universal Executive Typography: 100% Pure Almarai for Arabic + Plus Jakarta Sans for Latin/Numbers ── */
        *, *::before, *::after,
        html, body,
        h1, h2, h3, h4, h5, h6,
        p, span, a, label, div,
        button, input, select, textarea, optgroup, option,
        table, th, td, tr, thead, tbody, aside, header, nav, main, footer,
        .font-sans {
            font-family: 'Plus Jakarta Sans', 'Almarai', sans-serif !important;
            letter-spacing: normal !important;
            word-spacing: normal !important;
        }

        /* Guarantee that all bold/medium elements render with true Almarai 700 bold weight matching header */
        .font-medium, .font-semibold, .font-bold, .font-extrabold, .font-black,
        b, strong, h1, h2, h3, h4, h5, h6, th,
        nav a, button, .btn {
            font-weight: 700 !important;
        }

        /* ── Tabular Numbers Matching FaceAttend ── */
        .font-mono, td.font-mono, span.font-mono {
            font-family: 'Plus Jakarta Sans', 'Almarai', sans-serif !important;
            font-feature-settings: "tnum" 1;
            font-variant-numeric: tabular-nums;
        }

        body {
            background-color: #F8F9FA;
            line-height: 1.6;
            letter-spacing: normal !important;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            text-rendering: optimizeLegibility;
        }
        /* Responsive tables and forms modern polish */
        .card { border-radius: 0.75rem !important; }
        .form-control, .form-select { border-radius: 0.5rem !important; }
        .btn { border-radius: 0.5rem !important; }
        .table thead th { background-color: #F1F5F9 !important; color: #1E293B !important; font-weight: 700 !important; }
        /* Fix modal backdrops and layout flow */
        .modal-backdrop { z-index: 1040 !important; }
        .modal { z-index: 1050 !important; }

        /* ══════════════════════════════════════════════════════════════════
           WATHEEQ UNIVERSAL ENTERPRISE PRINT ENGINE
           Supports full A4 reports, tax declarations, ledgers & 80mm thermal
           ══════════════════════════════════════════════════════════════════ */
        @media print {
            /* 1. Global Reset: Crisp black-on-white paper layout */
            html, body {
                background: #ffffff !important;
                background-color: #ffffff !important;
                color: #000000 !important;
                font-family: 'Almarai', 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif !important;
                font-size: 10pt !important;
                line-height: 1.4 !important;
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                height: auto !important;
                min-height: 0 !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            /* 2. Strip Screen-Only Chrome & Navigation */
            .no-print,
            header,
            nav,
            aside,
            footer,
            button,
            .btn,
            input[type="button"],
            input[type="submit"],
            .modal-backdrop,
            #userSwitchMenu,
            #scannerModal,
            #cameraScannerModal,
            #testQrModal,
            #testStockQrModal {
                display: none !important;
                visibility: hidden !important;
            }

            /* 3. Expand Main Workspace to 100% Paper Width */
            main,
            .max-w-7xl,
            .max-w-4xl,
            .max-w-xl,
            .max-w-2xl,
            .space-y-6,
            .space-y-4 {
                max-width: 100% !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                border: none !important;
                box-shadow: none !important;
                overflow: visible !important;
            }

            /* 4. Multi-Page Table & Accounting Ledger Formatting */
            table {
                width: 100% !important;
                border-collapse: collapse !important;
                page-break-inside: auto !important;
            }
            thead {
                display: table-header-group !important;
            }
            tr {
                page-break-inside: avoid !important;
                page-break-after: auto !important;
            }
            th, td {
                border: 1px solid #cbd5e1 !important;
                padding: 5px 8px !important;
                color: #000000 !important;
                font-size: 9.5pt !important;
            }
            th {
                background-color: #f1f5f9 !important;
                color: #0f172a !important;
                font-weight: 700 !important;
            }

            /* Remove shadows, flatten rounded corners for crisp ink */
            * {
                box-shadow: none !important;
                text-shadow: none !important;
            }
            .rounded-2xl, .rounded-xl, .rounded-lg, .rounded {
                border-radius: 4px !important;
            }
            .border, .border-2, .border-b, .border-t {
                border-color: #cbd5e1 !important;
            }

            /* 5. Isolated Print Target Mode (Triggered by watheeqPrint) */
            body.watheeq-printing-active > *:not(#watheeqPrintHost) {
                display: none !important;
                visibility: hidden !important;
            }
            body.watheeq-printing-active #watheeqPrintHost {
                display: block !important;
                visibility: visible !important;
                position: static !important;
                margin: 0 auto !important;
                padding: 0 !important;
                background: #ffffff !important;
                width: 100% !important;
            }
            body.watheeq-printing-active #watheeqPrintHost * {
                visibility: visible !important;
            }
            /* Hide any internal action buttons inside cloned content */
            body.watheeq-printing-active #watheeqPrintHost button,
            body.watheeq-printing-active #watheeqPrintHost .no-print {
                display: none !important;
            }

            /* 80mm POS Thermal Receipt Styling */
            body.watheeq-print-thermal #watheeqPrintHost {
                width: 76mm !important;
                max-width: 76mm !important;
                margin: 0 auto !important;
                font-family: 'Plus Jakarta Sans', 'Almarai', monospace !important;
                font-size: 9.5pt !important;
                line-height: 1.35 !important;
            }
            body.watheeq-print-thermal #watheeqPrintHost table {
                border: none !important;
            }
            body.watheeq-print-thermal #watheeqPrintHost th,
            body.watheeq-print-thermal #watheeqPrintHost td {
                border-top: 1px dashed #64748b !important;
                border-bottom: 1px dashed #64748b !important;
                border-left: none !important;
                border-right: none !important;
                padding: 3px 0 !important;
                background: transparent !important;
            }

            /* Barcode / QR Label Sticker Styling */
            body.watheeq-print-label #watheeqPrintHost {
                width: 65mm !important;
                max-width: 65mm !important;
                margin: 0 auto !important;
                text-align: center !important;
            }

            /* 6. Standard Print Page Margins */
            @page {
                size: auto;
                margin: 8mm 10mm 8mm 10mm;
            }
        }
    </style>
</head>
<body class="min-h-screen flex flex-col text-gray-800 font-sans">

    <!-- Top Utility Ribbon in Legal Eminence Palette (Clean, Uncluttered) -->
    <header class="w-full text-white shadow-md z-30 sticky top-0 no-print" style="background-color: {{ $tenant->primary_color ?? '#1F2E4A' }};">
        <div class="bg-[#18243A] text-white text-xs py-1.5 px-4 sm:px-8 flex justify-between items-center border-b border-[#2A3B5C]/60">
            <div class="flex items-center gap-3 text-[11px] text-[#CED4DA]">
                <span class="font-medium text-white/90">{{ t('منظومة وثيق السحابية لإدارة الأعمال') }}</span>
                <span class="text-white/30">•</span>
                <span>{{ date('Y-m-d') }}</span>
            </div>
            <div class="flex items-center gap-3 text-[11px]">
                <span class="text-[#CED4DA]">{{ t('العملة:') }} <strong class="text-white font-mono">{{ $tenant->currency ?? 'JOD' }}</strong> ({{ $tenant->tax_rate ?? 16 }}% {{ t('ض.م') }})</span>
                <span class="text-white/30">|</span>
                <span class="text-[#CED4DA]">{{ t('الرقم الضريبي:') }} <strong class="text-white font-mono">{{ $tenant->tax_number ?? '1004829103' }}</strong></span>
            </div>
        </div>

        <!-- Corporate Brand Header (Pure Executive Typography, Zero Icons) -->
        <div class="w-full px-4 sm:px-8 py-2.5 flex justify-between items-center">
            <!-- Brand Identity: Watheeq | وثيق -->
            <a href="{{ route('erp.dashboard') }}" class="block">
                <div class="flex items-center gap-2">
                    <h1 class="text-xl font-bold tracking-tight text-white">{{ t('وثيق | Watheeq') }}</h1>
                    <span class="bg-white/15 text-[10px] text-white font-bold px-2 py-0.5 rounded border border-white/20 font-mono">ERP Suite</span>
                </div>
                <p class="text-xs text-[#CED4DA] font-medium">{{ $tenant->name ?? t('وثيق لإدارة الأعمال') }}</p>
            </a>

            <!-- User Account Profile Dropdown & Tenant Switcher -->
            <div class="flex items-center gap-2 sm:gap-3">
                <!-- Company / Tenant Switcher Dropdown (If more than 1 tenant exists or admin) -->
                @if(isset($allTenants) && count($allTenants) > 1)
                <div class="relative">
                    <button type="button" onclick="document.getElementById('tenantSwitchMenu').classList.toggle('hidden')" class="flex items-center gap-1.5 bg-white/15 hover:bg-white/25 text-white px-2.5 py-1.5 rounded-lg border border-white/20 transition text-xs font-bold" title="{{ t('تبديل المنشأة / الفرع') }}">
                        <span class="text-[11px]">🏢 {{ $tenant->name ?? t('المنشأة') }}</span>
                        <span class="text-[8px] text-white/70">▼</span>
                    </button>
                    <div id="tenantSwitchMenu" class="hidden absolute left-0 mt-2 w-56 bg-white text-gray-800 rounded-xl shadow-2xl border border-gray-200 py-2 z-50 text-xs">
                        <div class="px-3 py-1.5 border-b border-gray-100 font-bold text-gray-700 bg-gray-50 text-[11px]">
                            {{ t('المنشآت والشركات المتاحة') }}
                        </div>
                        <div class="max-h-48 overflow-y-auto divide-y divide-gray-50">
                            @foreach($allTenants as $t)
                                <a href="{{ route('erp.tenants.switch', $t->id) }}" class="flex items-center justify-between px-3 py-2 hover:bg-blue-50 transition {{ ($tenant->id ?? 1) == $t->id ? 'bg-blue-50/70 font-bold text-blue-900' : 'text-gray-700' }}">
                                    <span>{{ $t->name }}</span>
                                    @if(($tenant->id ?? 1) == $t->id)
                                        <span class="text-[9px] bg-blue-100 text-blue-800 font-bold px-1.5 py-0.5 rounded">{{ t('الحالية') }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
                @endif

                <!-- User Profile Dropdown -->
                <div class="relative">
                    <button type="button" onclick="document.getElementById('userSwitchMenu').classList.toggle('hidden')" class="flex items-center gap-2 bg-black/25 hover:bg-black/35 text-white px-3.5 py-1.5 rounded-lg border border-white/15 transition text-xs">
                        <div class="text-right">
                            <span class="block font-bold text-xs leading-none text-white">{{ $currentUser->name ?? t('المدير العام') }}</span>
                            <span class="block text-[10px] text-[#CED4DA] leading-tight mt-0.5">{{ t($currentUser->role_name_ar ?? t('مدير النظام')) }}</span>
                        </div>
                        <span class="text-[9px] text-white/70">▼</span>
                    </button>

                    <!-- Dropdown Menu -->
                    <div id="userSwitchMenu" class="hidden absolute left-0 mt-2 w-64 bg-white text-gray-800 rounded-xl shadow-2xl border border-gray-200 py-2 z-50 text-xs">
                        @if(($currentUser->role ?? '') === 'admin')
                            <div class="px-3.5 py-2 border-b border-gray-100 flex justify-between items-center bg-gray-50/70">
                                <span class="font-bold text-gray-700">{{ t('تبديل الحساب (للمشرف فقط)') }}</span>
                                <span class="text-[10px] text-gray-400">{{ t('تخصيص الواجهة') }}</span>
                            </div>
                            <div class="max-h-60 overflow-y-auto divide-y divide-gray-50">
                                @foreach($allUsers as $u)
                                    <a href="{{ route('erp.users.switch', $u->id) }}" class="flex items-center justify-between px-3.5 py-2.5 hover:bg-gray-100 transition {{ ($currentUser->id ?? null) == $u->id ? 'bg-blue-50 font-bold' : '' }}">
                                        <div>
                                            <div class="text-gray-900 font-bold">{{ $u->name }}</div>
                                            <div class="text-[10px] text-gray-500">{{ t($u->role_name_ar) }}</div>
                                        </div>
                                        @if(($currentUser->id ?? null) == $u->id)
                                            <span class="text-[10px] bg-emerald-100 text-emerald-800 font-bold px-1.5 py-0.5 rounded">{{ t('الحالي') }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <div class="px-3.5 py-2 border-b border-gray-100 bg-gray-50/70">
                                <div class="font-bold text-gray-800">{{ $currentUser->name ?? t('المستخدم') }}</div>
                                <div class="text-[10px] text-gray-500">{{ t($currentUser->role_name_ar ?? t('مدير')) }}</div>
                            </div>
                        @endif
                        <div class="border-t border-gray-100 p-2 bg-gray-50 space-y-1.5">
                            @if(($currentUser->role ?? '') === 'admin')
                                <a href="{{ route('erp.admin') }}" class="block w-full py-1.5 px-3 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-lg text-xs transition text-center shadow-sm">
                                    {{ t('لوحة الإدارة وتخصيص الحسابات') }}
                                </a>
                            @endif
                            <a href="{{ route('logout') }}" class="block w-full py-1.5 px-3 bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold rounded-lg text-xs transition text-center border border-rose-200">
                                {{ t('تسجيل الخروج من النظام') }}
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Language Switcher (AR / EN) — server-side locale (§16-02) -->
                <a href="{{ route('erp.language.switch', app()->getLocale() === 'en' ? 'ar' : 'en') }}" id="langToggleBtn" class="flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-black/20 hover:bg-black/30 text-white font-bold text-xs border border-white/15 transition" title="{{ t('تبديل اللغة / Switch Language') }}" rel="nofollow">
                    <span class="text-xs">🌐</span>
                    <span id="langLabel">{{ app()->getLocale() === 'en' ? t('العربية') : 'English' }}</span>
                </a>

                <!-- Admin Panel Direct Shortcut -->
                @if(($currentUser->role ?? '') === 'admin')
                    <a href="{{ route('erp.admin') }}" class="hidden md:flex items-center px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold text-xs border border-white/20 transition">
                        {{ t('لوحة الإدارة') }}
                    </a>
                @endif

                <!-- Logout Direct Button -->
                <a href="{{ route('logout') }}" class="flex items-center px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-rose-600 text-white font-bold text-xs border border-white/20 hover:border-rose-500 transition" title="{{ t('تسجيل الخروج') }}">
                    {{ t('خروج') }}
                </a>
            </div>
        </div>
    </header>

    <!-- Master Navigation Mega-Menu (Dynamically Filtered by Current User Interface Permissions) -->
    <nav class="bg-white border-b border-[#E6E7E9] shadow-sm sticky top-[76px] z-20 no-print">
        <div class="w-full px-4 sm:px-8">
            <div class="flex items-center space-x-1 space-x-reverse overflow-x-auto py-2 no-scrollbar text-xs md:text-sm font-semibold">
                @if(in_array('dashboard', $userModules))
                    <a href="{{ route('erp.dashboard') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.dashboard') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                        {{ t('الواجهة الرئيسية') }}
                    </a>
                @endif

                @if(in_array('definitions', $userModules))
                    <a href="{{ route('erp.definitions') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.definitions') || request()->routeIs('erp.price_lists') || request()->routeIs('erp.price_adjustment.editor') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                        {{ t('تعريفات') }}
                    </a>
                @endif

                @if(in_array('invoicing', $userModules))
                    <a href="{{ route('erp.invoicing.hub') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.invoicing.hub') || request()->routeIs('erp.invoices*') || request()->routeIs('erp.vouchers*') || request()->routeIs('erp.journals*') || request()->routeIs('erp.dispatches') || request()->routeIs('erp.stock_count') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                        {{ t('الفواتير والسندات') }}
                    </a>
                @endif

                @if(in_array('hr', $userModules))
                    <a href="{{ route('erp.hr') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.hr*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                        {{ t('الموارد البشرية (HR)') }}
                    </a>
                @endif

                @if(in_array('pos', $userModules))
                    <a href="{{ route('erp.pos.hub') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.pos*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                        {{ t('نقاط البيع (POS)') }}
                    </a>
                @endif

                @if(in_array('reports', $userModules))
                    <a href="{{ route('erp.reports') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.reports*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                        {{ t('التقارير المالية') }}
                    </a>
                @endif

                <a href="{{ route('erp.banking.reconciliation') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.banking*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('التسوية والمطابقة البنكية') }}">
                    {{ t('تسوية البنوك') }}
                </a>
                <a href="{{ route('erp.projects') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.projects*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('المشاريع والعطاءات والربحية') }}">
                    {{ t('المشاريع') }}
                </a>
                <a href="{{ route('erp.crm.index') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.crm*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('إدارة علاقات العملاء') }}">
                    CRM
                </a>
                <a href="{{ route('erp.field_service') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.field_service*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('الخدمة الميدانية والصيانة') }}">
                    {{ t('الصيانة الميدانية') }}
                </a>
                <a href="{{ route('erp.landed_costs') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.landed_costs*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('التكاليف الاستيرادية') }}">
                    {{ t('الاستيراد') }}
                </a>
                <a href="{{ route('erp.reports.cheques') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.reports.cheques') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('تقرير الشيكات') }}">
                    {{ t('تقرير الشيكات') }}
                </a>
                <a href="{{ route('erp.reports.stock_ledger') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.reports.stock_ledger') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('دفتر حركة المخزون') }}">
                    {{ t('دفتر المخزون') }}
                </a>
                <a href="{{ route('erp.reports.balance_sheet') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.reports.balance_sheet') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('قائمة المركز المالي') }}">
                    {{ t('الميزانية العمومية') }}
                </a>
                <a href="{{ route('erp.reports.income_statement') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.reports.income_statement') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('قائمة الدخل') }}">
                    {{ t('قائمة الدخل') }}
                </a>
                <a href="{{ route('erp.reports.cash_flow') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.reports.cash_flow') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('قائمة التدفقات النقدية') }}">
                    {{ t('التدفقات النقدية') }}
                </a>
                <a href="{{ route('erp.serials') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.serials') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('متابعة الأرقام التسلسلية') }}">
                    {{ t('الأرقام التسلسلية') }}
                </a>
                <a href="{{ route('erp.companies') }}" class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('erp.companies') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}" title="{{ t('الشركات والفروع وأسعار الصرف') }}">
                    {{ t('الشركات والفروع') }}
                </a>
            </div>
        </div>
    </nav>

    <!-- Master Layout Body with Clean Minimalist Sidebar -->
    <div class="w-full px-4 sm:px-8 py-5 flex-1 flex flex-col lg:flex-row gap-6">
        <!-- Main Workspace Canvas -->
        <main class="flex-1 min-w-0">
            @if(session('success'))
                <div class="mb-4 p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-bold no-print shadow-sm flex justify-between items-center">
                    <span>{{ session('success') }}</span>
                    <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900 font-bold">✕</button>
                </div>
            @endif

            @if(session('error'))
                <div class="mb-4 p-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-xs font-bold no-print shadow-sm flex justify-between items-center">
                    <span>{{ session('error') }}</span>
                    <button type="button" onclick="this.parentElement.remove()" class="text-rose-600 hover:text-rose-900 font-bold">✕</button>
                </div>
            @endif

            @if(isset($errors) && $errors->any())
                <div class="mb-4 p-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-xs font-bold no-print shadow-sm">
                    @foreach($errors->all() as $err)
                        <div>⚠ {{ $err }}</div>
                    @endforeach
                </div>
            @endif

            @yield('content')
        </main>

        <!-- Right Quick Actions & Tools Sidebar (Dynamically Filtered by Current User Preferences) -->
        <aside class="w-full lg:w-56 space-y-4 no-print flex-shrink-0">
            <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-3">
                <div class="border-b pb-2 flex justify-between items-center">
                    <span class="text-xs font-bold text-[#1F2E4A]">{{ t('الأدوات السريعة') }}</span>
                    <span class="text-[10px] text-[#1F2E4A] font-bold">{{ t('وثيق ERP') }}</span>
                </div>
                <div class="space-y-1.5 text-xs text-gray-700 font-medium">
                    @if(in_array('jofotara', $userTools))
                        <a href="{{ route('erp.jofotara.hub') }}" class="block p-1.5 rounded font-bold text-[#1F2E4A] bg-[#1F2E4A]/5 hover:bg-[#CED4DA] transition flex justify-between items-center">
                            <span>{{ t('الفوترة الوطنية (JoFotara)') }}</span>
                            <span class="text-[9px] bg-[#1F2E4A] text-white px-1.5 py-0.2 rounded font-mono">ISTD</span>
                        </a>
                    @endif
                    @if(in_array('taxes', $userTools))
                        <a href="{{ route('erp.taxes') }}" class="block p-1.5 rounded font-bold text-[#1F2E4A] hover:bg-[#CED4DA] transition flex justify-between items-center">
                            <span>{{ t('الضرائب والإقرار') }}</span>
                            <span class="text-[9px] bg-emerald-700 text-white px-1.5 py-0.2 rounded font-mono">16%</span>
                        </a>
                    @endif
                    @if(in_array('sales_invoice', $userTools))
                        <a href="{{ route('erp.invoices.editor', ['type' => 'sale']) }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('فاتورة مبيعات') }}</a>
                    @endif
                    @if(in_array('purchase_invoice', $userTools))
                        <a href="{{ route('erp.invoices.editor', ['type' => 'purchase']) }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('فاتورة مشتريات') }}</a>
                    @endif
                    @if(in_array('receipt_voucher', $userTools))
                        <a href="{{ route('erp.vouchers.editor', ['type' => 'receipt']) }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('سند قبض مالي') }}</a>
                    @endif
                    @if(in_array('payment_voucher', $userTools))
                        <a href="{{ route('erp.vouchers.payment_editor') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('سند صرف ودفع') }}</a>
                    @endif
                    @if(in_array('journal_voucher', $userTools))
                        <a href="{{ route('erp.journals.editor') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('سند قيد يومية') }}</a>
                    @endif
                    @if(in_array('cheques', $userTools))
                        <a href="{{ route('erp.cheques') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('حافظة الشيكات') }}</a>
                    @endif

                    <div class="pt-2 mt-2 border-t border-gray-100 text-[10px] font-bold text-gray-400 px-1.5">{{ t('العمليات المتخصصة') }}</div>
                    <a href="{{ route('erp.procurement.matching') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('المطابقة الثلاثية') }}</a>
                    <a href="{{ route('erp.assets.hub') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('الأصول الثابتة') }}</a>
                    <a href="{{ route('erp.vouchers.installments') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('سند الأقساط') }}</a>

                    <div class="pt-2 mt-2 border-t border-gray-100 text-[10px] font-bold text-gray-400 px-1.5">{{ t('الإعدادات والأدوات') }}</div>
                    <a href="{{ route('erp.fiscal.index') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('الفترات المحاسبية وإقفال السنة') }}</a>
                    <a href="{{ route('erp.settings.print_options') }}" class="block p-1.5 rounded hover:bg-amber-50 text-amber-800 transition">{{ t('خيارات الطباعة') }}</a>
                    <a href="{{ route('erp.settings.preferences') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('خصائص البرنامج') }}</a>
                    <a href="{{ route('erp.webhooks') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('الويبهوك الموقّع (Webhooks)') }}</a>
                    @if(in_array('hotels', $userModules))
                        <a href="{{ route('erp.hotels') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('إدارة الفنادق') }}</a>
                    @endif
                    <a href="{{ route('erp.ai.assistant') }}" class="block p-1.5 rounded hover:bg-indigo-50 text-indigo-800 transition font-bold">{{ t('المساعد الذكي (AI)') }}</a>
                    <a href="{{ route('erp.admin') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition font-bold text-[#1F2E4A]">{{ t('تخصيص الواجهة') }}</a>
                </div>
            </div>

            <div class="bg-[#1F2E4A] text-white p-4 rounded-xl shadow-sm space-y-2 border border-[#1F2E4A]/40">
                <span class="text-xs font-bold text-[#CED4DA] block">{{ t('منظومة وثيق لإدارة الأعمال') }}</span>
                <p class="text-[11px] text-gray-200 leading-relaxed">
                    {{ t('حلول سحابية ومحاسبية متكاملة معتمدة للامتثال الضريبي والفوترة الإلكترونية (ISTD).') }}
                </p>
                <div class="pt-2 border-t border-white/10 text-[10px] text-[#CED4DA] font-mono">
                    Watheeq ERP Suite v2.0
                </div>
            </div>
        </aside>
    </div>

    <!-- Footer in Corporate Palette -->
    <footer class="bg-[#1F2E4A] text-white/80 py-5 border-t-4 border-[#1F2E4A] mt-auto no-print">
        <div class="w-full px-4 sm:px-8 flex flex-col sm:flex-row justify-between items-center gap-3 text-xs">
            <div>
                <p class="font-semibold text-white">{{ t('منظومة وثيق لإدارة الأعمال (Watheeq ERP) ©') }} {{ date('Y') }}</p>
                <p class="text-[11px] text-[#CED4DA]">{{ t('نظام محاسبي وإداري متكامل معتمد للامتثال الضريبي والفوترة الوطنية الأردنية') }}</p>
            </div>
            <div class="flex items-center gap-4 text-xs font-medium">
                <span>{{ t('طباعة مزدوجة (A4 و Thermal 80mm)') }}</span>
                <span>•</span>
                <span>{{ t('ربط فوري بنظام الفوترة الوطني JoFotara') }}</span>
                <span>•</span>
                <span>{{ t('ربط تكاملي كامل للوحدات المالية') }}</span>
            </div>
        </div>
    </footer>

    <!-- Dedicated Host for Isolated Document / Receipt / Voucher Printing -->
    <div id="watheeqPrintHost" class="hidden"></div>

    <script>
        /**
         * Watheeq Universal Enterprise Print Function
         * Clones any target element (modal, invoice, receipt, voucher) into an isolated
         * top-level host before printing, avoiding any modal backdrop or overflow issues.
         */
        window.watheeqPrint = function(target, mode = 'a4') {
            var el = typeof target === 'string' ? document.getElementById(target) : target;
            if (!el) {
                window.print();
                return;
            }

            var printHost = document.getElementById('watheeqPrintHost');
            if (!printHost) {
                printHost = document.createElement('div');
                printHost.id = 'watheeqPrintHost';
                document.body.appendChild(printHost);
            }

            // Clone target node cleanly and unhide
            printHost.innerHTML = '';
            var clone = el.cloneNode(true);
            clone.classList.remove('hidden');
            clone.style.display = 'block';
            printHost.appendChild(clone);
            printHost.classList.remove('hidden');

            // Apply mode classes to body
            document.body.classList.remove('watheeq-print-thermal', 'watheeq-print-label', 'watheeq-print-a4');
            document.body.classList.add('watheeq-printing-active');
            if (mode === 'thermal') {
                document.body.classList.add('watheeq-print-thermal');
            } else if (mode === 'label') {
                document.body.classList.add('watheeq-print-label');
            } else {
                document.body.classList.add('watheeq-print-a4');
            }

            // Cleanup handler - fires strictly when print dialog closes or completes
            var cleanup = function() {
                document.body.classList.remove('watheeq-printing-active', 'watheeq-print-thermal', 'watheeq-print-label', 'watheeq-print-a4');
                if (printHost) {
                    printHost.classList.add('hidden');
                    printHost.innerHTML = '';
                }
                window.removeEventListener('afterprint', cleanup);
            };
            window.addEventListener('afterprint', cleanup, { once: true });

            // Reflow frame check before triggering print dialog
            requestAnimationFrame(function() {
                requestAnimationFrame(function() {
                    window.print();
                });
            });
        };

        // Client-Side Bilingual Toggle Engine (AR / EN)

        const watheeqDict = {
            'الواجهة الرئيسية': 'Dashboard',
            'تعريفات': 'Definitions',
            'الفواتير والسندات': 'Invoices & Vouchers',
            'الضرائب والإقرار': 'Taxes & ISTD',
            'الموارد البشرية (HR)': 'HR & Payroll',
            'إدارة الفنادق': 'Hotels',
            'نقاط البيع (POS)': 'POS',
            'التقارير المالية': 'Financial Reports',
            'الفوترة الوطنية': 'JoFotara',
            'خيارات الطباعة': 'Print Options',
            'خصائص البرنامج': 'Preferences',
            'سند الأقساط': 'Installments',
            'المشاريع': 'Projects',
            'المطابقة الثلاثية': '3-Way Matching',
            'تسوية البنوك': 'Bank Reconciliation',
            'الأصول الثابتة': 'Fixed Assets',
            'المساعد الذكي (AI)': 'AI Assistant',
            'تخصيص الواجهة': 'Customize UI',
            'لوحة الإدارة': 'Admin Panel',
            'خروج': 'Logout',
            'الشركة': 'Company',
            'تسجيل الخروج من النظام': 'Logout',
            'الأدوات السريعة': 'Quick Tools',
            'الفوترة الوطنية (JoFotara)': 'JoFotara E-Invoicing',
            'فاتورة مبيعات': 'Sales Invoice',
            'فاتورة مشتريات': 'Purchase Invoice',
            'سند قبض مالي': 'Receipt Voucher',
            'سند صرف ودفع': 'Payment Voucher',
            'سند قيد يومية': 'Journal Entry',
            'تعديل أسعار البيع': 'Price Adjustment',
            'تعديل راتب موظف': 'Salary Adjustment',
            'سجل النزلاء (فنادق)': 'Hotel Guests',
            'حافظة الشيكات': 'Cheque Portfolio',
            'إرساليات البضاعة': 'Dispatches',
            'دليل الهاتف': 'Phonebook',
            'المفكرة والمواعيد': 'Notepad',
            'نقطة البيع (POS)': 'POS Terminal',
            'التقارير والميزان': 'Reports & Trial Balance'
        };

        function applyLanguage(lang) {
            var html = document.documentElement;
            var label = document.getElementById('langLabel');
            if (lang === 'en') {
                html.setAttribute('dir', 'ltr');
                html.setAttribute('lang', 'en');
                if (label) label.textContent = 'العربية';
            } else {
                html.setAttribute('dir', 'rtl');
                html.setAttribute('lang', 'ar');
                if (label) label.textContent = 'English';
            }

            // Translate navigation, header, and sidebar links
            document.querySelectorAll('header a, nav a, aside a').forEach(function(el) {
                if (el.children.length > 0) return;
                var raw = (el.getAttribute('data-ar') || el.textContent).trim();
                if (!el.getAttribute('data-ar') && watheeqDict[raw]) {
                    el.setAttribute('data-ar', raw);
                }
                var arText = el.getAttribute('data-ar');
                if (arText && watheeqDict[arText]) {
                    el.textContent = (lang === 'en') ? watheeqDict[arText] : arText;
                }
            });
        }

        // §16-02: the locale is decided by the server (session); the small
        // navigation dictionary only mirrors it so the header links match.
        (function() {
            applyLanguage('{{ app()->getLocale() === 'en' ? 'en' : 'ar' }}');
        })();
    </script>
</body>
</html>
