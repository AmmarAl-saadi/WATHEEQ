@extends('layouts.app')

@section('title', t('نقاط البيع (POS) | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $isRestaurant = ($tenant->industry_profile ?? '') === 'restaurant';
    $currency = $tenant->currency ?? 'JOD';
@endphp
<div class="space-y-6 min-w-0" dir="{{ $isEn ? 'ltr' : 'rtl' }}">

    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('منظومة التجزئة، الصيدليات، السوبرماركت والمطاعم') }}</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('نقاط البيع') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('نقاط البيع (POS): الكاشير، الحملات، والورديات') }}</h1>
            <p class="text-xs text-gray-500">{{ t('إدارة فواتير البيع المباشر، العروض وحملات النقاط، وجرد الصناديق وتقارير Z-Report') }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('erp.pos') }}" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('فتح شاشة كاشير POS المباشرة') }}
            </a>
            <a href="{{ route('erp.pos.options') }}" class="px-4 py-2.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('خيارات وإعدادات نقاط البيع (POS)') }}
            </a>
            <a href="{{ route('erp.pos.reports') }}" class="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('كشف فواتير POS') }}
            </a>
            <a href="{{ route('erp.pos.shifts') }}" class="px-4 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded-xl text-xs font-bold transition border">
                {{ t('تسليم واستلام عهدة الوردية') }}
            </a>
        </div>
    </div>

    <!-- Quick KPIs -->
    <div class="grid grid-cols-1 sm:grid-cols-2 {{ $isRestaurant ? 'lg:grid-cols-4' : 'lg:grid-cols-3' }} gap-4">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('مبيعات POS اليوم النقدية والبطاقات') }}</div>
            <div class="text-2xl font-black text-[#1F2E4A] font-mono">{{ number_format($todaySales, 3) }} <span class="text-xs font-normal text-gray-600">{{ $currency }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('إجمالي فواتير نقطة البيع الصادرة اليوم') }}</div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('الحملات الترويجية الفعالة') }}</div>
            <div class="text-2xl font-black text-emerald-600">{{ $campaignsCount }} <span class="text-xs font-normal text-gray-600">{{ t('حملة نشطة') }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('عروض وخصومات ونقاط ولاء') }}</div>
        </div>

        @if($isRestaurant)
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('طاولات الصالة المعرفة') }}</div>
            <div class="text-2xl font-black text-gray-900">{{ $tablesCount }} <span class="text-xs font-normal text-gray-600">{{ t('طاولة') }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('الصالات ونقاط الخدمة') }}</div>
        </div>
        @endif

        <a href="{{ route('erp.pos.shifts') }}" class="block bg-white p-4 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] transition">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('الوردية الحالية للكاشير') }}</div>
            @if(!empty($currentShift))
                <div class="text-2xl font-black text-emerald-700">
                    {{ t('مفتوحة') }}
                    <span class="text-xs font-normal text-gray-600">{{ t('نشطة') }}</span>
                </div>
                <div class="text-[11px] text-gray-500 mt-1 font-mono">{{ $currentShift->shift_no }} · {{ $currentShift->cashier_name }}</div>
            @else
                <div class="text-2xl font-black text-rose-700">
                    {{ t('مغلقة') }}
                    <span class="text-xs font-normal text-gray-500">{{ t('غير نشطة') }}</span>
                </div>
                <div class="text-[11px] text-gray-400 mt-1">{{ t('لا توجد وردية مفتوحة حالياً') }}</div>
            @endif
        </a>
    </div>

    <!-- 4 Master Modules of Watheeq POS -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">

        <!-- Card 1: تعريفات -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('1. تعريفات POS') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('قوائم') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                @if($isRestaurant)
                    <a href="{{ route('erp.pos.tables') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                        <span>{{ t('• الطاولات وصالات الجلوس') }}</span>
                        <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('طاولات') }}</span>
                    </a>
                @endif
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• تعريف الأصناف والباركود والأقسام') }}</span>
                    <span class="text-[9px] text-gray-400">{{ t('أصناف') }}</span>
                </a>
                <a href="{{ route('erp.pos.campaigns') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• خصومات البطاقات البنكية') }}</a>
                <a href="{{ route('erp.pos.options') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• إعدادات نقطة البيع والطابعة') }}</a>
            </div>
        </div>

        <!-- Card 2: الحملات والعروض -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('2. الحملات الترويجية') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700">{{ t('عروض') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.pos.campaigns') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• الحملة الشاملة والخصومات') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('حملات') }}</span>
                </a>
                <a href="{{ route('erp.pos.campaigns') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• حملة نقاط الولاء والمكافآت') }}</span>
                    <span class="text-[9px] text-gray-400">{{ t('نقاط') }}</span>
                </a>
                <a href="{{ route('erp.pos.campaigns') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• حملة بطاقات وأسعار خاصة') }}</a>
                <a href="{{ route('erp.pos.campaigns') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• حملة خصم على الشراء خلال فترة محددة') }}</a>
            </div>
        </div>

        <!-- Card 3: تحكم والورديات -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('3. تحكم والورديات') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('عهدة') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.pos.shifts') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• تسليم واستلام العهدة (Z-Report)') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('ورديات') }}</span>
                </a>
                <a href="{{ route('erp.journals.editor') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• القيود المحاسبية والترحيل') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('ترحيل') }}</span>
                </a>
                @if($isRestaurant)
                    <a href="{{ route('erp.pos.tables') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• الطاولات والمستخدمين') }}</a>
                @endif
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• عهدة أصناف الكاشير') }}</a>
            </div>
        </div>

        <!-- Card 4: كاشير POS -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('4. عمليات POS') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('بيع سريع') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.pos') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• شاشة فاتورة POS السريعة') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('كاشير') }}</span>
                </a>
                <a href="{{ route('erp.pos') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• تعليق واسترجاع الفواتير (Hold)') }}</a>
                <a href="{{ route('erp.currencies') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• فئات العملات المقبولة بالكاشير') }}</a>
                <a href="{{ route('erp.pos.options') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• خيارات طابعة الإيصالات 80mm ودرج الكاش') }}</a>
            </div>
        </div>

    </div>

    <!-- Card 5: تقارير الـ POS التفصيلية (15 تقرير تحليلي) -->
    <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b pb-2">
            <h3 class="text-sm font-black text-[#1F2E4A]">{{ t('5. تقارير الـ POS التحليلية') }}</h3>
            <span class="text-xs font-bold text-gray-500">{{ t('15 تقريراً تحليلياً شاملاً') }}</span>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-2.5 text-xs">
            <a href="{{ route('erp.pos.reports', ['report' => 'invoices']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• كشف فواتير POS') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('سجل فواتير الصندوق') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'transactions']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• كشف حركات الفواتير') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('حركات تفصيلية') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'item_totals']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• مجاميع حركات الأصناف') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('كميات ومبالغ') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'points_earned']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• تقرير حملة نقاط') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('نقاط مكتسبة') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'points_redeemed']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• تقرير سحب نقاط والخصومات') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('خصومات وحملات مطبقة') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'stock_movements']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• حركة الأصناف POS') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('سحب المخازن') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'invoice_times']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• كشف أوقات الفواتير') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('ذروة المبيعات') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'pending_tables']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• كشف فواتير معلقة') }}</span>
                <span class="text-[10px] text-gray-400">{{ $isRestaurant ? t('معلقة على الطاولات') : t('فواتير غير مسددة') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'cash_drawer']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• تقرير العهدة والدرج') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('فوارق العهدة') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'cashbox_statement']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• كشف حساب صندوق POS') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('نقد وفيزا') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'monthly_sales']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• نسب المبيعات الشهرية') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('مقارنات الأداء') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'drawer_openings']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• تقرير فتح الصندوق') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('سجل أوقات الفتح') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'credit_cards', 'payment_method' => 'card']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• بطاقات الائتمان') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('تسويات البنوك') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'staff_times']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• تقرير الأرقام والأوقات') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('تحليل الموظفين') }}</span>
            </a>
            <a href="{{ route('erp.pos.reports', ['report' => 'sales_margins']) }}" class="p-2 rounded-lg border border-gray-100 hover:border-[#1F2E4A] hover:bg-gray-50 flex flex-col">
                <span class="font-bold text-gray-800">{{ t('• تقرير نسب المبيعات') }}</span>
                <span class="text-[10px] text-gray-400">{{ t('أرباح الأصناف') }}</span>
            </a>
        </div>
    </div>

</div>
@endsection
