@extends('layouts.app')

@section('title', t('تقرير أعمار الديون والذمم') . ' | ' . ($type === 'customer' ? t('العملاء') : t('الموردين')))

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('تقرير أعمار الديون والذمم') . ' — ' . ($type === 'customer' ? t('العملاء') : t('الموردين')),
    ])
    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.reports') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('التقارير المالية والميزان') }}</a>
                <span class="text-xs text-gray-400">/</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('كشف أعمار الديون والذمم (Aging Report)') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">
                {{ t('تحليل أعمار ديون') }} {{ $type === 'customer' ? t('العملاء (ذمم مدينة)') : t('الموردين (ذمم دائنة)') }}
            </h1>
            <p class="text-xs text-gray-500">{{ t('تصنيف الفواتير والمستحقات حسب فترات الاستحقاق والتأخير (30، 60، 90، 120+ يوماً)') }}</p>
        </div>
        <div class="flex gap-2 flex-wrap items-center">
            <a href="{{ route('erp.reports.aging', ['type' => 'customer']) }}" class="px-4 py-2 rounded-xl text-xs font-bold transition {{ $type === 'customer' ? 'bg-[#1F2E4A] text-white shadow' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                {{ t('أعمار ذمم العملاء') }}
            </a>
            <a href="{{ route('erp.reports.aging', ['type' => 'supplier']) }}" class="px-4 py-2 rounded-xl text-xs font-bold transition {{ $type === 'supplier' ? 'bg-[#1F2E4A] text-white shadow' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                {{ t('أعمار ذمم الموردين') }}
            </a>
            <button onclick="window.print()" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('طباعة التقرير (A4)') }}
            </button>
        </div>
    </div>

    <!-- Summary Metrics Cards -->
    <div class="grid grid-cols-2 md:grid-cols-6 gap-3">
        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('حالي (1-30 يوم)') }}</span>
            <h3 class="text-base font-black text-emerald-700 mt-1">{{ number_format($grandTotals['current'], 3) }}</h3>
        </div>
        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('31-60 يوم') }}</span>
            <h3 class="text-base font-black text-blue-700 mt-1">{{ number_format($grandTotals['days_30'], 3) }}</h3>
        </div>
        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('61-90 يوم') }}</span>
            <h3 class="text-base font-black text-amber-600 mt-1">{{ number_format($grandTotals['days_60'], 3) }}</h3>
        </div>
        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('91-120 يوم') }}</span>
            <h3 class="text-base font-black text-orange-600 mt-1">{{ number_format($grandTotals['days_90'], 3) }}</h3>
        </div>
        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('+120 يوم (متعثر)') }}</span>
            <h3 class="text-base font-black text-rose-700 mt-1">{{ number_format($grandTotals['days_120_plus'], 3) }}</h3>
        </div>
        <div class="bg-[#1F2E4A] text-white p-3.5 rounded-xl shadow-sm">
            <span class="text-[11px] font-bold text-gray-200">{{ t('إجمالي المديونية') }}</span>
            <h3 class="text-base font-black text-white mt-1">{{ number_format($grandTotals['total'], 3) }} <span class="text-[10px]">{{ $tenant->currency ?? 'JOD' }}</span></h3>
        </div>
    </div>

    <!-- Aging Data Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-200 flex justify-between items-center bg-[#F8F9FA]">
            <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('جدول تفصيل الذمم حسب فترات التأخير (') }}{{ count($agingData) }} {{ t('جهة)') }}</h2>
            <span class="text-xs text-gray-500">{{ t('العملة:') }} {{ $tenant->currency ?? 'JOD' }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-[#CED4DA]/30 text-gray-700 border-b font-bold">
                    <tr>
                        <th class="p-3">{{ t('الكود') }}</th>
                        <th class="p-3">{{ t('اسم') }} {{ $type === 'customer' ? t('العميل') : t('المورد') }}</th>
                        <th class="p-3">{{ t('الهاتف') }}</th>
                        <th class="p-3 text-end">{{ t('1-30 يوم') }}</th>
                        <th class="p-3 text-end">{{ t('31-60 يوم') }}</th>
                        <th class="p-3 text-end">{{ t('61-90 يوم') }}</th>
                        <th class="p-3 text-end">{{ t('91-120 يوم') }}</th>
                        <th class="p-3 text-end">{{ t('+120 يوم') }}</th>
                        <th class="p-3 text-end">{{ t('المجموع الكلي') }}</th>
                        <th class="p-3 text-center no-print">{{ t('كشف حساب') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($agingData as $row)
                        <tr class="hover:bg-gray-50 transition">
                            <td class="p-3 font-mono text-slate-600"><span class="bidi-ltr">{{ $row['contact']->code ?? $row['contact']->id }}</span></td>
                            <td class="p-3 font-bold text-gray-900">{{ $row['contact']->name }}</td>
                            <td class="p-3 font-mono text-slate-600"><span class="bidi-ltr">{{ $row['contact']->phone ?? '-' }}</span></td>
                            <td class="p-3 font-mono text-end {{ $row['current'] > 0 ? 'text-emerald-700 font-bold' : 'text-gray-300' }}">
                                {{ $row['current'] > 0 ? number_format($row['current'], 3) : '-' }}
                            </td>
                            <td class="p-3 font-mono text-end {{ $row['days_30'] > 0 ? 'text-blue-700 font-bold' : 'text-gray-300' }}">
                                {{ $row['days_30'] > 0 ? number_format($row['days_30'], 3) : '-' }}
                            </td>
                            <td class="p-3 font-mono text-end {{ $row['days_60'] > 0 ? 'text-amber-600 font-bold' : 'text-gray-300' }}">
                                {{ $row['days_60'] > 0 ? number_format($row['days_60'], 3) : '-' }}
                            </td>
                            <td class="p-3 font-mono text-end {{ $row['days_90'] > 0 ? 'text-orange-600 font-bold' : 'text-gray-300' }}">
                                {{ $row['days_90'] > 0 ? number_format($row['days_90'], 3) : '-' }}
                            </td>
                            <td class="p-3 font-mono text-end {{ $row['days_120_plus'] > 0 ? 'text-rose-700 font-bold' : 'text-gray-300' }}">
                                {{ $row['days_120_plus'] > 0 ? number_format($row['days_120_plus'], 3) : '-' }}
                            </td>
                            <td class="p-3 font-mono font-black text-end text-gray-900">
                                {{ number_format($row['total'], 3) }}
                            </td>
                            <td class="p-3 text-center no-print">
                                <a href="{{ route('erp.contacts.statement', $row['contact']->id) }}" class="px-2.5 py-1 bg-gray-100 hover:bg-[#1F2E4A] hover:text-white rounded text-[11px] font-bold transition">
                                    {{ t('عرض') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="p-8 text-center text-gray-400 font-bold">
                                {{ t('لا توجد ذمم أو ديون قائمة حالياً.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-[#F8F9FA] font-bold border-t text-gray-900">
                    <tr>
                        <td colspan="3" class="p-3 text-end">{{ t('المجموع العام:') }}</td>
                        <td class="p-3 text-end font-mono text-emerald-700">{{ number_format($grandTotals['current'], 3) }}</td>
                        <td class="p-3 text-end font-mono text-blue-700">{{ number_format($grandTotals['days_30'], 3) }}</td>
                        <td class="p-3 text-end font-mono text-amber-600">{{ number_format($grandTotals['days_60'], 3) }}</td>
                        <td class="p-3 text-end font-mono text-orange-600">{{ number_format($grandTotals['days_90'], 3) }}</td>
                        <td class="p-3 text-end font-mono text-rose-700">{{ number_format($grandTotals['days_120_plus'], 3) }}</td>
                        <td class="p-3 text-end font-mono text-gray-900 font-black">{{ number_format($grandTotals['total'], 3) }}</td>
                        <td class="p-3 text-center no-print">-</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
