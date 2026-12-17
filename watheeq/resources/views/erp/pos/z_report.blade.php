@extends('layouts.app')

@section('title', t('تقرير إقفال الوردية (Z-Report) | وثيق POS'))

@section('content')
@php
    $currency = $tenant->currency ?? 'JOD';
    $companyDisplayName = (app()->getLocale() === 'en' && !empty($tenant->name_en))
        ? $tenant->name_en
        : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
    $isClosed = ($shift->status ?? '') === 'closed' || !empty($shift->closed_at);
    $rawVariance = $shift->difference ?? ($shift->variance ?? null);
    $actualCashDisplay = $shift->actual_cash !== null ? number_format((float) $shift->actual_cash, 3) : '-';
    $varianceDisplay = ($isClosed && $rawVariance !== null) ? number_format((float) $rawVariance, 3) : '-';
    $varianceNumeric = $rawVariance !== null ? (float) $rawVariance : 0.0;
@endphp
<div class="space-y-4 font-sans text-xs min-w-0" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Action Bar (no-print) -->
    <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-3 no-print">
        <div class="flex flex-wrap items-center gap-2 min-w-0">
            <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">Z-Report</span>
            <h1 class="text-base font-black text-[#1F2E4A] truncate">{{ t('تقرير إقفال وردية الكاشير (Z-Report)') }}</h1>
            <span class="font-mono font-bold text-gray-600">{{ $shift->shift_no }}</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="watheeqPrint('printableZReport', 'a4')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold shadow-sm transition">
                {{ t('طباعة تقرير الإقفال (A4)') }}
            </button>
            <button type="button" onclick="watheeqPrint('printableZReport', 'thermal')" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition">
                {{ t('طباعة حراري (80mm)') }}
            </button>
            <a href="{{ route('erp.pos.shifts') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold border transition">
                {{ t('رجوع لورديات الكاشير') }}
            </a>
        </div>
    </div>

    <!-- Dedicated Printable Z-Report Sheet -->
    <div id="printableZReport" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 sm:p-8 max-w-3xl mx-auto space-y-5 text-start">

        <!-- Tenant Header -->
        <div class="border-b-2 border-[#1F2E4A] pb-4 flex flex-col sm:flex-row justify-between items-start gap-3">
            <div class="space-y-1">
                <h2 class="text-xl font-black text-[#1F2E4A]">{{ $companyDisplayName }}</h2>
                @if(!empty($tenant->tax_number))
                    <p class="text-[11px] text-gray-600 font-mono">{{ t('الرقم الضريبي:') }} <strong>{{ $tenant->tax_number }}</strong></p>
                @endif
                @if(!empty($tenant->phone))
                    <p class="text-[11px] text-gray-500 font-mono">{{ t('هاتف:') }} {{ $tenant->phone }}</p>
                @endif
            </div>
            <div class="sm:text-end space-y-1">
                <span class="inline-block px-3 py-1 bg-[#1F2E4A] text-white font-bold rounded text-xs">
                    {{ t('تقرير إقفال الوردية (Z-Report)') }}
                </span>
                <div class="font-mono text-sm font-black text-gray-900">{{ $shift->shift_no }}</div>
                <div>
                    @if($isClosed)
                        <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-gray-100 text-gray-800">{{ t('مقفلة ومطابقة') }}</span>
                    @else
                        <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 text-emerald-800">{{ t('مفتوحة') }}</span>
                    @endif
                </div>
            </div>
        </div>

        <!-- Shift Metadata Grid -->
        <div class="bg-gray-50 rounded-xl border border-gray-200 p-4 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3 text-xs">
            <div>
                <span class="text-gray-500 block text-[10px]">{{ t('رقم الوردية') }}</span>
                <strong class="font-mono text-gray-900">{{ $shift->shift_no }}</strong>
            </div>
            <div>
                <span class="text-gray-500 block text-[10px]">{{ t('اسم الكاشير') }}</span>
                <strong class="text-gray-900">{{ $shift->cashier_name }}</strong>
            </div>
            <div>
                <span class="text-gray-500 block text-[10px]">{{ t('وقت البدء') }}</span>
                <strong class="font-mono text-gray-800">{{ $shift->opened_at }}</strong>
            </div>
            <div>
                <span class="text-gray-500 block text-[10px]">{{ t('وقت الإقفال') }}</span>
                <strong class="font-mono text-gray-800">{{ $shift->closed_at ?? t('قيد العمل') }}</strong>
            </div>
        </div>

        <!-- Sales Breakdown by Payment Method & Tax Summary -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="border border-gray-200 rounded-xl overflow-hidden">
                <div class="bg-[#1F2E4A] text-white px-3.5 py-2 font-bold">
                    {{ t('ملخص المبيعات حسب وسيلة الدفع') }}
                </div>
                <div class="p-3.5 space-y-2">
                    <div class="flex justify-between items-center gap-2">
                        <span>{{ t('مبيعات الكاش') }} (<span class="font-mono">{{ (int) ($shiftMetrics['cash_count'] ?? 0) }}</span>)</span>
                        <span class="font-mono font-bold text-emerald-700">{{ number_format((float) $shift->cash_sales, 3) }} {{ $currency }}</span>
                    </div>
                    <div class="flex justify-between items-center gap-2">
                        <span>{{ t('مبيعات البطاقات') }} (<span class="font-mono">{{ (int) ($shiftMetrics['card_count'] ?? 0) }}</span>)</span>
                        <span class="font-mono font-bold text-blue-700">{{ number_format((float) $shift->card_sales, 3) }} {{ $currency }}</span>
                    </div>
                    <div class="flex justify-between items-center gap-2">
                        <span>{{ t('مبيعات أخرى (ذمم / شيكات)') }} (<span class="font-mono">{{ (int) ($shiftMetrics['other_count'] ?? 0) }}</span>)</span>
                        <span class="font-mono font-bold text-gray-700">{{ number_format((float) ($shiftMetrics['other_sales'] ?? 0), 3) }} {{ $currency }}</span>
                    </div>
                    <div class="border-t border-gray-200 pt-2 flex justify-between items-center gap-2 font-black text-[#1F2E4A]">
                        <span>{{ t('إجمالي المبيعات') }} (<span class="font-mono">{{ (int) ($shiftMetrics['invoice_count'] ?? 0) }}</span>)</span>
                        <span class="font-mono">{{ number_format((float) ($shiftMetrics['total_sales'] ?? 0), 3) }} {{ $currency }}</span>
                    </div>
                </div>
            </div>

            <div class="border border-gray-200 rounded-xl overflow-hidden">
                <div class="bg-gray-800 text-white px-3.5 py-2 font-bold">
                    {{ t('الملخص الضريبي للفواتير') }}
                </div>
                <div class="p-3.5 space-y-2">
                    <div class="flex justify-between items-center gap-2">
                        <span>{{ t('الصافي') }}</span>
                        <span class="font-mono font-bold">{{ number_format((float) ($shiftMetrics['subtotal'] ?? 0), 3) }} {{ $currency }}</span>
                    </div>
                    <div class="flex justify-between items-center gap-2">
                        <span>{{ t('الخصم') }}</span>
                        <span class="font-mono font-bold text-rose-700">{{ number_format((float) ($shiftMetrics['discount_total'] ?? 0), 3) }} {{ $currency }}</span>
                    </div>
                    <div class="flex justify-between items-center gap-2">
                        <span>{{ t('الضريبة') }}</span>
                        <span class="font-mono font-bold">{{ number_format((float) ($shiftMetrics['tax_total'] ?? 0), 3) }} {{ $currency }}</span>
                    </div>
                    <div class="border-t border-gray-200 pt-2 flex justify-between items-center gap-2 font-black text-[#1F2E4A]">
                        <span>{{ t('الإجمالي') }}</span>
                        <span class="font-mono">{{ number_format((float) ($shiftMetrics['grand_total'] ?? 0), 3) }} {{ $currency }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Cash Drawer Reconciliation -->
        <div class="border border-gray-200 rounded-xl overflow-hidden">
            <div class="bg-gray-100 text-gray-800 px-3.5 py-2 font-black border-b border-gray-200">
                {{ t('مطابقة الصندوق والعهدة النقدية') }}
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <tbody class="divide-y divide-gray-100">
                        <tr>
                            <td class="py-2.5 px-3.5 font-semibold text-gray-700">{{ t('عهدة البداية') }}</td>
                            <td class="py-2.5 px-3.5 text-end font-mono font-bold">{{ number_format((float) $shift->opening_cash, 3) }} {{ $currency }}</td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3.5 font-semibold text-gray-700">{{ t('مبيعات الكاش') }}</td>
                            <td class="py-2.5 px-3.5 text-end font-mono font-bold text-emerald-700">{{ number_format((float) $shift->cash_sales, 3) }} {{ $currency }}</td>
                        </tr>
                        <tr class="bg-gray-50">
                            <td class="py-2.5 px-3.5 font-black text-gray-900">{{ t('المبلغ المتوقع في الصندوق:') }}</td>
                            <td class="py-2.5 px-3.5 text-end font-mono font-black text-[#1F2E4A]">{{ number_format((float) $shift->expected_cash, 3) }} {{ $currency }}</td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3.5 font-black text-gray-900">{{ t('الفعلي بالدرج') }}</td>
                            <td class="py-2.5 px-3.5 text-end font-mono font-black text-gray-900">
                                {{ $actualCashDisplay }}@if($actualCashDisplay !== '-') {{ $currency }}@endif
                            </td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3.5 font-black text-gray-900">{{ t('الفارق') }}</td>
                            <td class="py-2.5 px-3.5 text-end font-mono font-black {{ $varianceNumeric < 0 ? 'text-rose-600' : 'text-emerald-700' }}">
                                {{ $varianceDisplay }}@if($varianceDisplay !== '-') {{ $currency }}@endif
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Notes -->
        <div class="bg-gray-50 rounded-xl border border-gray-200 p-3.5 text-xs space-y-1">
            <span class="font-bold text-gray-700 block">{{ t('ملاحظات:') }}</span>
            <p class="text-gray-600">{{ !empty($shift->notes) ? $shift->notes : '-' }}</p>
        </div>

        <!-- Signatures -->
        <div class="grid grid-cols-2 gap-6 pt-4 text-center text-[11px] text-gray-600">
            <div>
                <div class="font-bold mb-6">{{ t('توقيع الكاشير') }}</div>
                <div class="border-t border-dashed border-gray-400 pt-1">{{ $shift->cashier_name }}</div>
            </div>
            <div>
                <div class="font-bold mb-6">{{ t('اعتماد مشرف الصالة / المحاسب') }}</div>
                <div class="border-t border-dashed border-gray-400 pt-1">{{ t('الاسم والتوقيع') }}</div>
            </div>
        </div>
    </div>

</div>
@endsection
