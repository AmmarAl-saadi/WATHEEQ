@extends('layouts.app')

@section('title', __('dashboard.title') . ' | وثيق ERP')

@section('content')
@php
    $can = $canPerm ?? static fn (string $p): bool => true;
    $showFinancialDashboard = $can('accounting.view') || $can('reports.view');
    $dashTenantName = (app()->getLocale() === 'en' && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? '');
@endphp
<div class="space-y-6 min-w-0 max-w-full overflow-x-hidden">

@if(!$showFinancialDashboard)
    {{-- Department-Focused Workspace Launcher (POS / HR / Sales / Warehouse / Hospitality) --}}
    <div class="bg-white p-5 rounded-xl border border-[#CED4DA] shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-3">
        <div>
            <h1 class="text-lg font-black text-[#1F2E4A]">{{ t('مساحة العمل المخصصة') }} — {{ t($currentUser->role_name_ar ?? t('المستخدم')) }}</h1>
            <p class="text-xs text-gray-500 mt-0.5"><span dir="auto">{{ $dashTenantName }}</span> · <span dir="ltr" class="inline-block">{{ now()->translatedFormat('d F Y') }}</span></p>
        </div>
        <span class="px-3 py-1 rounded-lg bg-[#1F2E4A]/10 text-[#1F2E4A] text-xs font-bold border border-[#1F2E4A]/20">
            {{ $currentUser->name ?? '' }}
        </span>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        @if($can('pos.view'))
            <a href="{{ route('erp.pos') }}" class="bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-2xl p-6 shadow-md transition space-y-2">
                <span class="text-xs font-mono bg-white/20 px-2 py-0.5 rounded">POS</span>
                <h2 class="text-lg font-black">{{ t('شاشة الكاشير (POS)') }}</h2>
                <p class="text-xs text-white/80">{{ t('بدء البيع السريع، قراءة الباركود، وإصدار إيصالات حرارية 80mm') }}</p>
            </a>
            <a href="{{ route('erp.pos.shifts') }}" class="bg-white hover:border-[#1F2E4A] rounded-2xl p-6 border border-gray-200 shadow-sm transition space-y-2">
                <h2 class="text-base font-black text-[#1F2E4A]">{{ t('ورديات الكاشير') }}</h2>
                <p class="text-xs text-gray-500">{{ t('فتح وإغلاق الوردية ومطابقة عهدة الصندوق') }}</p>
            </a>
        @endif
        @if($can('invoicing.create'))
            <a href="{{ route('erp.invoices.editor', ['type' => 'sale']) }}" class="bg-white hover:border-[#1F2E4A] rounded-2xl p-6 border border-gray-200 shadow-sm transition space-y-2">
                <h2 class="text-base font-black text-[#1F2E4A]">{{ t('فاتورة مبيعات') }}</h2>
                <p class="text-xs text-gray-500">{{ t('إنشاء وترحيل فاتورة مبيعات ضريبية جديدة') }}</p>
            </a>
            <a href="{{ route('erp.vouchers.editor', ['type' => 'receipt']) }}" class="bg-white hover:border-[#1F2E4A] rounded-2xl p-6 border border-gray-200 shadow-sm transition space-y-2">
                <h2 class="text-base font-black text-[#1F2E4A]">{{ t('سند قبض مالي') }}</h2>
                <p class="text-xs text-gray-500">{{ t('تسجيل مقبوضات نقدية أو شيكات من العملاء') }}</p>
            </a>
        @endif
        @if($can('hr.view'))
            <a href="{{ route('erp.hr') }}" class="bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-2xl p-6 shadow-md transition space-y-2">
                <span class="text-xs font-mono bg-white/20 px-2 py-0.5 rounded">HR</span>
                <h2 class="text-lg font-black">{{ t('سجل الموظفين والرواتب') }}</h2>
                <p class="text-xs text-white/80">{{ t('إدارة ملفات الموظفين، العقود، والضمان الاجتماعي') }}</p>
            </a>
            @if($can('hr.manage'))
                <a href="{{ route('erp.hr.employee_editor') }}" class="bg-white hover:border-[#1F2E4A] rounded-2xl p-6 border border-gray-200 shadow-sm transition space-y-2">
                    <h2 class="text-base font-black text-[#1F2E4A]">{{ t('بطاقة موظف جديد') }}</h2>
                    <p class="text-xs text-gray-500">{{ t('تسجيل موظف جديد وربطه بالرواتب والضمان') }}</p>
                </a>
                <a href="{{ route('erp.hr.payroll') }}" class="bg-white hover:border-[#1F2E4A] rounded-2xl p-6 border border-gray-200 shadow-sm transition space-y-2">
                    <h2 class="text-base font-black text-[#1F2E4A]">{{ t('مسير الرواتب والضمان') }}</h2>
                    <p class="text-xs text-gray-500">{{ t('احتساب مسير الرواتب الشهري واقتطاعات الضمان الاجتماعي') }}</p>
                </a>
            @endif
        @endif
        @if($can('crm.view'))
            <a href="{{ route('erp.crm.pipeline') }}" class="bg-white hover:border-[#1F2E4A] rounded-2xl p-6 border border-gray-200 shadow-sm transition space-y-2">
                <h2 class="text-base font-black text-[#1F2E4A]">{{ t('مسار المبيعات') }}</h2>
                <p class="text-xs text-gray-500">{{ t('متابعة الفرص البيعية والعملاء المحتملين') }}</p>
            </a>
        @endif
        @if($can('hotels.view'))
            <a href="{{ route('erp.hotels') }}" class="bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-2xl p-6 shadow-md transition space-y-2">
                <h2 class="text-lg font-black">{{ t('إدارة الفنادق') }}</h2>
                <p class="text-xs text-white/80">{{ t('حجوزات الغرف، تسجيل الدخول، وفواتير النزلاء') }}</p>
            </a>
        @endif
    </div>
