@extends('layouts.app')

@section('title', t('تقرير أرباح المبيعات وهوامش الربح | وثيق ERP'))

@section('content')
@php $currency = $tenant->currency ?? 'JOD'; @endphp
<div class="space-y-5 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('تقرير أرباح المبيعات وهوامش الربح'),
        'dateFrom' => $from ?? null,
        'dateTo' => $to ?? null,
    ])
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.reports') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('التقارير المالية') }}</a>
                <span class="text-xs text-gray-400">/</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-800">{{ t('أرباح المبيعات') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('تقرير أرباح المبيعات وهوامش الربح') }}</h1>
            <p class="text-xs text-gray-500">{{ t('مقارنة صافي المبيعات بتكلفة البضاعة المباعة وصافي الربح لكل فاتورة خلال الفترة') }}</p>
        </div>
        <form method="GET" class="flex items-end gap-2 flex-wrap">
            <div>
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('من') }}</label>
                <input type="date" name="from" value="{{ $from }}" class="text-xs p-2 border rounded-lg">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('إلى') }}</label>
                <input type="date" name="to" value="{{ $to }}" class="text-xs p-2 border rounded-lg">
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">{{ t('تحديث') }}</button>
            <button type="button" onclick="window.print()" class="px-4 py-2 bg-emerald-600 text-white text-xs font-bold rounded-lg">{{ t('طباعة') }}</button>
        </form>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white p-4 rounded-xl border shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('صافي المبيعات') }}</span>
            <div class="text-lg font-black text-[#1F2E4A] font-mono mt-1">{{ number_format($totNet, 3) }} {{ $currency }}</div>
        </div>
        <div class="bg-white p-4 rounded-xl border shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('تكلفة البضاعة المباعة') }}</span>
            <div class="text-lg font-black text-amber-700 font-mono mt-1">{{ number_format($totCost, 3) }} {{ $currency }}</div>
        </div>
        <div class="bg-white p-4 rounded-xl border shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('إجمالي ربح المبيعات') }}</span>
            <div class="text-lg font-black {{ $totProfit >= 0 ? 'text-emerald-700' : 'text-rose-700' }} font-mono mt-1">{{ number_format($totProfit, 3) }} {{ $currency }}</div>
        </div>
        <div class="bg-white p-4 rounded-xl border shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('نسبة هامش الربح') }}</span>
            <div class="text-lg font-black text-indigo-700 font-mono mt-1">{{ number_format($overallMargin, 1) }}%</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border shadow-sm overflow-x-auto">
        <table class="w-full text-start text-xs border-collapse">
            <thead class="bg-[#1F2E4A] text-white font-bold">
                <tr>
                    <th class="p-2.5">{{ t('رقم الفاتورة') }}</th>
                    <th class="p-2.5">{{ t('التاريخ') }}</th>
                    <th class="p-2.5">{{ t('العميل') }}</th>
                    <th class="p-2.5 text-center">{{ t('صافي البيع') }}</th>
                    <th class="p-2.5 text-center">{{ t('التكلفة') }}</th>
                    <th class="p-2.5 text-center">{{ t('الربح') }}</th>
                    <th class="p-2.5 text-center">{{ t('الهامش %') }}</th>
                    <th class="p-2.5 text-center no-print">{{ t('إجراءات') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($rows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="p-2.5 font-mono font-bold text-[#1F2E4A]"><span class="bidi-ltr">{{ $r->invoice_no }}</span></td>
                        <td class="p-2.5 font-mono text-slate-600"><span class="bidi-ltr">{{ $r->date }}</span></td>
                        <td class="p-2.5 font-bold text-gray-800">{{ $r->contact_name }}</td>
                        <td class="p-2.5 font-mono text-center font-bold"><span class="bidi-ltr">{{ number_format($r->net, 3) }}</span></td>
                        <td class="p-2.5 font-mono text-center text-amber-700"><span class="bidi-ltr">{{ number_format($r->cost, 3) }}</span></td>
                        <td class="p-2.5 font-mono text-center font-black {{ $r->profit >= 0 ? 'text-emerald-700' : 'text-rose-700' }}"><span class="bidi-ltr">{{ number_format($r->profit, 3) }}</span></td>
                        <td class="p-2.5 font-mono text-center font-bold"><span class="bidi-ltr">{{ number_format($r->margin, 1) }}%</span></td>
                        <td class="p-2.5 text-center no-print">
                            <a href="{{ route('erp.invoices.print', $r->id) }}" class="px-2 py-0.5 bg-gray-100 hover:bg-[#1F2E4A] hover:text-white rounded text-[10px] font-bold">A4</a>
                            <button type="button" onclick="openJournalEntryModal('invoice', {{ $r->id }}, '{{ $r->invoice_no }}')" class="px-2 py-0.5 bg-emerald-50 text-emerald-800 hover:bg-emerald-700 hover:text-white rounded text-[10px] font-bold">{{ t('عرض القيد') }}</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="p-6 text-center text-gray-400">{{ t('لا توجد فواتير مبيعات خلال هذه الفترة.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
