@extends('layouts.app')

@section('title', t('تقرير مراكز التكلفة والأرباح | وثيق ERP'))

@section('content')
@php $currency = $tenant->currency ?? 'JOD'; @endphp
<div class="space-y-5 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('تقرير حركات وأرباح مراكز التكلفة'),
        'dateFrom' => $from ?? null,
        'dateTo' => $to ?? null,
    ])
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.reports') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('التقارير المالية') }}</a>
                <span class="text-xs text-gray-400">/</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-indigo-50 text-indigo-800">{{ t('مراكز التكلفة') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('تقرير حركات وأرباح مراكز التكلفة (Cost Centers P&L)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('تحليل الإيرادات والمصروفات وصافي الأداء لكل فرع أو مشروع أو قسم إداري') }}</p>
        </div>
        <form method="GET" class="flex items-end gap-2 flex-wrap">
            <div>
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('مركز التكلفة') }}</label>
                <select name="cost_center_id" class="p-2 border rounded-lg text-xs font-bold">
                    <option value="">{{ t('جميع مراكز التكلفة') }}</option>
                    @foreach($costCenters as $cc)
                        <option value="{{ $cc->id }}" {{ $selectedCc == $cc->id ? 'selected' : '' }}>{{ $cc->code }} — {{ $cc->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('من') }}</label>
                <input type="date" name="from" value="{{ $from }}" class="p-2 border rounded-lg text-xs">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('إلى') }}</label>
                <input type="date" name="to" value="{{ $to }}" class="p-2 border rounded-lg text-xs">
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('تحديث') }}</button>
            <button type="button" onclick="window.print()" class="px-4 py-2 bg-emerald-600 text-white font-bold rounded-lg">{{ t('طباعة') }}</button>
        </form>
    </div>

    <div class="bg-white rounded-2xl border shadow-sm overflow-x-auto">
        <table class="w-full text-start text-xs border-collapse">
            <thead class="bg-[#1F2E4A] text-white font-bold">
                <tr>
                    <th class="p-2.5">{{ t('الكود') }}</th>
                    <th class="p-2.5">{{ t('اسم مركز التكلفة') }}</th>
                    <th class="p-2.5 text-center">{{ t('عدد الحركات') }}</th>
                    <th class="p-2.5 text-center">{{ t('الإيرادات') }}</th>
                    <th class="p-2.5 text-center">{{ t('المصروفات') }}</th>
                    <th class="p-2.5 text-center">{{ t('صافي الأداء') }} ({{ $currency }})</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($summary as $row)
                    <tr class="hover:bg-gray-50">
                        <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $row->code }}</td>
                        <td class="p-2.5 font-bold text-gray-800">{{ $row->name }}</td>
                        <td class="p-2.5 font-mono text-center">{{ $row->line_count }}</td>
                        <td class="p-2.5 font-mono text-center text-emerald-700 font-bold">{{ number_format($row->revenue, 3) }}</td>
                        <td class="p-2.5 font-mono text-center text-rose-700 font-bold">{{ number_format($row->expenses, 3) }}</td>
                        <td class="p-2.5 font-mono text-center font-black {{ $row->net >= 0 ? 'text-emerald-800' : 'text-rose-800' }}"><span class="bidi-ltr">{{ number_format($row->net, 3) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-6 text-center text-gray-400">{{ t('لا توجد مراكز تكلفة معرفة حالياً.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-2xl border shadow-sm p-4 space-y-3 overflow-x-auto">
        <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('تفصيل الحركات المحاسبية على مراكز التكلفة') }}</h2>
        <table class="w-full text-start text-xs border-collapse">
            <thead class="bg-gray-100 text-gray-700 font-bold">
                <tr>
                    <th class="p-2">{{ t('القيد') }}</th>
                    <th class="p-2">{{ t('التاريخ') }}</th>
                    <th class="p-2">{{ t('مركز التكلفة') }}</th>
                    <th class="p-2">{{ t('الحساب') }}</th>
                    <th class="p-2 text-center">{{ t('مدين') }}</th>
                    <th class="p-2 text-center">{{ t('دائن') }}</th>
                    <th class="p-2">{{ t('البيان') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($detailLines as $dl)
                    <tr>
                        <td class="p-2 font-mono font-bold text-[#1F2E4A]">{{ $dl->entry_no }}</td>
                        <td class="p-2 font-mono text-slate-600"><span class="bidi-ltr">{{ $dl->date }}</span></td>
                        <td class="p-2 font-bold">{{ $dl->cc_code }} — {{ $dl->cc_name }}</td>
                        <td class="p-2">{{ $dl->acc_code }} — {{ $dl->acc_name }}</td>
                        <td class="p-2 font-mono text-center text-emerald-700">{{ number_format((float) $dl->debit, 3) }}</td>
                        <td class="p-2 font-mono text-center text-rose-700">{{ number_format((float) $dl->credit, 3) }}</td>
                        <td class="p-2 text-gray-600">{{ $dl->description }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-5 text-center text-gray-400">{{ t('لا توجد سطور قيود مرتبطة بمراكز تكلفة خلال هذه الفترة.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