@else
    {{-- Executive header --}}
    <div class="bg-white p-4 rounded-xl border border-[#CED4DA] shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-3">
        <div>
            <h1 class="text-lg font-black text-[#1F2E4A]">{{ __('dashboard.title') }}</h1>
            <p class="text-[11px] text-gray-500 mt-0.5"><span dir="auto">{{ $dashTenantName }}</span> · <span dir="ltr" class="inline-block">{{ now()->translatedFormat('d F Y') }}</span></p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-[11px] font-bold">
            <span class="px-2.5 py-1 rounded bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ __('dashboard.currency_note', ['currency' => $currency]) }}</span>
            <span class="px-2.5 py-1 rounded bg-[#F8F9FA] text-gray-600 border border-[#CED4DA]">{{ __('dashboard.updated') }}: <span dir="ltr" class="inline-block">{{ now()->format('H:i') }}</span></span>
        </div>
    </div>

    {{-- Six KPI cards: Sales, Gross profit, Net profit, Receivables, Cash, Inventory --}}
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
        <a href="{{ route('erp.invoices') }}" class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden hover:shadow transition">
            <span class="text-[11px] font-semibold text-gray-500 block">{{ __('dashboard.kpi.sales') }}</span>
            <h3 class="text-xl font-black text-[#1F2E4A] mt-1 font-mono" dir="ltr">{{ number_format($totalSales, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-[#1F2E4A]"></div>
        </a>

        <div class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden">
            <span class="text-[11px] font-semibold text-gray-500 block">{{ __('dashboard.kpi.gross_profit') }}</span>
            <h3 class="text-xl font-black text-blue-700 mt-1 font-mono" dir="ltr">{{ number_format($grossProfit, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-blue-600"></div>
        </div>

        <div class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden">
            <span class="text-[11px] font-semibold text-gray-500 block">{{ __('dashboard.kpi.net_profit') }}</span>
            <h3 class="text-xl font-black {{ $netProfit >= 0 ? 'text-emerald-700' : 'text-rose-700' }} mt-1 font-mono" dir="ltr">{{ number_format($netProfit, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 {{ $netProfit >= 0 ? 'bg-emerald-600' : 'bg-rose-600' }}"></div>
        </div>

        <a href="{{ route('erp.reports.aging') }}" class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden hover:shadow transition">
            <span class="text-[11px] font-semibold text-gray-500 block">{{ __('dashboard.kpi.receivables') }}</span>
            <h3 class="text-xl font-black text-gray-800 mt-1 font-mono" dir="ltr">{{ number_format($totalReceivables, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-sky-600"></div>
        </a>

        <a href="{{ route('erp.accounts') }}" class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden hover:shadow transition">
            <span class="text-[11px] font-semibold text-gray-500 block">{{ __('dashboard.kpi.cash') }}</span>
            <h3 class="text-xl font-black text-[#1F2E4A] mt-1 font-mono" dir="ltr">{{ number_format($totalCashBank, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-amber-500"></div>
        </a>

        <a href="{{ route('erp.products') }}" class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden hover:shadow transition">
            <span class="text-[11px] font-semibold text-gray-500 block">{{ __('dashboard.kpi.inventory') }}</span>
            <h3 class="text-xl font-black text-purple-700 mt-1 font-mono" dir="ltr">{{ number_format($inventoryValue, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-purple-600"></div>
        </a>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

        {{-- Monthly sales chart --}}
        <div class="xl:col-span-2 bg-white rounded-xl border border-[#CED4DA] shadow-sm p-5 space-y-4">
            <div class="flex justify-between items-start border-b border-[#CED4DA] pb-3">
                <div>
                    <h2 class="text-sm font-black text-[#1F2E4A]">{{ __('dashboard.monthly.title') }}</h2>
                    <p class="text-[11px] text-gray-500">{{ __('dashboard.monthly.subtitle') }}</p>
                </div>
                <span class="text-[11px] font-mono font-bold text-[#1F2E4A]">{{ number_format(array_sum(array_column($monthlySales, 'value')), 3) }} {{ $currency }}</span>
            </div>

            <div class="flex items-end justify-between gap-2 sm:gap-4 h-56 pt-2" dir="ltr">
                @foreach($monthlySales as $month)
                    @php $pct = $monthlyPeak > 0 ? max(2, round($month['value'] / $monthlyPeak * 100, 1)) : 2; @endphp
                    <div class="flex-1 flex flex-col items-center justify-end h-full gap-1">
                        <span class="text-[9px] font-mono font-bold text-[#1F2E4A]">{{ number_format($month['value'], 0) }}</span>
                        <div class="w-full max-w-[46px] bg-[#1F2E4A] rounded-t transition-all" style="height: {{ $pct }}%" title="{{ $month['label'] }} — {{ number_format($month['value'], 3) }} {{ $currency }}"></div>
                        <span class="text-[10px] font-bold text-gray-600">{{ $month['short'] }}</span>
                        <span class="text-[9px] text-gray-400 hidden sm:block">{{ $month['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Action centre --}}
        <div class="bg-white rounded-xl border border-[#CED4DA] shadow-sm p-5 space-y-3">
            <div class="border-b border-[#CED4DA] pb-3">
                <h2 class="text-sm font-black text-[#1F2E4A]">{{ __('dashboard.actions.title') }}</h2>
                <p class="text-[11px] text-gray-500">{{ __('dashboard.actions.subtitle') }}</p>
            </div>

            {{-- Upcoming cheques --}}
            <div class="space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-gray-700">{{ __('dashboard.actions.cheques') }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">{{ $upcomingCheques->count() }}</span>
                </div>
                @forelse($upcomingCheques as $chq)
                    {{-- QA-120: Prevent 1-char Arabic drawer truncation by stacking drawer name cleanly over cheque metadata --}}
                    <a href="{{ route('erp.cheques') }}" class="block text-[11px] p-2 rounded-lg border border-gray-100 hover:bg-gray-50 transition space-y-1">
                        <div class="font-bold text-gray-800 break-words leading-snug">{{ $chq->drawer_name }}</div>
                        <div class="flex flex-wrap items-center justify-between gap-1.5">
                            <span class="font-mono text-[10px] font-bold text-[#1F2E4A]">{{ $chq->cheque_no }}</span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="font-mono font-bold text-[#1F2E4A] whitespace-nowrap" dir="ltr">{{ number_format($chq->amount, 3) }}</span>
                                <span class="font-mono text-[10px] text-gray-600 whitespace-nowrap bg-gray-100 px-1.5 py-0.5 rounded" dir="ltr">{{ $chq->due_date }}</span>
                            </div>
                        </div>
                    </a>
                @empty
                    <p class="text-[11px] text-gray-400">{{ __('dashboard.actions.no_cheques') }}</p>
                @endforelse
            </div>

            <div class="border-t border-[#CED4DA] pt-2 space-y-1.5">
                <a href="{{ route('erp.products') }}" class="flex items-center justify-between text-[11px] p-1.5 rounded hover:bg-amber-50">
                    <span class="font-bold text-gray-700">{{ __('dashboard.actions.low_stock') }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">{{ $lowStockCount }}</span>
                </a>
                <a href="{{ route('erp.jofotara.hub') }}" class="flex items-center justify-between text-[11px] p-1.5 rounded hover:bg-rose-50">
                    <span class="font-bold text-gray-700">{{ __('dashboard.actions.rejected') }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $rejectedInvoiceCount > 0 ? 'bg-rose-100 text-rose-800' : 'bg-gray-100 text-gray-600' }}">{{ $rejectedInvoiceCount }}</span>
                </a>
                <a href="{{ route('erp.reports') }}" class="flex items-center justify-between text-[11px] p-1.5 rounded hover:bg-gray-50">
                    <span class="font-bold text-gray-700">{{ __('dashboard.actions.payables') }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 text-gray-700 font-mono whitespace-nowrap" dir="ltr">{{ number_format($totalPayables, 3) }}</span>
                </a>
            </div>
        </div>
    </div>

    @if(isset($hasModule) && $hasModule('projects'))
    {{-- Project profitability --}}
    <div class="bg-white rounded-xl border border-[#CED4DA] shadow-sm p-5 space-y-4">
        <div class="flex justify-between items-start border-b border-[#CED4DA] pb-3">
            <div>
                <h2 class="text-sm font-black text-[#1F2E4A]">{{ __('dashboard.project.title') }}</h2>
                <p class="text-[11px] text-gray-500">{{ __('dashboard.project.subtitle') }}</p>
            </div>
            <a href="{{ route('erp.projects') }}" class="text-[11px] font-bold text-[#1F2E4A] underline">{{ __('dashboard.project.all') }}</a>
        </div>

        @if($project)
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <div class="p-3 rounded-lg bg-[#F8F9FA] border border-[#CED4DA]">
                    <span class="text-[10px] font-semibold text-gray-500 block">{{ __('dashboard.project.contract') }}</span>
                    <span class="text-base font-black font-mono text-[#1F2E4A]">{{ number_format($project['contract_value'], 3) }}</span>
                    <span class="text-[10px] text-gray-400">{{ $currency }}</span>
                </div>
                <div class="p-3 rounded-lg bg-[#F8F9FA] border border-[#CED4DA]">
                    <span class="text-[10px] font-semibold text-gray-500 block">{{ __('dashboard.project.expected_cost') }}</span>
                    <span class="text-base font-black font-mono text-gray-800">{{ number_format($project['expected_cost'], 3) }}</span>
                    <span class="text-[10px] text-gray-400">{{ $currency }}</span>
                </div>
                <div class="p-3 rounded-lg bg-[#F8F9FA] border border-[#CED4DA]">
                    <span class="text-[10px] font-semibold text-gray-500 block">{{ __('dashboard.project.gross_profit') }}</span>
                    <span class="text-base font-black font-mono text-emerald-700 inline-block" dir="ltr">{{ number_format($project['gross_profit'], 3) }}</span>
                    <span class="text-[10px] text-gray-400">{{ $currency }}</span>
                </div>
                <div class="p-3 rounded-lg bg-[#F8F9FA] border border-[#CED4DA]">
                    <span class="text-[10px] font-semibold text-gray-500 block">{{ __('dashboard.project.margin') }}</span>
                    <span class="text-base font-black font-mono text-[#1F2E4A]">{{ $project['margin'] }}%</span>
                    <span class="text-[10px] text-gray-400">{{ $project['code'] ?? '' }}</span>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-1">
                <div>
                    <div class="flex justify-between text-[11px] font-bold mb-1">
                        <span class="text-gray-700">{{ __('dashboard.project.completion') }}</span>
                        <span class="font-mono">{{ $project['completion'] }}%</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2.5 overflow-hidden">
                        <div class="bg-[#1F2E4A] h-2.5 rounded-full" style="width: {{ $project['completion'] }}%"></div>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between text-[11px] font-bold mb-1">
                        <span class="text-gray-700">{{ __('dashboard.project.budget_consumed') }}</span>
                        <span class="font-mono">{{ $project['budget_consumed'] }}%</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2.5 overflow-hidden">
                        <div class="bg-amber-500 h-2.5 rounded-full" style="width: {{ $project['budget_consumed'] }}%"></div>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between text-[11px] font-bold mb-1">
                        <span class="text-gray-700">{{ __('dashboard.project.cash_collected') }}</span>
                        <span class="font-mono">{{ $project['cash_collected'] }}%</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2.5 overflow-hidden">
                        <div class="bg-emerald-600 h-2.5 rounded-full" style="width: {{ $project['cash_collected'] }}%"></div>
                    </div>
                </div>
            </div>
            <p class="text-[10px] text-gray-400">{{ $project['name'] }}</p>
        @else
            <p class="text-[11px] text-gray-500 py-3">{{ __('dashboard.project.empty') }}</p>
        @endif
    </div>
    @endif

    {{-- Quick action tiles --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3">
        <a href="{{ route('erp.invoices.editor', ['type' => 'sale']) }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">{{ __('dashboard.quick.sale_invoice') }}</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">{{ __('dashboard.quick.sale_invoice_sub') }}</span>
        </a>
        <a href="{{ route('erp.invoices.editor', ['type' => 'purchase']) }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">{{ __('dashboard.quick.purchase_invoice') }}</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">{{ __('dashboard.quick.purchase_invoice_sub') }}</span>
        </a>
        <a href="{{ route('erp.vouchers.editor', ['type' => 'receipt']) }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">{{ __('dashboard.quick.receipt_voucher') }}</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">{{ __('dashboard.quick.receipt_voucher_sub') }}</span>
        </a>
        <a href="{{ route('erp.vouchers.editor', ['type' => 'payment']) }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">{{ __('dashboard.quick.payment_voucher') }}</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">{{ __('dashboard.quick.payment_voucher_sub') }}</span>
        </a>
        <a href="{{ route('erp.vouchers.payment_editor') }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">{{ __('dashboard.quick.expense_voucher') }}</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">{{ __('dashboard.quick.expense_voucher_sub') }}</span>
        </a>
        <a href="{{ route('erp.phonebook') }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">{{ __('dashboard.quick.phonebook') }}</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">{{ __('dashboard.quick.phonebook_sub') }}</span>
        </a>
        <a href="{{ route('erp.notepad') }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">{{ __('dashboard.quick.notepad') }}</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">{{ __('dashboard.quick.notepad_sub') }}</span>
        </a>
    </div>

    {{-- Financial comparison (QA-040: true net purchases instead of Accounts Payable!) --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 sm:p-6 space-y-4">
        <div class="flex flex-wrap justify-between items-center gap-2 border-b pb-3">
            <div>
                <h3 class="text-sm font-bold text-[#1F2E4A]">{{ __('dashboard.compare.title') }}</h3>
                <p class="text-xs text-gray-500">{{ __('dashboard.compare.subtitle') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs font-bold">
                <span class="flex items-center gap-1.5 text-blue-600"><span class="w-3 h-3 rounded-sm bg-blue-500 inline-block"></span> {{ __('dashboard.kpi.sales') }}</span>
                <span class="flex items-center gap-1.5 text-amber-600"><span class="w-3 h-3 rounded-sm bg-amber-400 inline-block"></span> {{ __('dashboard.compare.expenses') }}</span>
                <span class="flex items-center gap-1.5 text-purple-600"><span class="w-3 h-3 rounded-sm bg-purple-600 inline-block"></span> {{ __('dashboard.compare.purchases') }}</span>
            </div>
        </div>

        @php
            $netPurchasesVal = (float) ($totalPurchases ?? 0);
            $maxMetric = max(1, max(0.0, (float) $totalSales), max(0.0, (float) ($totalExpenses ?? 0)), max(0.0, $netPurchasesVal));
            $salesPct = max(0, min(100, round(((float) $totalSales / $maxMetric) * 100, 1)));
            $expensesPct = max(0, min(100, round(((float) ($totalExpenses ?? 0) / $maxMetric) * 100, 1)));
            $purchasesPct = max(0, min(100, round(($netPurchasesVal / $maxMetric) * 100, 1)));
        @endphp
        <div class="space-y-4 pt-2">
            <div>
                <div class="flex justify-between text-xs font-bold mb-1">
                    <span class="text-blue-700">{{ __('dashboard.compare.sales') }}</span>
                    <span class="font-mono" dir="ltr">{{ number_format($totalSales, 3) }} {{ $currency }}</span>
                </div>
                <div class="w-full bg-gray-100 rounded-full h-3.5 overflow-hidden">
                    <div class="bg-blue-500 h-3.5 rounded-full" style="width: {{ $salesPct }}%"></div>
                </div>
            </div>

            <div>
                <div class="flex justify-between text-xs font-bold mb-1">
                    <span class="text-amber-700">{{ __('dashboard.compare.expenses') }}</span>
                    <span class="font-mono" dir="ltr">{{ number_format($totalExpenses ?? 0, 3) }} {{ $currency }}</span>
                </div>
                <div class="w-full bg-gray-100 rounded-full h-3.5 overflow-hidden">
                    <div class="bg-amber-400 h-3.5 rounded-full" style="width: {{ $expensesPct }}%"></div>
                </div>
            </div>

            <div>
                <div class="flex justify-between text-xs font-bold mb-1">
                    <span class="text-purple-700">{{ __('dashboard.compare.purchases') }}</span>
                    <span class="font-mono" dir="ltr">{{ number_format($netPurchasesVal, 3) }} {{ $currency }}</span>
                </div>
                <div class="w-full bg-gray-100 rounded-full h-3.5 overflow-hidden">
                    <div class="bg-purple-600 h-3.5 rounded-full" style="width: {{ $purchasesPct }}%"></div>
                </div>
            </div>
        </div>
    </div>
@endif
</div>
@endsection
