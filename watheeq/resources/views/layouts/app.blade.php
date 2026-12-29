<!DOCTYPE html>
@php $watheeqLocale = app()->getLocale() === 'en' ? 'en' : 'ar'; @endphp
<html lang="{{ $watheeqLocale }}" dir="{{ $watheeqLocale === 'ar' ? 'rtl' : 'ltr' }}" class="font-sans">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ page_title(html_entity_decode($__env->yieldContent('title', t('منظومة وثيق لإدارة الأعمال | Watheeq ERP')), ENT_QUOTES, 'UTF-8')) }}</title>
    <!-- Local Fast Cached Tailwind Engine -->
    <script src="/js/tailwind.js"></script>
    <!-- Instant Page Prefetcher for Instant Navigation -->
    <script src="/js/instantpage.js" type="module"></script>
    <!-- Offline Barcode & QR Scanner Engine (Zero Dependencies) -->
    <script src="/js/html5-qrcode.min.js"></script>
    <script src="/js/watheeq-scanner.js"></script>
    <script>
        // Translated strings for the shared scanner script (see public/js/watheeq-scanner.js)
        window.WatheeqI18n = {
            noProductByCode: @json(t('لم يتم العثور على صنف بالرمز: ')),
            cameraStartFailed: @json(t('تعذر تشغيل الكاميرا. يرجى التأكد من صلاحيات المتصفح.')),
            noCamera: @json(t('لم يتم العثور على كاميرا موصولة بالجهاز.')),
            cameraPermission: @json(t('يرجى منح صلاحية الكاميرا للمتصفح.')),
            deviceCameraFailed: @json(t('تعذر تشغيل كاميرا الجهاز.')),
            scannerHint: @json(t('يمكنك مسح الأكواد فوراً عبر جهاز قارئ الباركود (Barcode Scanner) أو تفعيل كاميرا المتصفح.')),
            serverError: @json(t('خطأ في الاتصال بالخادم'))
        };
    </script>
    <!-- Local Self-Hosted Bootstrap 5 (RTL/LTR) & Bootstrap Icons (Zero External CDN Dependencies) -->
    <link rel="stylesheet" href="{{ $watheeqLocale === 'ar' ? '/vendor/bootstrap/bootstrap.rtl.min.css' : '/vendor/bootstrap/bootstrap.min.css' }}">
    <link rel="stylesheet" href="/vendor/bootstrap/bootstrap-icons.min.css">
    <script src="/vendor/bootstrap/bootstrap.bundle.min.js"></script>
    <!-- Self-Hosted Executive Fonts: Plus Jakarta Sans (EN) + Cairo (AR) -->
    <link rel="stylesheet" href="/css/fonts.css">
    <script>
        tailwind.config = {
            theme: {
                fontFamily: {
                    sans: ['"Plus Jakarta Sans"', 'Cairo', '-apple-system', 'BlinkMacSystemFont', '"Segoe UI"', 'sans-serif'],
                    mono: ['ui-monospace', 'SFMono-Regular', 'Menlo', 'monospace']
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
        /* ── Universal Executive Typography: Local Plus Jakarta Sans (EN) + Cairo (AR) ── */
        *, *::before, *::after,
        html, body,
        h1, h2, h3, h4, h5, h6,
        p, span, a, label, div,
        button, input, select, textarea, optgroup, option,
        table, th, td, tr, thead, tbody, aside, header, nav, main, footer,
        .font-sans {
            font-family: 'Plus Jakarta Sans', 'Cairo', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif !important;
            letter-spacing: normal !important;
            word-spacing: normal !important;
        }

        /* No text highlight */
        mark {
            background: transparent !important;
            color: inherit !important;
        }

        /* ── BiDi LTR Isolation Utility (QA-085) ── */
        .bidi-ltr {
            direction: ltr;
            unicode-bidi: isolate;
            display: inline-block;
        }
        td.bidi-ltr, th.bidi-ltr {
            display: table-cell !important;
        }

        /* Print-only helper (works reliably in both window.print() & iframe print engine) */
        .watheeq-print-only {
            display: none;
        }

        /* ── Tabular Numbers ── */
        .font-mono, td.font-mono, span.font-mono {
            font-family: 'Plus Jakarta Sans', 'Cairo', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif !important;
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
                font-family: 'Plus Jakarta Sans', 'Cairo', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif !important;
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

            /* 3. Expand Main Workspace to 100% Paper Width (QA-015: scoped to main containers only so inner cards keep borders/padding) */
            main,
            main > div {
                max-width: 100% !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                border: none !important;
                box-shadow: none !important;
                overflow: visible !important;
            }
            .max-w-7xl,
            .max-w-4xl,
            .max-w-xl,
            .max-w-2xl {
                max-width: 100% !important;
                width: 100% !important;
                margin-left: 0 !important;
                margin-right: 0 !important;
                box-shadow: none !important;
                overflow: visible !important;
            }

            /* Print-only letterhead visibility */
            .watheeq-print-only,
            .hidden.print\:block {
                display: block !important;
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
            /* QA-014: Prevent unreadable black-on-navy tfoot totals in printed reports */
            tfoot,
            tfoot tr,
            tfoot td,
            tfoot th {
                background-color: #f1f5f9 !important;
                color: #0f172a !important;
                font-weight: 800 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            tfoot td *,
            tfoot th * {
                color: #0f172a !important;
            }

            /* QA-015: Pagination guards for totals, QR blocks, signatures & cards */
            .print-avoid-break,
            .print-totals,
            .print-qr-block,
            .print-signatures,
            tfoot,
            figure {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }

            /* QA-031: Flatten form inputs/selects into clean paper text when printed */
            .print-flatten-inputs input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]),
            .print-flatten-inputs select,
            .print-flatten-inputs textarea {
                border: none !important;
                background: transparent !important;
                box-shadow: none !important;
                appearance: none !important;
                -webkit-appearance: none !important;
                -moz-appearance: none !important;
                padding: 0 !important;
                color: #000000 !important;
                font-weight: 600 !important;
                resize: none !important;
                overflow: visible !important;
            }
            .print-flatten-inputs select::-ms-expand {
                display: none !important;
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

            /* 5. Standard Print Page Margins */
            @page {
                size: auto;
                margin: 8mm 10mm 8mm 10mm;
            }
        }
    </style>
</head>
<body class="min-h-screen flex flex-col text-gray-800 font-sans">

    <!-- Sticky Header Wrapper (Includes Top Utility Ribbon, Brand Header & Nested Mega-Menu Nav — QA-080 zero overlap) -->
    <header class="w-full shadow-md z-30 sticky top-0 no-print">
        <div class="w-full text-white" style="background-color: {{ $tenant->primary_color ?? '#1F2E4A' }};">
        <div class="bg-[#18243A] text-white text-xs py-1.5 px-3 sm:px-8 flex flex-wrap justify-between items-center gap-x-3 gap-y-1 border-b border-[#2A3B5C]/60">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-[#CED4DA] min-w-0">
                <span class="font-medium text-white/90 truncate">{{ t('منظومة وثيق السحابية لإدارة الأعمال') }}</span>
                <span class="text-white/30">•</span>
                <span class="bidi-ltr font-mono">{{ date('Y-m-d') }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] min-w-0">
                @php
                    $fmtTaxRate = rtrim(rtrim(number_format((float) ($tenant->tax_rate ?? 16), 2, '.', ''), '0'), '.');
                    $headerTenantName = ($watheeqLocale === 'en' && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
                @endphp
                <span class="text-[#CED4DA]">{{ t('العملة:') }} <strong class="text-white font-mono">{{ $tenant->currency ?? 'JOD' }}</strong> ({{ $fmtTaxRate }}% {{ t('ض.م') }})</span>
                <span class="text-white/30">|</span>
                <span class="text-[#CED4DA]">{{ t('الرقم الضريبي:') }} <strong class="text-white font-mono bidi-ltr">{{ $tenant->tax_number ?? '—' }}</strong></span>
            </div>
        </div>

        <!-- Corporate Brand Header (Pure Executive Typography, Clean Bootstrap Icons) -->
        <div class="w-full px-3 sm:px-8 py-2.5 flex flex-wrap gap-2 justify-between items-center">
            <!-- Brand Identity: Watheeq | وثيق -->
            <a href="{{ route('erp.dashboard') }}" class="block min-w-0 max-w-full flex-1 sm:flex-initial">
                <div class="flex items-center gap-2">
                    <h1 class="text-base sm:text-xl font-bold tracking-tight text-white truncate">{{ $watheeqLocale === 'en' ? 'Watheeq ERP' : 'وثيق | Watheeq' }}</h1>
                    <span class="hidden sm:inline-block bg-white/15 text-[10px] text-white font-bold px-2 py-0.5 rounded border border-white/20 font-mono shrink-0">ERP Suite</span>
                </div>
                <p class="text-[11px] sm:text-xs text-[#CED4DA] font-medium truncate">{{ $headerTenantName }}</p>
            </a>

            <!-- User Account Profile Dropdown & Responsive Actions -->
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 max-w-full">

                <!-- Mobile Navigation Drawer Toggle (< md) (QA-036) -->
                <button type="button" id="mobileNavToggleBtn" onclick="window.watheeqToggleMobileNav()" aria-expanded="false" aria-controls="watheeqMobileNavDrawer" class="md:hidden flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/15 hover:bg-white/25 text-white font-bold text-xs border border-white/20 transition cursor-pointer">
                    <i class="bi bi-list text-lg leading-none" aria-hidden="true"></i>
                    <span>{{ t('القائمة') }}</span>
                </button>

                <!-- User Profile Dropdown -->
                <div class="relative" data-header-dropdown>
                    <button type="button" onclick="window.watheeqToggleHeaderMenu('userSwitchMenu', event)" class="flex items-center gap-1.5 sm:gap-2 bg-black/25 hover:bg-black/35 text-white px-2.5 sm:px-3.5 py-1 sm:py-1.5 rounded-lg border border-white/15 transition text-xs max-w-full">
                        <div class="{{ $watheeqLocale === 'en' ? 'text-left' : 'text-right' }} min-w-0">
                            <span class="block font-bold text-[11px] sm:text-xs leading-none text-white truncate max-w-[115px] sm:max-w-none">{{ $currentUser && $currentUser->name ? t($currentUser->name) : t('المدير العام') }}</span>
                            <span class="block text-[9px] sm:text-[10px] text-[#CED4DA] leading-tight mt-0.5 truncate max-w-[115px] sm:max-w-none">{{ t($currentUser->role_name_ar ?? t('مدير النظام')) }}</span>
                        </div>
                        <span class="text-[9px] text-white/70 shrink-0">▼</span>
                    </button>

                    <!-- Dropdown Menu -->
                    <div id="userSwitchMenu" data-header-menu class="hidden absolute end-0 mt-2 w-64 max-w-[calc(100vw-1.5rem)] bg-white text-gray-800 rounded-xl shadow-2xl border border-gray-200 py-2 z-50 text-xs">
                        @if(($currentUser->role ?? '') === 'admin')
                            <div class="px-3.5 py-2 border-b border-gray-100 flex justify-between items-center bg-gray-50/70">
                                <span class="font-bold text-gray-700">{{ t('تبديل الحساب (للمشرف فقط)') }}</span>
                                <span class="text-[10px] text-slate-600">{{ t('تخصيص الواجهة') }}</span>
                            </div>
                            <div class="max-h-60 overflow-y-auto divide-y divide-gray-50">
                                @foreach($allUsers as $u)
                                    <a href="{{ route('erp.users.switch', $u->id) }}" data-no-instant class="flex items-center justify-between px-3.5 py-2.5 hover:bg-gray-100 transition {{ ($currentUser->id ?? null) == $u->id ? 'bg-blue-50 font-bold' : '' }}">
                                        <div>
                                            <div class="text-gray-900 font-bold">{{ $u->name }}</div>
                                            <div class="text-[10px] text-slate-600">{{ t($u->role_name_ar) }}</div>
                                        </div>
                                        @if(($currentUser->id ?? null) == $u->id)
                                            <span class="text-[10px] bg-emerald-100 text-emerald-800 font-bold px-1.5 py-0.5 rounded">{{ t('الحالي') }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <div class="px-3.5 py-2 border-b border-gray-100 bg-gray-50/70">
                                <div class="font-bold text-gray-800">{{ $currentUser && $currentUser->name ? t($currentUser->name) : t('المستخدم') }}</div>
                                <div class="text-[10px] text-slate-600">{{ t($currentUser->role_name_ar ?? t('مدير')) }}</div>
                            </div>
                        @endif
                        <div class="border-t border-gray-100 p-2 bg-gray-50 space-y-1.5">
                            @if(!empty($isPlatformAdmin))
                                <a href="{{ route('erp.platform.approvals') }}" class="block w-full py-1.5 px-3 bg-amber-50 hover:bg-amber-100 text-amber-900 font-bold rounded-lg text-xs transition text-center border border-amber-300">
                                    {{ t(' إدارة المنصة والموافقات') }}
                                </a>
                            @endif
                            <a href="{{ route('erp.security.2fa') }}" class="block w-full py-1.5 px-3 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold rounded-lg text-xs transition text-center border border-emerald-200">
                                {{ t(' التحقق الثنائي (2FA / MFA)') }}
                            </a>
                            @if(($currentUser->role ?? '') === 'admin')
                                <a href="{{ route('erp.company.backup') }}" class="block w-full py-1.5 px-3 bg-sky-50 hover:bg-sky-100 text-sky-900 font-bold rounded-lg text-xs transition text-center border border-sky-200">
                                    {{ t(' نسختي الاحتياطية ونقل البيانات') }}
                                </a>
                                <a href="{{ route('erp.admin') }}" class="block w-full py-1.5 px-3 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-lg text-xs transition text-center shadow-sm">
                                    {{ t('لوحة الإدارة وتخصيص الحسابات') }}
                                </a>
                            @endif
                            <form method="POST" action="{{ route('logout') }}" class="m-0">
                                @csrf
                                <button type="submit" class="block w-full py-1.5 px-3 bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold rounded-lg text-xs transition text-center border border-rose-200 cursor-pointer">
                                    {{ t('تسجيل الخروج من النظام') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Live Operational Notifications Bell (QA-036) -->
                @if(($erpAlerts['total'] ?? 0) >= 0 && $currentUser)
                <div class="relative" data-header-dropdown>
                    <button type="button" onclick="window.watheeqToggleHeaderMenu('erpAlertsMenu', event)" class="relative flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-black/20 hover:bg-black/30 text-white font-bold text-xs border border-white/15 transition cursor-pointer" title="{{ t('التنبيهات التشغيلية المباشرة') }}" aria-label="{{ t('التنبيهات التشغيلية المباشرة') }}">
                        <i class="bi bi-bell text-sm leading-none" aria-hidden="true"></i>
                        @if(($erpAlerts['total'] ?? 0) > 0)
                            <span class="px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-mono font-black leading-none animate-pulse">{{ $erpAlerts['total'] }}</span>
                        @endif
                    </button>
                    <div id="erpAlertsMenu" data-header-menu class="hidden absolute end-0 mt-2 w-72 max-w-[calc(100vw-1.5rem)] bg-white text-gray-800 rounded-xl shadow-2xl border border-gray-200 py-2 z-50 text-xs">
                        <div class="px-3.5 py-1.5 border-b font-black text-[#1F2E4A] bg-gray-50 text-[11px] flex items-center justify-between">
                            <span>{{ t('مركز التنبيهات المباشرة') }}</span>
                            <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[9px] font-bold">{{ t('هام') }}</span>
                        </div>
                        @if(!empty($isPlatformAdmin))
                            <a href="{{ route('erp.platform.approvals') }}" class="flex justify-between items-center px-3.5 py-2.5 hover:bg-rose-50/70 border-b border-gray-100 {{ ($erpAlerts['pending_signups'] ?? 0) > 0 ? 'bg-rose-50/40 font-bold' : '' }}">
                                <span class="flex items-center gap-1.5">
                                    <span class="px-1.5 py-0.5 rounded bg-rose-600 text-white text-[9px] font-bold">{{ t('هام') }}</span>
                                    <span>{{ t('طلبات تسجيل شركات جديدة') }}</span>
                                </span>
                                <span class="px-2 py-0.5 rounded-full font-mono text-[10px] font-bold {{ ($erpAlerts['pending_signups'] ?? 0) > 0 ? 'bg-rose-600 text-white' : 'bg-gray-100 text-slate-600' }}">{{ $erpAlerts['pending_signups'] ?? 0 }}</span>
                            </a>
                        @endif
                        <a href="{{ route('erp.products') }}" class="flex justify-between items-center px-3.5 py-2 hover:bg-gray-50">
                            <span class="flex items-center gap-1.5">
                                <span class="px-1.5 py-0.5 rounded bg-amber-500 text-white text-[9px] font-bold">{{ t('هام') }}</span>
                                <span>{{ t('أصناف وصلت حد الطلب') }}</span>
                            </span>
                            <span class="px-2 py-0.5 rounded-full font-mono text-[10px] font-bold {{ ($erpAlerts['low_stock'] ?? 0) > 0 ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-slate-600' }}">{{ $erpAlerts['low_stock'] ?? 0 }}</span>
                        </a>
                        <a href="{{ route('erp.cheques') }}" class="flex justify-between items-center px-3.5 py-2 hover:bg-gray-50">
                            <span class="flex items-center gap-1.5">
                                <span class="px-1.5 py-0.5 rounded bg-rose-600 text-white text-[9px] font-bold">{{ t('هام') }}</span>
                                <span>{{ t('شيكات مستحقة خلال 7 أيام') }}</span>
                            </span>
                            <span class="px-2 py-0.5 rounded-full font-mono text-[10px] font-bold {{ ($erpAlerts['due_cheques'] ?? 0) > 0 ? 'bg-rose-100 text-rose-800' : 'bg-gray-100 text-slate-600' }}">{{ $erpAlerts['due_cheques'] ?? 0 }}</span>
                        </a>
                        <a href="{{ route('erp.reports.expiry') }}" class="flex justify-between items-center px-3.5 py-2 hover:bg-gray-50">
                            <span class="flex items-center gap-1.5">
                                <span class="px-1.5 py-0.5 rounded bg-rose-600 text-white text-[9px] font-bold">{{ t('هام') }}</span>
                                <span>{{ t('أصناف تقارب انتهاء الصلاحية') }}</span>
                            </span>
                            <span class="px-2 py-0.5 rounded-full font-mono text-[10px] font-bold {{ ($erpAlerts['expiring'] ?? 0) > 0 ? 'bg-rose-100 text-rose-800' : 'bg-gray-100 text-slate-600' }}">{{ $erpAlerts['expiring'] ?? 0 }}</span>
                        </a>
                    </div>
                </div>
                @endif

                <!-- Language Switcher (AR / EN) — server-side locale (§16-02, QA-036) -->
                <a href="{{ route('erp.language.switch', app()->getLocale() === 'en' ? 'ar' : 'en') }}" id="langToggleBtn" data-no-instant class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-black/20 hover:bg-black/30 text-white font-bold text-xs border border-white/15 transition" title="{{ t('تبديل اللغة / Switch Language') }}" rel="nofollow">
                    <i class="bi bi-globe text-xs leading-none" aria-hidden="true"></i>
                    <span id="langLabel">{{ app()->getLocale() === 'en' ? t('العربية') : 'English' }}</span>
                </a>

                <!-- Admin Panel Direct Shortcut -->
                @if(($currentUser->role ?? '') === 'admin')
                    <a href="{{ route('erp.admin') }}" class="hidden md:flex items-center px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold text-xs border border-white/20 transition">
                        {{ t('لوحة الإدارة') }}
                    </a>
                @endif

                <!-- Logout Direct Button (POST CSRF Protected — QA-077) -->
                <form method="POST" action="{{ route('logout') }}" class="m-0">
                    @csrf
                    <button type="submit" class="flex items-center px-2 sm:px-2.5 py-1 sm:py-1.5 rounded-lg bg-white/10 hover:bg-rose-600 text-white font-bold text-xs border border-white/20 hover:border-rose-500 transition cursor-pointer" title="{{ t('تسجيل الخروج') }}">
                        {{ t('خروج') }}
                    </button>
                </form>
            </div>
        </div>
        </div>

        @php
            $can = $canPerm ?? static fn (string $p): bool => true;
            $hasMod = isset($hasModule) && is_callable($hasModule) ? $hasModule : static fn (string $m): bool => true;
            $isAdmin = ($currentUser->role ?? '') === 'admin';
            $navBtnPad = $watheeqLocale === 'en' ? 'px-2.5 py-1.5 text-[12px] whitespace-nowrap' : 'px-3 py-2 text-xs md:text-[13px] whitespace-nowrap';
        @endphp

        <!-- Master Navigation Mega-Menu (Nested inside sticky <header> for zero scroll overlap — QA-080) -->
        <nav class="hidden md:block bg-white text-gray-800 border-b border-[#E6E7E9]">
        <div class="w-full px-4 sm:px-6">
            <div class="flex flex-wrap items-center gap-0.5 py-1.5 font-semibold">
                @if($can('dashboard.view'))
                    <div class="relative group">
                        <a href="{{ route('erp.dashboard') }}" class="inline-flex items-center gap-1 {{ $navBtnPad }} rounded-lg transition {{ request()->routeIs('erp.dashboard') || request()->routeIs('erp.insights*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                            {{ t('الواجهة الرئيسية') }} @if($can('reports.view'))<span class="text-[10px]">▾</span>@endif
                        </a>
                        @if($can('reports.view'))
                            <div class="hidden group-hover:block absolute start-0 top-full pt-1 w-48 z-50">
                                <div class="bg-white border border-gray-200 rounded-lg shadow-lg py-1">
                                    <a href="{{ route('erp.dashboard') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الواجهة الرئيسية') }}</a>
                                    <a href="{{ route('erp.insights') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('لوحة المؤشرات') }}</a>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

                @if($hasMod('accounting') && ($can('accounting.view') || $can('taxes.view')))
                    <div class="relative group">
                        <button type="button" class="inline-flex items-center gap-1 {{ $navBtnPad }} rounded-lg transition {{ request()->routeIs('erp.accounts*') || request()->routeIs('erp.journals*') || request()->routeIs('erp.fiscal*') || request()->routeIs('erp.recurring*') || request()->routeIs('erp.amortisation*') || request()->routeIs('erp.budgets*') || request()->routeIs('erp.write_offs*') || request()->routeIs('erp.consolidation*') || request()->routeIs('erp.tax_classification*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                            {{ t('المحاسبة والإقفال') }} <span class="text-[10px]">▾</span>
                        </button>
                        <div class="hidden group-hover:block absolute start-0 top-full pt-1 w-56 z-50">
                            <div class="bg-white border border-gray-200 rounded-lg shadow-lg py-1">
                                @if($can('accounting.view'))
                                    <a href="{{ route('erp.accounts') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('شجرة الحسابات') }}</a>
                                    <a href="{{ route('erp.journals.editor') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('سند قيد يومية') }}</a>
                                    <a href="{{ route('erp.fiscal.index') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الفترات المحاسبية وإقفال السنة') }}</a>
                                    <a href="{{ route('erp.recurring') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('القيود الدورية') }}</a>
                                    <a href="{{ route('erp.amortisation') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الاستحقاقات') }}</a>
                                    <a href="{{ route('erp.budgets') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الموازنات') }}</a>
                                    <a href="{{ route('erp.write_offs') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الديون المعدومة') }}</a>
                                    <a href="{{ route('erp.consolidation') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('التوحيد') }}</a>
                                @endif
                                @if($can('taxes.view'))
                                    <a href="{{ route('erp.taxes') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الضرائب والإقرار') }}</a>
                                    <a href="{{ route('erp.tax_classification') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('تصنيف الضريبة') }}</a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if($hasMod('pos') && $can('pos.view'))
                    <div class="relative group">
                        <a href="{{ route('erp.pos.hub') }}" class="inline-flex items-center gap-1 {{ $navBtnPad }} rounded-lg transition {{ request()->routeIs('erp.pos*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                            {{ t('نقاط البيع (POS)') }} <span class="text-[10px]">▾</span>
                        </a>
                        <div class="hidden group-hover:block absolute start-0 top-full pt-1 w-52 z-50">
                            <div class="bg-white border border-gray-200 rounded-lg shadow-lg py-1">
                                <a href="{{ route('erp.pos') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100 font-bold text-[#1F2E4A]">{{ t('شاشة الكاشير (POS)') }}</a>
                                <a href="{{ route('erp.pos.reports') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100 font-bold">{{ t('سجل فواتير والمبيعات (POS)') }}</a>
                                <a href="{{ route('erp.products') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الأصناف والباركود') }}</a>
                                <a href="{{ route('erp.pos.shifts') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('ورديات الكاشير') }}</a>
                                <a href="{{ route('erp.pos.campaigns') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الحملات والخصومات') }}</a>
                                <a href="{{ route('erp.pos.tables') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('خريطة الطاولات والصالة') }}</a>
                                <a href="{{ route('erp.pos.hub') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('مركز نقاط البيع') }}</a>
                            </div>
                        </div>
                    </div>
                @endif

                @if($hasMod('accounting') && ($can('invoicing.view') || $can('crm.view')))
                    <div class="relative group">
                        <button type="button" class="inline-flex items-center gap-1 {{ $navBtnPad }} rounded-lg transition {{ request()->routeIs('erp.invoicing.hub') || request()->routeIs('erp.invoices*') || request()->routeIs('erp.vouchers*') || request()->routeIs('erp.crm*') || request()->routeIs('erp.sales*') || request()->routeIs('erp.customer_portal*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                            {{ $can('crm.view') ? t('المبيعات والعملاء') : t('الفواتير والسندات') }} <span class="text-[10px]">▾</span>
                        </button>
                        <div class="hidden group-hover:block absolute start-0 top-full pt-1 w-52 z-50">
                            <div class="bg-white border border-gray-200 rounded-lg shadow-lg py-1">
                                @if($can('invoicing.view'))
                                    <a href="{{ route('erp.invoicing.hub') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الفواتير والسندات') }}</a>
                                    <a href="{{ route('erp.invoices.editor', ['type' => 'sale']) }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('فاتورة مبيعات') }}</a>
                                    <a href="{{ route('erp.vouchers.editor', ['type' => 'receipt']) }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('سند قبض مالي') }}</a>
                                @endif
                                @if($hasMod('projects') && $can('crm.view'))
                                    <a href="{{ route('erp.crm.index') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">CRM</a>
                                    <a href="{{ route('erp.crm.pipeline') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('مسار المبيعات') }}</a>
                                    <a href="{{ route('erp.sales.commercial') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الدورة التجارية') }}</a>
                                @endif
                                @if($can('contacts.manage'))
                                    <a href="{{ route('erp.contacts') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('العملاء والموردين') }}</a>
                                    <a href="{{ route('erp.customer_portal') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('بوابة العميل') }}</a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if($hasMod('inventory') && ($can('inventory.manage') || $can('purchasing.view')))
                    <div class="relative group">
                        <button type="button" class="inline-flex items-center gap-1 {{ $navBtnPad }} rounded-lg transition {{ request()->routeIs('erp.products*') || request()->routeIs('erp.landed_costs*') || request()->routeIs('erp.serials') || request()->routeIs('erp.reports.stock_ledger') || request()->routeIs('erp.procurement*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                            {{ t('المشتريات والمخزون') }} <span class="text-[10px]">▾</span>
                        </button>
                        <div class="hidden group-hover:block absolute start-0 top-full pt-1 w-52 z-50">
                            <div class="bg-white border border-gray-200 rounded-lg shadow-lg py-1">
                                @if($can('inventory.view'))
                                    <a href="{{ route('erp.products') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('سجل الأصناف') }}</a>
                                    <a href="{{ route('erp.inventory.stocktake') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('مطابقة الجرد الفعلي') }}</a>
                                    <a href="{{ route('erp.reports.expiry') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('تقارير الصلاحية والتشغيلات') }}</a>
                                    <a href="{{ route('erp.serials') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الأرقام التسلسلية') }}</a>
                                @endif
                                @if($can('reports.view'))
                                    <a href="{{ route('erp.reports.stock_ledger') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('دفتر المخزون') }}</a>
                                @endif
                                @if($can('purchasing.view'))
                                    <a href="{{ route('erp.landed_costs') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الاستيراد') }}</a>
                                    <a href="{{ route('erp.procurement.matching') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('المطابقة الثلاثية') }}</a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if($hasMod('accounting') && ($can('banking.view') || $can('cheques.view')))
                    <div class="relative group">
                        <button type="button" class="inline-flex items-center gap-1 {{ $navBtnPad }} rounded-lg transition {{ request()->routeIs('erp.banking*') || request()->routeIs('erp.cheques*') || request()->routeIs('erp.collections*') || request()->routeIs('erp.dunning*') || request()->routeIs('erp.reports.cheques') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                            {{ t('البنوك والتحصيل') }} <span class="text-[10px]">▾</span>
                        </button>
                        <div class="hidden group-hover:block absolute start-0 top-full pt-1 w-52 z-50">
                            <div class="bg-white border border-gray-200 rounded-lg shadow-lg py-1">
                                @if($can('banking.view'))
                                    <a href="{{ route('erp.banking.reconciliation') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('تسوية البنوك') }}</a>
                                @endif
                                @if($can('cheques.view'))
                                    <a href="{{ route('erp.cheques') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('حافظة الشيكات') }}</a>
                                    <a href="{{ route('erp.reports.cheques') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('تقرير الشيكات') }}</a>
                                @endif
                                @if($can('accounting.view'))
                                    <a href="{{ route('erp.collections') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('التحصيل والتنبيهات') }}</a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if($hasMod('hr') && $can('hr.view'))
                    <div class="relative group">
                        <a href="{{ route('erp.hr') }}" class="inline-flex items-center gap-1 {{ $navBtnPad }} rounded-lg transition {{ request()->routeIs('erp.hr*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                            {{ t('الموارد البشرية (HR)') }} <span class="text-[10px]">▾</span>
                        </a>
                        <div class="hidden group-hover:block absolute start-0 top-full pt-1 w-52 z-50">
                            <div class="bg-white border border-gray-200 rounded-lg shadow-lg py-1">
                                <a href="{{ route('erp.hr') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('سجل الموظفين والرواتب') }}</a>
                                <a href="{{ route('erp.hr.leaves') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('إجازات الموظفين') }}</a>
                                @if($can('hr.manage'))
                                    <a href="{{ route('erp.hr.employee_editor') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('بطاقة موظف جديد') }}</a>
                                    <a href="{{ route('erp.hr.payroll') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('مسير الرواتب والضمان') }}</a>
                                    <a href="{{ route('erp.hr.settings') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('إعدادات الموارد البشرية') }}</a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if($hasMod('hotels') && $can('hotels.view') && !$isAdmin)
                    <a href="{{ route('erp.hotels') }}" class="inline-flex items-center gap-1 {{ $navBtnPad }} rounded-lg transition {{ request()->routeIs('erp.hotels*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                        {{ t('إدارة الفنادق') }}
                    </a>
                @endif

                @if(($hasMod('projects') && ($can('projects.view') || $can('field_service.view') || $can('manufacturing.view'))) || ($hasMod('hotels') && $can('hotels.view')))
                    <div class="relative group">
                        <button type="button" class="inline-flex items-center gap-1 {{ $navBtnPad }} rounded-lg transition {{ request()->routeIs('erp.projects*') || request()->routeIs('erp.field_service*') || request()->routeIs('erp.operations*') || request()->routeIs('erp.manufacturing*') || request()->routeIs('erp.hotels*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                            {{ t('المشاريع والعمليات') }} <span class="text-[10px]">▾</span>
                        </button>
                        <div class="hidden group-hover:block absolute start-0 top-full pt-1 w-56 z-50">
                            <div class="bg-white border border-gray-200 rounded-lg shadow-lg py-1">
                                @if($hasMod('hotels') && $can('hotels.view'))
                                    <a href="{{ route('erp.hotels') }}" class="block px-4 py-2 text-[#1F2E4A] font-bold hover:bg-blue-50">{{ t(' إدارة الفنادق والغرف') }}</a>
                                @endif
                                @if($hasMod('projects') && $can('projects.view'))
                                    <a href="{{ route('erp.projects') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('المشاريع') }}</a>
                                @endif
                                @if($hasMod('projects') && $can('field_service.view'))
                                    <a href="{{ route('erp.field_service') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الصيانة الميدانية') }}</a>
                                @endif
                                @if($hasMod('projects') && $can('manufacturing.view'))
                                    <a href="{{ route('erp.manufacturing') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('التصنيع والإنتاج') }}</a>
                                @endif
                                @if($hasMod('projects') && $can('accounting.view'))
                                    <a href="{{ route('erp.operations') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('العمليات التشغيلية') }}</a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if($hasMod('accounting') && $can('reports.view'))
                    <div class="relative group">
                        <a href="{{ route('erp.reports') }}" class="inline-flex items-center gap-1 {{ $navBtnPad }} rounded-lg transition {{ request()->routeIs('erp.reports*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                            {{ t('التقارير المالية') }} <span class="text-[10px]">▾</span>
                        </a>
                        <div class="hidden group-hover:block absolute start-0 top-full pt-1 w-52 z-50">
                            <div class="bg-white border border-gray-200 rounded-lg shadow-lg py-1">
                                <a href="{{ route('erp.reports') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('التقارير المالية') }}</a>
                                <a href="{{ route('erp.reports.trial_balance_6col') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('ميزان مراجعة شامل (6 أعمدة)') }}</a>
                                <a href="{{ route('erp.reports.balance_sheet') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الميزانية العمومية') }}</a>
                                <a href="{{ route('erp.reports.income_statement') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('قائمة الدخل') }}</a>
                                <a href="{{ route('erp.reports.cash_flow') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('التدفقات النقدية') }}</a>
                                <a href="{{ route('erp.reports.sales_profit') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('أرباح المبيعات') }}</a>
                                <a href="{{ route('erp.reports.cost_centers') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('مراكز التكلفة') }}</a>
                                <a href="{{ route('erp.reports.aging', ['type' => 'customer']) }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('تقرير أعمار الديون والذمم') }}</a>
                                <a href="{{ route('erp.reports.audit_log') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('سجل التدقيق (Audit Log)') }}</a>
                            </div>
                        </div>
                    </div>
                @endif

                @if($can('definitions.view') || $can('settings.view') || $isAdmin)
                    <div class="relative group">
                        <button type="button" class="inline-flex items-center gap-1 {{ $navBtnPad }} rounded-lg transition {{ request()->routeIs('erp.definitions') || request()->routeIs('erp.companies') || request()->routeIs('erp.platform*') || request()->routeIs('erp.import*') ? 'bg-[#1F2E4A] text-white shadow' : 'text-gray-700 hover:bg-gray-100' }}">
                            {{ $can('settings.view') || $isAdmin ? t('الإدارة') : t('تعريفات') }} <span class="text-[10px]">▾</span>
                        </button>
                        <div class="hidden group-hover:block absolute end-0 top-full pt-1 w-56 z-50">
                            <div class="bg-white border border-gray-200 rounded-lg shadow-lg py-1">
                                @if($can('definitions.view'))
                                    <a href="{{ route('erp.definitions') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('تعريفات') }}</a>
                                @endif
                                @if($can('settings.view'))
                                    <a href="{{ route('erp.companies') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('الشركات والفروع') }}</a>
                                    <a href="{{ route('erp.import') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('استيراد البيانات') }}</a>
                                @endif
                                @if(!empty($isPlatformAdmin))
                                    <a href="{{ route('erp.platform.approvals') }}" class="block px-4 py-2 text-amber-900 font-bold hover:bg-amber-50 border-t border-gray-100">{{ t(' إدارة المنصة والموافقات') }}</a>
                                    <a href="{{ route('erp.platform') }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">{{ t('منصة التكامل والأدلة') }}</a>
                                @endif
                                @if($isAdmin)
                                    <a href="{{ route('erp.company.backup') }}" class="block px-4 py-2 text-sky-900 font-bold hover:bg-sky-50">{{ t(' نسختي الاحتياطية ونقل البيانات') }}</a>
                                @endif
                                @if(!empty($isPlatformAdmin))
                                    <a href="{{ route('erp.admin.backup_download', ['scope' => 'full']) }}" data-no-instant class="block px-4 py-2 text-emerald-800 font-bold hover:bg-emerald-50">{{ t('تنزيل نسخة احتياطية كاملة (SQL)') }}</a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </nav>
    </header>

    <!-- Mobile Navigation & Quick-Actions Drawer (< md) -->
    <div id="watheeqMobileNavDrawer" class="hidden md:hidden bg-white border-b border-[#E6E7E9] shadow-lg no-print max-h-[75vh] overflow-y-auto px-3 py-3 space-y-2 text-xs">
        @if($can('dashboard.view'))
            <div class="flex flex-wrap gap-1.5 pb-2 border-b border-gray-100">
                <a href="{{ route('erp.dashboard') }}" class="px-3 py-1.5 rounded-lg font-bold {{ request()->routeIs('erp.dashboard') ? 'bg-[#1F2E4A] text-white' : 'bg-gray-100 text-gray-800' }}">{{ t('الواجهة الرئيسية') }}</a>
                @if($can('reports.view'))
                    <a href="{{ route('erp.insights') }}" class="px-3 py-1.5 rounded-lg font-bold {{ request()->routeIs('erp.insights*') ? 'bg-[#1F2E4A] text-white' : 'bg-gray-100 text-gray-800' }}">{{ t('لوحة المؤشرات') }}</a>
                @endif
                @if($isAdmin)
                    <a href="{{ route('erp.admin') }}" class="px-3 py-1.5 rounded-lg font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('لوحة الإدارة') }}</a>
                @endif
            </div>
        @endif

        @if($hasMod('accounting') && ($can('accounting.view') || $can('taxes.view')))
            <details class="border border-gray-200 rounded-lg px-3 py-2">
                <summary class="font-bold text-[#1F2E4A] cursor-pointer">{{ t('المحاسبة والإقفال') }}</summary>
                <div class="mt-2 grid grid-cols-1 gap-1 ps-2">
                    @if($can('accounting.view'))
                        <a href="{{ route('erp.accounts') }}" class="py-1 text-gray-700">{{ t('شجرة الحسابات') }}</a>
                        <a href="{{ route('erp.journals.editor') }}" class="py-1 text-gray-700">{{ t('سند قيد يومية') }}</a>
                        <a href="{{ route('erp.fiscal.index') }}" class="py-1 text-gray-700">{{ t('الفترات المحاسبية وإقفال السنة') }}</a>
                        <a href="{{ route('erp.recurring') }}" class="py-1 text-gray-700">{{ t('القيود الدورية') }}</a>
                        <a href="{{ route('erp.amortisation') }}" class="py-1 text-gray-700">{{ t('الاستحقاقات') }}</a>
                        <a href="{{ route('erp.budgets') }}" class="py-1 text-gray-700">{{ t('الموازنات') }}</a>
                        <a href="{{ route('erp.write_offs') }}" class="py-1 text-gray-700">{{ t('الديون المعدومة') }}</a>
                        <a href="{{ route('erp.consolidation') }}" class="py-1 text-gray-700">{{ t('التوحيد') }}</a>
                    @endif
                    @if($can('taxes.view'))
                        <a href="{{ route('erp.taxes') }}" class="py-1 text-gray-700">{{ t('الضرائب والإقرار') }}</a>
                        <a href="{{ route('erp.tax_classification') }}" class="py-1 text-gray-700">{{ t('تصنيف الضريبة') }}</a>
                    @endif
                    @if($can('jofotara.view'))
                        <a href="{{ route('erp.jofotara.hub') }}" class="py-1 text-[#1F2E4A] font-bold">{{ t('الفوترة الوطنية (JoFotara)') }}</a>
                    @endif
                </div>
            </details>
        @endif

        @if($hasMod('pos') && $can('pos.view'))
            <details class="border border-gray-200 rounded-lg px-3 py-2">
                <summary class="font-bold text-[#1F2E4A] cursor-pointer">{{ t('نقاط البيع (POS)') }}</summary>
                <div class="mt-2 grid grid-cols-1 gap-1 ps-2">
                    <a href="{{ route('erp.pos') }}" class="py-1 font-bold text-[#1F2E4A]">{{ t('شاشة الكاشير (POS)') }}</a>
                    <a href="{{ route('erp.pos.reports') }}" class="py-1 text-gray-700">{{ t('سجل فواتير والمبيعات (POS)') }}</a>
                    <a href="{{ route('erp.products') }}" class="py-1 text-gray-700">{{ t('الأصناف والباركود') }}</a>
                    <a href="{{ route('erp.pos.shifts') }}" class="py-1 text-gray-700">{{ t('ورديات الكاشير') }}</a>
                    <a href="{{ route('erp.pos.campaigns') }}" class="py-1 text-gray-700">{{ t('الحملات والخصومات') }}</a>
                    <a href="{{ route('erp.pos.tables') }}" class="py-1 text-gray-700">{{ t('خريطة الطاولات والصالة') }}</a>
                    <a href="{{ route('erp.pos.hub') }}" class="py-1 text-gray-700">{{ t('مركز نقاط البيع') }}</a>
                </div>
            </details>
        @endif

        @if($hasMod('accounting') && ($can('invoicing.view') || $can('crm.view')))
            <details class="border border-gray-200 rounded-lg px-3 py-2">
                <summary class="font-bold text-[#1F2E4A] cursor-pointer">{{ $can('crm.view') ? t('المبيعات والعملاء') : t('الفواتير والسندات') }}</summary>
                <div class="mt-2 grid grid-cols-1 gap-1 ps-2">
                    @if($can('invoicing.view'))
                        <a href="{{ route('erp.invoicing.hub') }}" class="py-1 text-gray-700">{{ t('الفواتير والسندات') }}</a>
                        <a href="{{ route('erp.invoices.editor', ['type' => 'sale']) }}" class="py-1 text-gray-700">{{ t('فاتورة مبيعات') }}</a>
                        <a href="{{ route('erp.vouchers.editor', ['type' => 'receipt']) }}" class="py-1 text-gray-700">{{ t('سند قبض مالي') }}</a>
                        <a href="{{ route('erp.vouchers.payment_editor') }}" class="py-1 text-gray-700">{{ t('سند صرف ودفع') }}</a>
                    @endif
                    @if($hasMod('projects') && $can('crm.view'))
                        <a href="{{ route('erp.crm.index') }}" class="py-1 text-gray-700">CRM</a>
                        <a href="{{ route('erp.crm.pipeline') }}" class="py-1 text-gray-700">{{ t('مسار المبيعات') }}</a>
                        <a href="{{ route('erp.sales.commercial') }}" class="py-1 text-gray-700">{{ t('الدورة التجارية') }}</a>
                    @endif
                    @if($can('contacts.manage'))
                        <a href="{{ route('erp.contacts') }}" class="py-1 text-gray-700">{{ t('العملاء والموردين') }}</a>
                        <a href="{{ route('erp.customer_portal') }}" class="py-1 text-gray-700">{{ t('بوابة العميل') }}</a>
                    @endif
                </div>
            </details>
        @endif

        @if($hasMod('inventory') && ($can('inventory.manage') || $can('purchasing.view')))
            <details class="border border-gray-200 rounded-lg px-3 py-2">
                <summary class="font-bold text-[#1F2E4A] cursor-pointer">{{ t('المشتريات والمخزون') }}</summary>
                <div class="mt-2 grid grid-cols-1 gap-1 ps-2">
                    @if($can('inventory.view'))
                        <a href="{{ route('erp.products') }}" class="py-1 text-gray-700">{{ t('سجل الأصناف') }}</a>
                        <a href="{{ route('erp.inventory.stocktake') }}" class="py-1 text-gray-700">{{ t('مطابقة الجرد الفعلي') }}</a>
                        <a href="{{ route('erp.reports.expiry') }}" class="py-1 text-gray-700">{{ t('تقارير الصلاحية والتشغيلات') }}</a>
                        <a href="{{ route('erp.serials') }}" class="py-1 text-gray-700">{{ t('الأرقام التسلسلية') }}</a>
                    @endif
                    @if($can('reports.view'))
                        <a href="{{ route('erp.reports.stock_ledger') }}" class="py-1 text-gray-700">{{ t('دفتر المخزون') }}</a>
                    @endif
                    @if($can('purchasing.view'))
                        <a href="{{ route('erp.landed_costs') }}" class="py-1 text-gray-700">{{ t('الاستيراد') }}</a>
                        <a href="{{ route('erp.procurement.matching') }}" class="py-1 text-gray-700">{{ t('المطابقة الثلاثية') }}</a>
                    @endif
                </div>
            </details>
        @endif

        @if($hasMod('accounting') && ($can('banking.view') || $can('cheques.view')))
            <details class="border border-gray-200 rounded-lg px-3 py-2">
                <summary class="font-bold text-[#1F2E4A] cursor-pointer">{{ t('البنوك والتحصيل') }}</summary>
                <div class="mt-2 grid grid-cols-1 gap-1 ps-2">
                    @if($can('banking.view'))
                        <a href="{{ route('erp.banking.reconciliation') }}" class="py-1 text-gray-700">{{ t('تسوية البنوك') }}</a>
                    @endif
                    @if($can('cheques.view'))
                        <a href="{{ route('erp.cheques') }}" class="py-1 text-gray-700">{{ t('حافظة الشيكات') }}</a>
                        <a href="{{ route('erp.reports.cheques') }}" class="py-1 text-gray-700">{{ t('تقرير الشيكات') }}</a>
                    @endif
                    @if($can('accounting.view'))
                        <a href="{{ route('erp.collections') }}" class="py-1 text-gray-700">{{ t('التحصيل والتنبيهات') }}</a>
                    @endif
                </div>
            </details>
        @endif

        @if($hasMod('hr') && $can('hr.view'))
            <details class="border border-gray-200 rounded-lg px-3 py-2">
                <summary class="font-bold text-[#1F2E4A] cursor-pointer">{{ t('الموارد البشرية (HR)') }}</summary>
                <div class="mt-2 grid grid-cols-1 gap-1 ps-2">
                    <a href="{{ route('erp.hr') }}" class="py-1 text-gray-700">{{ t('سجل الموظفين والرواتب') }}</a>
                    <a href="{{ route('erp.hr.leaves') }}" class="py-1 text-gray-700">{{ t('إجازات الموظفين') }}</a>
                    @if($can('hr.manage'))
                        <a href="{{ route('erp.hr.employee_editor') }}" class="py-1 text-gray-700">{{ t('بطاقة موظف جديد') }}</a>
                        <a href="{{ route('erp.hr.payroll') }}" class="py-1 text-gray-700">{{ t('مسير الرواتب والضمان') }}</a>
                        <a href="{{ route('erp.hr.settings') }}" class="py-1 text-gray-700">{{ t('إعدادات الموارد البشرية') }}</a>
                    @endif
                </div>
            </details>
        @endif

        @if(($hasMod('projects') && ($can('projects.view') || $can('field_service.view') || $can('manufacturing.view'))) || ($hasMod('hotels') && $can('hotels.view')))
            <details class="border border-gray-200 rounded-lg px-3 py-2">
                <summary class="font-bold text-[#1F2E4A] cursor-pointer">{{ t('المشاريع والعمليات') }}</summary>
                <div class="mt-2 grid grid-cols-1 gap-1 ps-2">
                    @if($hasMod('hotels') && $can('hotels.view'))
                        <a href="{{ route('erp.hotels') }}" class="py-1 text-[#1F2E4A] font-bold">{{ t(' إدارة الفنادق والغرف') }}</a>
                    @endif
                    @if($hasMod('projects') && $can('projects.view'))
                        <a href="{{ route('erp.projects') }}" class="py-1 text-gray-700">{{ t('المشاريع') }}</a>
                    @endif
                    @if($hasMod('projects') && $can('field_service.view'))
                        <a href="{{ route('erp.field_service') }}" class="py-1 text-gray-700">{{ t('الصيانة الميدانية') }}</a>
                    @endif
                    @if($hasMod('projects') && $can('manufacturing.view'))
                        <a href="{{ route('erp.manufacturing') }}" class="py-1 text-gray-700">{{ t('التصنيع والإنتاج') }}</a>
                    @endif
                    @if($hasMod('projects') && $can('accounting.view'))
                        <a href="{{ route('erp.operations') }}" class="py-1 text-gray-700">{{ t('العمليات التشغيلية') }}</a>
                    @endif
                </div>
            </details>
        @endif

        @if($hasMod('accounting') && $can('reports.view'))
            <details class="border border-gray-200 rounded-lg px-3 py-2">
                <summary class="font-bold text-[#1F2E4A] cursor-pointer">{{ t('التقارير المالية') }}</summary>
                <div class="mt-2 grid grid-cols-1 gap-1 ps-2">
                    <a href="{{ route('erp.reports') }}" class="py-1 text-gray-700">{{ t('التقارير المالية') }}</a>
                    <a href="{{ route('erp.reports.trial_balance_6col') }}" class="py-1 text-gray-700">{{ t('ميزان مراجعة شامل (6 أعمدة)') }}</a>
                    <a href="{{ route('erp.reports.balance_sheet') }}" class="py-1 text-gray-700">{{ t('الميزانية العمومية') }}</a>
                    <a href="{{ route('erp.reports.income_statement') }}" class="py-1 text-gray-700">{{ t('قائمة الدخل') }}</a>
                    <a href="{{ route('erp.reports.cash_flow') }}" class="py-1 text-gray-700">{{ t('التدفقات النقدية') }}</a>
                    <a href="{{ route('erp.reports.sales_profit') }}" class="py-1 text-gray-700">{{ t('أرباح المبيعات') }}</a>
                    <a href="{{ route('erp.reports.cost_centers') }}" class="py-1 text-gray-700">{{ t('مراكز التكلفة') }}</a>
                    <a href="{{ route('erp.reports.aging', ['type' => 'customer']) }}" class="py-1 text-gray-700">{{ t('تقرير أعمار الديون والذمم') }}</a>
                    <a href="{{ route('erp.reports.audit_log') }}" class="py-1 text-gray-700">{{ t('سجل التدقيق (Audit Log)') }}</a>
                </div>
            </details>
        @endif

        @if($can('definitions.view') || $can('settings.view') || $isAdmin)
            <details class="border border-gray-200 rounded-lg px-3 py-2">
                <summary class="font-bold text-[#1F2E4A] cursor-pointer">{{ $can('settings.view') || $isAdmin ? t('الإدارة') : t('تعريفات') }}</summary>
                <div class="mt-2 grid grid-cols-1 gap-1 ps-2">
                    @if($can('definitions.view'))
                        <a href="{{ route('erp.definitions') }}" class="py-1 text-gray-700">{{ t('تعريفات') }}</a>
                    @endif
                    @if($can('settings.view'))
                        <a href="{{ route('erp.companies') }}" class="py-1 text-gray-700">{{ t('الشركات والفروع') }}</a>
                        <a href="{{ route('erp.import') }}" class="py-1 text-gray-700">{{ t('استيراد البيانات') }}</a>
                        <a href="{{ route('erp.settings.print_options') }}" class="py-1 text-amber-800">{{ t('خيارات الطباعة') }}</a>
                        <a href="{{ route('erp.settings.preferences') }}" class="py-1 text-gray-700">{{ t('خصائص البرنامج') }}</a>
                    @endif
                    @if($can('ai.view'))
                        <a href="{{ route('erp.ai.assistant') }}" class="py-1 text-indigo-800 font-bold">{{ t('المساعد الذكي (AI)') }}</a>
                    @endif
                    @if($isAdmin)
                        <a href="{{ route('erp.company.backup') }}" class="py-1 text-sky-900 font-bold">{{ t(' نسختي الاحتياطية ونقل البيانات') }}</a>
                    @endif
                    @if(!empty($isPlatformAdmin))
                        <a href="{{ route('erp.platform.approvals') }}" class="py-1 text-amber-900 font-bold">{{ t(' إدارة المنصة والموافقات') }}</a>
                    @endif
                </div>
            </details>
        @endif
    </div>

    <!-- Master Layout Body with Clean Minimalist Sidebar -->
    <div class="w-full px-4 sm:px-8 py-5 flex-1 flex flex-col lg:flex-row gap-6">
        <!-- Main Workspace Canvas -->
        <main class="flex-1 min-w-0">
            @if(!empty($impersonatorAdmin))
                <div class="mb-4 px-4 py-2.5 bg-amber-50 border border-amber-300 text-amber-900 rounded-xl text-xs font-bold no-print shadow-sm flex flex-wrap justify-between items-center gap-2">
                    <span> {{ t('وضع معاينة الصلاحيات — تتصفح النظام الآن بصفتك:') }} <strong class="underline">{{ $currentUser->name }}</strong> ({{ t($currentUser->role_name_ar) }})</span>
                    <a href="{{ route('erp.users.switch_back') }}" data-no-instant class="px-3 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg text-xs font-bold transition">
                        {{ t('العودة إلى المدير العام (Super Admin)') }}
                    </a>
                </div>
            @endif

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
                        <div> {{ $err }}</div>
                    @endforeach
                </div>
            @endif

            @yield('content')
        </main>

        <!-- Right Quick Actions & Tools Sidebar (Strictly Filtered by User Department Permissions) -->
        <aside class="w-full lg:w-56 space-y-4 no-print flex-shrink-0">
            <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-3">
                <div class="border-b pb-2 flex justify-between items-center">
                    <span class="text-xs font-bold text-[#1F2E4A]">{{ t('الأدوات السريعة') }}</span>
                    <span class="text-[10px] text-[#1F2E4A] font-bold">{{ t('وثيق ERP') }}</span>
                </div>
                <div class="space-y-1.5 text-xs text-gray-700 font-medium">
                    @if($hasMod('pos') && $can('pos.view'))
                        <a href="{{ route('erp.pos') }}" class="block p-1.5 rounded font-bold text-white bg-[#1F2E4A] hover:bg-[#343A40] transition flex justify-between items-center">
                            <span>{{ t('شاشة الكاشير (POS)') }}</span>
                            <span class="text-[9px] bg-white/20 px-1.5 py-0.5 rounded font-mono">POS</span>
                        </a>
                        <a href="{{ route('erp.pos.shifts') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('ورديات الكاشير') }}</a>
                        <a href="{{ route('erp.pos.reports') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition font-bold">{{ t('سجل فواتير والمبيعات (POS)') }}</a>
                        <a href="{{ route('erp.products') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('الأصناف والباركود') }}</a>
                    @endif
                    @if($hasMod('hr') && $can('hr.view') && !($hasMod('accounting') && $can('accounting.view')))
                        <a href="{{ route('erp.hr') }}" class="block p-1.5 rounded font-bold text-[#1F2E4A] bg-[#1F2E4A]/5 hover:bg-[#CED4DA] transition">{{ t('سجل الموظفين والرواتب') }}</a>
                        <a href="{{ route('erp.hr.leaves') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('إجازات الموظفين') }}</a>
                        @if($can('hr.manage'))
                            <a href="{{ route('erp.hr.employee_editor') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('بطاقة موظف جديد') }}</a>
                            <a href="{{ route('erp.hr.payroll') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('مسير الرواتب والضمان') }}</a>
                            <a href="{{ route('erp.hr.settings') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('إعدادات الموارد البشرية') }}</a>
                        @endif
                    @endif
                    @if($hasMod('accounting') && $can('jofotara.view'))
                        <a href="{{ route('erp.jofotara.hub') }}" class="block p-1.5 rounded font-bold text-[#1F2E4A] bg-[#1F2E4A]/5 hover:bg-[#CED4DA] transition flex justify-between items-center">
                            <span>{{ t('الفوترة الوطنية (JoFotara)') }}</span>
                            <span class="text-[9px] bg-[#1F2E4A] text-white px-1.5 py-0.5 rounded font-mono">ISTD</span>
                        </a>
                    @endif
                    @if($hasMod('accounting') && $can('taxes.view'))
                        <a href="{{ route('erp.taxes') }}" class="block p-1.5 rounded font-bold text-[#1F2E4A] hover:bg-[#CED4DA] transition flex justify-between items-center">
                            <span>{{ t('الضرائب والإقرار') }}</span>
                            <span class="text-[9px] bg-emerald-700 text-white px-1.5 py-0.5 rounded font-mono">16%</span>
                        </a>
                    @endif
                    @if($hasMod('accounting') && $can('invoicing.create'))
                        <a href="{{ route('erp.invoices.editor', ['type' => 'sale']) }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('فاتورة مبيعات') }}</a>
                        @if($hasMod('inventory') && $can('purchasing.create'))
                            <a href="{{ route('erp.invoices.editor', ['type' => 'purchase']) }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('فاتورة مشتريات') }}</a>
                        @endif
                        <a href="{{ route('erp.vouchers.editor', ['type' => 'receipt']) }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('سند قبض مالي') }}</a>
                    @endif
                    @if($hasMod('accounting') && $can('accounting.create'))
                        <a href="{{ route('erp.vouchers.payment_editor') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('سند صرف ودفع') }}</a>
                        <a href="{{ route('erp.journals.editor') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('سند قيد يومية') }}</a>
                    @endif
                    @if($hasMod('accounting') && $can('expenses.view'))
                        <a href="{{ route('erp.expenses') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('سند صرف مصروف') }}</a>
                    @endif
                    @if($hasMod('accounting') && $can('cheques.view'))
                        <a href="{{ route('erp.cheques') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('حافظة الشيكات') }}</a>
                    @endif

                    @if(($hasMod('hotels') && $can('hotels.view')) || ($hasMod('inventory') && $can('purchasing.view')) || ($hasMod('accounting') && ($can('assets.view') || $can('accounting.view'))))
                        <div class="pt-2 mt-2 border-t border-gray-100 text-[10px] font-bold text-slate-600 px-1.5">{{ t('العمليات المتخصصة') }}</div>
                        @if($hasMod('hotels') && $can('hotels.view'))
                            <a href="{{ route('erp.hotels') }}" class="block p-1.5 rounded font-bold text-[#1F2E4A] bg-blue-50/70 hover:bg-blue-100 transition">{{ t(' إدارة الفنادق') }}</a>
                        @endif
                        @if($hasMod('inventory') && $can('purchasing.view'))
                            <a href="{{ route('erp.procurement.matching') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('المطابقة الثلاثية') }}</a>
                        @endif
                        @if($hasMod('accounting') && $can('assets.view'))
                            <a href="{{ route('erp.assets.hub') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('الأصول الثابتة') }}</a>
                        @endif
                        @if($hasMod('accounting') && $can('accounting.view'))
                            <a href="{{ route('erp.vouchers.installments') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('سند الأقساط') }}</a>
                        @endif
                    @endif

                    @if($can('accounting.view') || $can('settings.view') || $can('hotels.view') || $can('ai.view') || $isAdmin)
                        <div class="pt-2 mt-2 border-t border-gray-100 text-[10px] font-bold text-slate-600 px-1.5">{{ t('الإعدادات والأدوات') }}</div>
                        @if($hasMod('accounting') && $can('accounting.view'))
                            <a href="{{ route('erp.fiscal.index') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('الفترات المحاسبية وإقفال السنة') }}</a>
                        @endif
                        @if($can('settings.view'))
                            <a href="{{ route('erp.settings.print_options') }}" class="block p-1.5 rounded hover:bg-amber-50 text-amber-800 transition">{{ t('خيارات الطباعة') }}</a>
                            <a href="{{ route('erp.settings.preferences') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('خصائص البرنامج') }}</a>
                            <a href="{{ route('erp.webhooks') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition">{{ t('الويبهوك الموقّع (Webhooks)') }}</a>
                        @endif
                        @if($can('ai.view'))
                            <a href="{{ route('erp.ai.assistant') }}" class="block p-1.5 rounded hover:bg-indigo-50 text-indigo-800 transition font-bold">{{ t('المساعد الذكي (AI)') }}</a>
                        @endif
                        @if($isAdmin)
                            <a href="{{ route('erp.company.backup') }}" class="block p-1.5 rounded hover:bg-sky-50 text-sky-900 transition font-bold">{{ t(' نسختي الاحتياطية ونقل البيانات') }}</a>
                            <a href="{{ route('erp.admin') }}" class="block p-1.5 rounded hover:bg-[#CED4DA] hover:text-[#1F2E4A] transition font-bold text-[#1F2E4A]">{{ t('تخصيص الواجهة') }}</a>
                        @endif
                    @endif
                </div>
            </div>

            <div class="bg-[#1F2E4A] text-white p-4 rounded-xl shadow-sm space-y-2 border border-[#1F2E4A]/40">
                <span class="text-xs font-bold text-[#CED4DA] block">{{ t('منظومة وثيق لإدارة الأعمال') }}</span>
                <p class="text-[11px] text-gray-200 leading-relaxed">
                    {{ t('حلول سحابية ومحاسبية متكاملة معتمدة للامتثال الضريبي والفوترة الإلكترونية (ISTD).') }}
                </p>
                <div class="pt-2 border-t border-white/10 text-[10px] text-[#CED4DA] font-mono">
                    Watheeq ERP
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
            <div class="flex flex-wrap justify-center items-center gap-x-4 gap-y-1 text-xs font-medium">
                <span>{{ t('طباعة مزدوجة (A4 و Thermal 80mm)') }}</span>
                <span>•</span>
                <span>{{ t('ربط فوري بنظام الفوترة الوطني JoFotara') }}</span>
                <span>•</span>
                <span>{{ t('ربط تكاملي كامل للوحدات المالية') }}</span>
            </div>
        </div>
    </footer>

    <script>
        /**
         * Header Dropdown Mutual Exclusion + Outside Click & Escape Dismissal
         */
        window.watheeqCloseHeaderMenus = function(exceptId) {
            document.querySelectorAll('[data-header-menu]').forEach(function(menu) {
                if (!exceptId || menu.id !== exceptId) {
                    menu.classList.add('hidden');
                }
            });
        };
        window.watheeqToggleMobileNav = function() {
            var drawer = document.getElementById('watheeqMobileNavDrawer');
            var btn = document.getElementById('mobileNavToggleBtn');
            if (!drawer) return;
            var willOpen = drawer.classList.contains('hidden');
            drawer.classList.toggle('hidden', !willOpen);
            if (btn) btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        };
        window.watheeqToggleHeaderMenu = function(menuId, evt) {
            if (evt) evt.stopPropagation();
            var target = document.getElementById(menuId);
            if (!target) return;
            var wasHidden = target.classList.contains('hidden');
            window.watheeqCloseHeaderMenus(menuId);
            if (wasHidden) {
                target.classList.remove('hidden');
            } else {
                target.classList.add('hidden');
            }
        };
        document.addEventListener('click', function(e) {
            if (!e.target.closest('[data-header-dropdown]')) {
                window.watheeqCloseHeaderMenus(null);
            }
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                window.watheeqCloseHeaderMenus(null);
            }
        });

        /**
         * Watheeq Universal Isolated Hidden <iframe> Print Engine (v15.0)
         * Fixes QA-010, QA-014, QA-015, QA-031, QA-032, QA-033:
         * - Zero screen flash (no visible print host on parent document)
         * - Syncs live DOM <input>/<select>/<textarea> values before printing
         * - Strips duplicate id attributes and .no-print interactive chrome
         * - Injects self-hosted /css/fonts.css + active page stylesheets + mode-specific @page rules
         *   ('a4', 'a4-landscape', 'thermal' 80mm, 'label' 65mmx40mm)
         * - Waits on iframe document.fonts.ready (with safe fallback timeout) before printing
         */
        window.watheeqPrint = function(target, mode) {
            mode = (mode || 'a4').toLowerCase();
            var el = null;
            if (typeof target === 'string') {
                el = document.getElementById(target);
                // Backwards-compatible resolution if a legacy caller targets 'printableZReport'
                if (!el && target === 'printableZReport') {
                    el = document.getElementById(mode === 'thermal' ? 'printableZReportThermal' : 'printableZReportA4');
                }
            } else {
                el = target;
            }
            if (!el) {
                window.print();
                return;
            }

            // 1. Clone target node and sync LIVE DOM form control values before inserting into iframe
            var clone = el.cloneNode(true);
            var srcInputs = el.querySelectorAll('input');
            var clnInputs = clone.querySelectorAll('input');
            for (var i = 0; i < srcInputs.length && i < clnInputs.length; i++) {
                var sIn = srcInputs[i];
                var cIn = clnInputs[i];
                var t = (sIn.type || '').toLowerCase();
                if (t === 'checkbox' || t === 'radio') {
                    cIn.checked = sIn.checked;
                    if (sIn.checked) {
                        cIn.setAttribute('checked', 'checked');
                    } else {
                        cIn.removeAttribute('checked');
                    }
                } else if (t !== 'file' && t !== 'password') {
                    cIn.value = sIn.value;
                    cIn.setAttribute('value', sIn.value);
                }
            }

            var srcTextareas = el.querySelectorAll('textarea');
            var clnTextareas = clone.querySelectorAll('textarea');
            for (var j = 0; j < srcTextareas.length && j < clnTextareas.length; j++) {
                clnTextareas[j].value = srcTextareas[j].value;
                clnTextareas[j].textContent = srcTextareas[j].value;
            }

            var srcSelects = el.querySelectorAll('select');
            var clnSelects = clone.querySelectorAll('select');
            for (var k = 0; k < srcSelects.length && k < clnSelects.length; k++) {
                var sSel = srcSelects[k];
                var cSel = clnSelects[k];
                var selectedIdx = sSel.selectedIndex;
                var selectedText = '';
                if (selectedIdx >= 0 && sSel.options[selectedIdx]) {
                    selectedText = sSel.options[selectedIdx].textContent || sSel.options[selectedIdx].text || '';
                }
                for (var o = 0; o < cSel.options.length; o++) {
                    if (o === selectedIdx) {
                        cSel.options[o].selected = true;
                        cSel.options[o].setAttribute('selected', 'selected');
                    } else {
                        cSel.options[o].selected = false;
                        cSel.options[o].removeAttribute('selected');
                    }
                }
                // Render visible <select> controls cleanly as flat text in print output
                if (!cSel.classList.contains('hidden') && !cSel.closest('.no-print')) {
                    var span = document.createElement('span');
                    span.className = 'watheeq-print-select-text';
                    span.style.display = 'inline-block';
                    span.style.fontWeight = '600';
                    span.textContent = selectedText.trim();
                    if (cSel.parentNode) {
                        cSel.parentNode.replaceChild(span, cSel);
                    }
                }
            }

            // 2. Strip duplicate IDs, scripts, and .no-print interactive controls
            clone.removeAttribute('id');
            clone.querySelectorAll('[id]').forEach(function(node) {
                node.removeAttribute('id');
            });
            clone.querySelectorAll('script, .no-print, button, .btn, input[type="button"], input[type="submit"]').forEach(function(node) {
                node.remove();
            });
            clone.classList.remove('hidden');
            clone.style.display = 'block';

            // 3. Collect page stylesheets + self-hosted /css/fonts.css + inline <style> (Tailwind runtime utilities)
            var originBase = window.location.origin || '';
            var headParts = [
                '<meta charset="UTF-8">',
                '<base href="' + originBase + '/">',
                '<link rel="stylesheet" href="/css/fonts.css">'
            ];
            var seenHrefs = { '/css/fonts.css': true, [originBase + '/css/fonts.css']: true };
            document.querySelectorAll('head link[rel="stylesheet"]').forEach(function(lnk) {
                var href = lnk.getAttribute('href') || lnk.href || '';
                if (!href || seenHrefs[href] || seenHrefs[lnk.href]) return;
                seenHrefs[href] = true;
                seenHrefs[lnk.href] = true;
                headParts.push('<link rel="stylesheet" href="' + href.replace(/"/g, '&quot;') + '">');
            });
            document.querySelectorAll('head style').forEach(function(st) {
                headParts.push('<style>' + st.textContent + '</style>');
            });

            // 4. Mode-specific @page & paper CSS
            var modeCss = '';
            if (mode === 'a4-landscape') {
                modeCss = '@page { size: A4 landscape; margin: 8mm; }' +
                    'html, body { width: 100% !important; margin: 0 !important; padding: 0 !important; font-size: 9.5pt !important; line-height: 1.35 !important; }';
            } else if (mode === 'thermal') {
                modeCss = '@page { size: 80mm auto; margin: 2mm; }' +
                    'html, body { width: 76mm !important; max-width: 76mm !important; margin: 0 auto !important; padding: 0 !important; font-family: "Plus Jakarta Sans", "Cairo", sans-serif !important; font-size: 9pt !important; line-height: 1.35 !important; box-sizing: border-box !important; }' +
                    '*, *::before, *::after { box-sizing: border-box !important; }' +
                    'body > div { width: 76mm !important; max-width: 76mm !important; margin: 0 auto !important; padding: 1mm !important; border: none !important; box-shadow: none !important; border-radius: 0 !important; }' +
                    'table { width: 100% !important; border-collapse: collapse !important; }' +
                    'th, td { padding: 3px 3px !important; font-size: 8.5pt !important; border-top: 1px dashed #64748b !important; border-bottom: 1px dashed #64748b !important; border-left: none !important; border-right: none !important; background: transparent !important; color: #000000 !important; }' +
                    '.num-cell, td:last-child, th:last-child { white-space: nowrap !important; }' +
                    'img { max-width: 100% !important; }';
            } else if (mode === 'label') {
                modeCss = '@page { size: 65mm 40mm; margin: 1.5mm; }' +
                    'html, body { width: 62mm !important; max-width: 62mm !important; height: 37mm !important; max-height: 37mm !important; margin: 0 auto !important; padding: 0 !important; overflow: hidden !important; page-break-after: avoid !important; break-after: avoid !important; font-family: "Plus Jakarta Sans", "Cairo", sans-serif !important; text-align: center !important; box-sizing: border-box !important; }' +
                    '*, *::before, *::after { box-sizing: border-box !important; }' +
                    'body > div { width: 62mm !important; max-width: 62mm !important; max-height: 37mm !important; overflow: hidden !important; margin: 0 auto !important; padding: 1mm !important; border: none !important; box-shadow: none !important; display: flex !important; flex-direction: column !important; align-items: center !important; justify-content: center !important; gap: 1mm !important; }' +
                    'img, svg { max-height: 18mm !important; max-width: 56mm !important; width: auto !important; margin: 0 auto !important; }' +
                    'p, div, span, h1, h2, h3, h4 { margin: 0 !important; line-height: 1.2 !important; }';
            } else {
                modeCss = '@page { size: A4 portrait; margin: 10mm; }' +
                    'html, body { width: 100% !important; margin: 0 !important; padding: 0 !important; font-size: 10pt !important; line-height: 1.4 !important; }';
            }

            var sharedPrintCss =
                'html, body { background: #ffffff !important; color: #000000 !important; font-family: "Plus Jakarta Sans", "Cairo", sans-serif !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }' +
                '.bidi-ltr { direction: ltr !important; unicode-bidi: isolate !important; display: inline-block; }' +
                'td.bidi-ltr, th.bidi-ltr { display: table-cell !important; }' +
                '.watheeq-print-only, .hidden.print\\:block { display: block !important; }' +
                '.no-print, button, .btn { display: none !important; }' +
                '.print-avoid-break, .print-totals, .print-qr-block, .print-signatures, tfoot { break-inside: avoid !important; page-break-inside: avoid !important; }' +
                'tfoot, tfoot tr, tfoot td, tfoot th { background-color: #f1f5f9 !important; color: #0f172a !important; font-weight: 800 !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }' +
                'tfoot td *, tfoot th * { color: #0f172a !important; }' +
                '.print-flatten-inputs input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), .print-flatten-inputs select, .print-flatten-inputs textarea { border: none !important; background: transparent !important; box-shadow: none !important; appearance: none !important; -webkit-appearance: none !important; padding: 0 !important; color: #000000 !important; font-weight: 600 !important; }' +
                '* { box-shadow: none !important; text-shadow: none !important; }' +
                modeCss;

            headParts.push('<style>' + sharedPrintCss + '</style>');

            // 5. Mount hidden off-screen iframe (NEVER visible on screen)
            var oldFrame = document.getElementById('watheeqPrintIframe');
            if (oldFrame) {
                oldFrame.remove();
            }
            var iframe = document.createElement('iframe');
            iframe.id = 'watheeqPrintIframe';
            iframe.setAttribute('aria-hidden', 'true');
            iframe.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;opacity:0;pointer-events:none;visibility:hidden;';
            document.body.appendChild(iframe);

            var docLang = document.documentElement.getAttribute('lang') || 'ar';
            var docDir = el.getAttribute('dir') || document.documentElement.getAttribute('dir') || (docLang === 'en' ? 'ltr' : 'rtl');
            var iframeDoc = iframe.contentDocument || iframe.contentWindow.document;
            iframeDoc.open();
            iframeDoc.write('<!DOCTYPE html><html lang="' + docLang + '" dir="' + docDir + '"><head>' + headParts.join('') + '</head><body></body></html>');
            iframeDoc.close();
            iframeDoc.body.appendChild(iframeDoc.importNode(clone, true));

            var printed = false;
            var cleanup = function() {
                if (iframe && iframe.parentNode) {
                    iframe.parentNode.removeChild(iframe);
                }
            };
            var triggerPrint = function() {
                if (printed) return;
                printed = true;
                try {
                    var win = iframe.contentWindow;
                    if (!win) {
                        cleanup();
                        return;
                    }
                    win.addEventListener('afterprint', cleanup, { once: true });
                    win.focus();
                    win.print();
                    setTimeout(cleanup, 60000);
                } catch (err) {
                    cleanup();
                    window.print();
                }
            };

            // 6. Wait for self-hosted fonts inside iframe (with safe timeout fallback)
            var fallbackTimer = setTimeout(triggerPrint, 900);
            try {
                if (iframeDoc.fonts && iframeDoc.fonts.ready) {
                    iframeDoc.fonts.ready.then(function() {
                        clearTimeout(fallbackTimer);
                        setTimeout(triggerPrint, 60);
                    }).catch(function() {
                        clearTimeout(fallbackTimer);
                        triggerPrint();
                    });
                } else {
                    clearTimeout(fallbackTimer);
                    setTimeout(triggerPrint, 120);
                }
            } catch (_) {
                clearTimeout(fallbackTimer);
                setTimeout(triggerPrint, 120);
            }
        };

        window.openJournalEntryModal = async function(sourceType, sourceId, docLabel) {
            var modal = document.getElementById('watheeqJournalEntryModal');
            var titleEl = document.getElementById('watheeqJeModalTitle');
            var printTitleEl = document.getElementById('watheeqJePrintTitle');
            var bodyEl = document.getElementById('watheeqJeModalBody');
            if (!modal || !bodyEl) return;
            var esc = function(v) {
                return String(v == null ? '' : v)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            };
            var fullTitle = @json(t('القيد المحاسبي المرحّل')) + (docLabel ? (' — ' + docLabel) : '');
            titleEl.textContent = fullTitle;
            if (printTitleEl) printTitleEl.textContent = fullTitle;
            bodyEl.innerHTML = '<div class="p-6 text-center text-xs text-slate-600">' + esc(@json(t('جاري تحميل سطور القيد المحاسبي...'))) + '</div>';
            modal.classList.remove('hidden');
            try {
                var res = await fetch('/accounting/source-entry/' + encodeURIComponent(sourceType) + '/' + encodeURIComponent(sourceId), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                var data = await res.json();
                if (!data.found || !data.entries || !data.entries.length) {
                    bodyEl.innerHTML = '<div class="p-5 text-center text-xs text-amber-700 bg-amber-50 rounded-xl border border-amber-200 font-bold">' + esc(data.message || @json(t('لا يوجد قيد محاسبي مرتبط بهذا المستند حتى الآن.'))) + '</div>';
                    return;
                }
                bodyEl.innerHTML = data.entries.map(function(e) {
                    var rows = (e.lines || []).map(function(l) {
                        return '<tr class="border-t">' +
                            '<td class="p-2 font-mono font-bold text-[#1F2E4A]">' + esc(l.account_code) + '</td>' +
                            '<td class="p-2 font-bold text-gray-800">' + esc(l.account_name) + '</td>' +
                            '<td class="p-2 text-gray-500">' + esc(l.description || '') + '</td>' +
                            '<td class="p-2 font-mono text-center font-bold text-emerald-700">' + esc(l.debit) + '</td>' +
                            '<td class="p-2 font-mono text-center font-bold text-rose-700">' + esc(l.credit) + '</td>' +
                        '</tr>';
                    }).join('');
                    return '<div class="border rounded-xl overflow-hidden mb-3">' +
                        '<div class="bg-[#1F2E4A] text-white px-3.5 py-2 flex flex-wrap justify-between items-center text-xs font-bold gap-2">' +
                            '<span>' + esc(e.entry_no) + ' · ' + esc(e.date) + '</span>' +
                            '<span class="px-2 py-0.5 rounded bg-white/15 font-mono text-[10px]">' + esc(e.balanced ? @json(t('متوازن')) : @json(t('غير متوازن'))) + ' (' + esc(e.status) + ')</span>' +
                        '</div>' +
                        '<div class="px-3.5 py-2 bg-gray-50 text-[11px] text-gray-700 font-semibold border-b">' + esc(e.narration || '') + '</div>' +
                        '<table class="w-full text-xs"><thead><tr class="bg-gray-100 text-gray-600 font-bold">' +
                            '<th class="p-2">' + esc(@json(t('الكود'))) + '</th>' +
                            '<th class="p-2">' + esc(@json(t('الحساب'))) + '</th>' +
                            '<th class="p-2">' + esc(@json(t('البيان'))) + '</th>' +
                            '<th class="p-2 text-center">' + esc(@json(t('مدين'))) + '</th>' +
                            '<th class="p-2 text-center">' + esc(@json(t('دائن'))) + '</th>' +
                        '</tr></thead><tbody>' + rows + '</tbody>' +
                        '<tfoot class="bg-gray-100 font-black border-t-2"><tr>' +
                            '<td colspan="3" class="p-2">' + esc(@json(t('المجموع'))) + '</td>' +
                            '<td class="p-2 font-mono text-center text-emerald-800">' + esc(e.sum_debit) + '</td>' +
                            '<td class="p-2 font-mono text-center text-rose-800">' + esc(e.sum_credit) + '</td>' +
                        '</tr></tfoot></table></div>';
                }).join('');
            } catch (err) {
                bodyEl.innerHTML = '<div class="p-4 text-center text-xs text-rose-700 bg-rose-50 rounded-xl">' + esc(@json(t('تعذر تحميل القيد المحاسبي.'))) + '</div>';
            }
        };

        // 1. Global Searchable Select Filter (for selects with >= 8 options)
        window.initWatheeqSelectSearch = function(root) {
            (root || document).querySelectorAll('select:not([data-no-search]):not([data-search-bound])').forEach(function(sel) {
                if (!sel.options || sel.options.length < 8) return;
                sel.setAttribute('data-search-bound', '1');
                var allOpts = Array.from(sel.options).map(function(o) {
                    return { value: o.value, text: o.text, selected: o.selected, disabled: o.disabled };
                });
                var inp = document.createElement('input');
                inp.type = 'search';
                inp.placeholder = @json(t('بحث سريع في القائمة...'));
                inp.className = 'w-full mb-1 px-2 py-1 text-[11px] bg-slate-50 border border-slate-300 rounded focus:outline-none focus:ring-1 focus:ring-[#1F2E4A] no-print';
                sel.parentNode.insertBefore(inp, sel);
                inp.addEventListener('input', function() {
                    var q = (inp.value || '').trim().toLowerCase();
                    var curVal = sel.value;
                    sel.innerHTML = '';
                    allOpts.forEach(function(o) {
                        if (!q || o.text.toLowerCase().indexOf(q) !== -1 || o.value === curVal) {
                            var opt = document.createElement('option');
                            opt.value = o.value;
                            opt.text = o.text;
                            opt.disabled = o.disabled;
                            if (o.value === curVal) opt.selected = true;
                            sel.appendChild(opt);
                        }
                    });
                });
            });
        };

        // 2. Global Keyboard Shortcuts (Ctrl+S Save, Esc Close Modals, ? Help)
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                var forms = Array.from(document.querySelectorAll('main form[method="POST"], main form[method="post"]'))
                    .filter(function(f) { return (f.getAttribute('action') || '').indexOf('logout') === -1 && f.offsetParent !== null; });
                if (forms.length) {
                    e.preventDefault();
                    var btn = forms[0].querySelector('button[type="submit"]:not(:disabled)');
                    if (btn) btn.click();
                }
            } else if (e.key === 'Escape') {
                document.querySelectorAll('.fixed.inset-0:not(.hidden)').forEach(function(m) {
                    m.classList.add('hidden');
                });
            } else if (e.key === '?' && !['INPUT', 'TEXTAREA', 'SELECT'].includes((document.activeElement || {}).tagName)) {
                var tip = document.getElementById('watheeqShortcutHelp');
                if (tip) tip.classList.toggle('hidden');
            }
        });

        // 3. Draft Auto-Save (localStorage) for Accounting & Invoice Editors
        document.addEventListener('DOMContentLoaded', function() {
            window.initWatheeqSelectSearch(document);

            var path = window.location.pathname;
            if (!/\/(journals\/create-editor|invoices\/create-editor|vouchers\/)/.test(path)) return;
            var form = document.querySelector('main form[method="POST"], main form[method="post"]');
            if (!form) return;

            var draftKey = 'watheeq_draft:' + path + ':{{ $currentUser->id ?? 0 }}';
            var saveDraft = function() {
                var data = {};
                form.querySelectorAll('input[name], select[name], textarea[name]').forEach(function(el) {
                    if (el.type === 'hidden' || el.name === '_token' || el.readOnly) return;
                    if (el.type === 'checkbox' || el.type === 'radio') {
                        if (el.checked) data[el.name] = el.value;
                    } else if (el.value !== '' && el.value !== '0.000') {
                        data[el.name] = el.value;
                    }
                });
                if (Object.keys(data).length > 1) {
                    try { localStorage.setItem(draftKey, JSON.stringify({ ts: Date.now(), data: data })); } catch (_) {}
                }
            };
            form.addEventListener('input', saveDraft);
            form.addEventListener('change', saveDraft);
            form.addEventListener('submit', function() {
                try { localStorage.removeItem(draftKey); } catch (_) {}
            });

            try {
                var raw = localStorage.getItem(draftKey);
                if (raw) {
                    var parsed = JSON.parse(raw);
                    if (parsed && parsed.data && Object.keys(parsed.data).length > 1) {
                        var bar = document.createElement('div');
                        bar.className = 'mb-3 bg-amber-50 border border-amber-200 rounded-xl px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs no-print';
                        bar.innerHTML = '<span class="font-bold text-amber-900">' + @json(t('توجد مسودة محفوظة تلقائياً من جلستك السابقة')) + '</span>'
                            + '<div class="flex gap-2">'
                            + '<button type="button" id="btnRestoreDraft" class="px-3 py-1 bg-[#1F2E4A] text-white rounded-lg font-bold">' + @json(t('استعادة المسودة')) + '</button>'
                            + '<button type="button" id="btnDiscardDraft" class="px-3 py-1 bg-white border border-amber-300 text-amber-900 rounded-lg font-bold">' + @json(t('تجاهل')) + '</button>'
                            + '</div>';
                        form.parentNode.insertBefore(bar, form);
                        document.getElementById('btnRestoreDraft').onclick = function() {
                            Object.keys(parsed.data).forEach(function(name) {
                                var el = form.querySelector('[name="' + name.replace(/"/g, '\\"') + '"]');
                                if (el) {
                                    el.value = parsed.data[name];
                                    el.dispatchEvent(new Event('input', { bubbles: true }));
                                    el.dispatchEvent(new Event('change', { bubbles: true }));
                                }
                            });
                            bar.remove();
                        };
                        document.getElementById('btnDiscardDraft').onclick = function() {
                            try { localStorage.removeItem(draftKey); } catch (_) {}
                            bar.remove();
                        };
                    }
                }
            } catch (_) {}
        });
    </script>

    <!-- Keyboard Shortcuts Cheat Sheet (?) -->
    <div id="watheeqShortcutHelp" class="hidden fixed bottom-4 end-4 z-50 bg-[#1F2E4A] text-white rounded-xl shadow-2xl p-4 text-xs space-y-1.5 border border-white/20 no-print">
        <div class="font-black border-b border-white/20 pb-1 flex justify-between gap-4">
            <span>{{ t('اختصارات لوحة المفاتيح') }}</span>
            <button type="button" onclick="document.getElementById('watheeqShortcutHelp').classList.add('hidden')" class="text-white/70 hover:text-white">&times;</button>
        </div>
        <div><kbd class="px-1.5 py-0.5 bg-white/15 rounded font-mono">Ctrl+S</kbd> {{ t('حفظ / ترحيل النموذج') }}</div>
        <div><kbd class="px-1.5 py-0.5 bg-white/15 rounded font-mono">Esc</kbd> {{ t('إغلاق النوافذ المفتوحة') }}</div>
        <div><kbd class="px-1.5 py-0.5 bg-white/15 rounded font-mono">?</kbd> {{ t('إظهار / إخفاء الاختصارات') }}</div>
    </div>

    <!-- Global 1-Click Accounting Journal Entry Viewer Modal (Hesabate manage/3x.php parity + QA-082 Print) -->
    <div id="watheeqJournalEntryModal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4 no-print">
        <div class="bg-white rounded-2xl max-w-3xl w-full p-5 shadow-2xl space-y-3 border border-gray-200 max-h-[85vh] overflow-y-auto" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
            <div class="flex justify-between items-center border-b pb-2.5 gap-2 no-print">
                <h3 id="watheeqJeModalTitle" class="font-black text-sm text-[#1F2E4A]">{{ t('القيد المحاسبي المرحّل') }}</h3>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="watheeqPrint('jeModalPrintArea', 'a4')" class="px-3 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg text-xs font-bold transition inline-flex items-center gap-1.5 cursor-pointer">
                        <i class="bi bi-printer" aria-hidden="true"></i>
                        <span>{{ t('طباعة القيد') }}</span>
                    </button>
                    <button type="button" onclick="document.getElementById('watheeqJournalEntryModal').classList.add('hidden')" class="text-slate-500 hover:text-slate-800 text-xl font-bold leading-none px-1 cursor-pointer" aria-label="{{ t('إغلاق') }}">&times;</button>
                </div>
            </div>
            <div id="jeModalPrintArea" class="space-y-3" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
                <div class="hidden print:block watheeq-print-only pb-3 mb-3 border-b-2 border-[#1F2E4A]">
                    <div class="flex justify-between items-start gap-4">
                        <div>
                            <div class="text-lg font-black text-[#1F2E4A]">{{ $headerTenantName ?? ($tenant->name ?? t('وثيق لإدارة الأعمال')) }}</div>
                            @if(!empty($tenant->tax_number))
                                <div class="text-[11px] text-slate-700">{{ t('الرقم الضريبي:') }} <strong class="font-mono bidi-ltr">{{ $tenant->tax_number }}</strong></div>
                            @endif
                        </div>
                        <div class="text-end">
                            <div id="watheeqJePrintTitle" class="inline-block px-3 py-1 bg-[#1F2E4A] text-white font-bold text-xs rounded">{{ t('القيد المحاسبي المرحّل') }}</div>
                            <div class="text-[10px] text-slate-600 mt-1">{{ t('تاريخ الطباعة:') }} <span class="font-mono bidi-ltr">{{ date('Y-m-d H:i') }}</span></div>
                        </div>
                    </div>
                </div>
                <div id="watheeqJeModalBody"></div>
            </div>
        </div>
    </div>
</body>
</html>
