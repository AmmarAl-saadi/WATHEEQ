@extends('layouts.app')

@section('title', t('ميزان المراجعة الشامل (6 أعمدة) | وثيق ERP'))

@section('content')
@php $currency = $tenant->currency ?? 'JOD'; @endphp
<div class="space-y-5 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('ميزان المراجعة الشامل (6 أعمدة)'),
        'dateFrom' => $from ?? null,
        'dateTo' => $to ?? null,
    ])
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.reports') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('التقارير المالية') }}</a>
                <span class="text-xs text-gray-400">/</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('ميزان 6 أعمدة') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('ميزان المراجعة الشامل (6 أعمدة: افتتاحي + حركات + ختامي)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('المعيار المعتمد للمدققين القانونيين والجهات الرقابية — مستخرج مباشرة من القيود المرحّلة') }}</p>
        </div>
        <form method="GET" class="flex items-end gap-2 flex-wrap">
            <div>
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('من') }}</label>
                <input type="date" name="from" value="{{ $from }}" class="p-2 border rounded-lg text-xs">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('إلى') }}</label>
                <input type="date" name="to" value="{{ $to }}" class="p-2 border rounded-lg text-xs">
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('تحديث') }}</button>
            <a href="{{ route('erp.reports.export_csv', ['statement' => 'trial', 'from' => $from, 'to' => $to]) }}" class="px-4 py-2 bg-teal-700 text-white font-bold rounded-lg">{{ t('تصدير Excel (CSV)') }}</a>
            <button type="button" onclick="window.print()" class="px-4 py-2 bg-emerald-600 text-white font-bold rounded-lg">{{ t('طباعة') }}</button>
        </form>
    </div>

    <div class="bg-white rounded-2xl border shadow-sm overflow-x-auto">
        <table class="w-full text-start text-xs border-collapse">
            <thead class="bg-[#1F2E4A] text-white font-bold">
                <tr>
                    <th rowspan="2" class="p-2 border border-white/15">{{ t('الكود') }}</th>
                    <th rowspan="2" class="p-2 border border-white/15">{{ t('اسم الحساب') }}</th>
                    <th colspan="2" class="p-2 border border-white/15 text-center bg-[#2A3D5E]">{{ t('الأرصدة الافتتاحية') }}</th>
                    <th colspan="2" class="p-2 border border-white/15 text-center bg-[#18243A]">{{ t('حركات الفترة') }}</th>
                    <th colspan="2" class="p-2 border border-white/15 text-center bg-emerald-900">{{ t('الأرصدة الختامية') }}</th>
                </tr>
                <tr class="text-[11px]">
                    <th class="p-1.5 border border-white/15 text-center">{{ t('مدين') }}</th>
                    <th class="p-1.5 border border-white/15 text-center">{{ t('دائن') }}</th>
                    <th class="p-1.5 border border-white/15 text-center">{{ t('مدين') }}</th>
                    <th class="p-1.5 border border-white/15 text-center">{{ t('دائن') }}</th>
                    <th class="p-1.5 border border-white/15 text-center">{{ t('مدين') }}</th>
                    <th class="p-1.5 border border-white/15 text-center">{{ t('دائن') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($rows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="p-2 font-mono font-bold text-[#1F2E4A] border">
                            <a href="{{ route('erp.reports.account_statement', $r->id) }}" class="hover:underline">{{ $r->code }}</a>
                        </td>
                        <td class="p-2 font-bold text-gray-800 border">
                            <a href="{{ route('erp.reports.account_statement', $r->id) }}" class="hover:underline">{{ $r->name }}</a>
                        </td>
                        <td class="p-2 font-mono text-center border">{{ number_format($r->op_d, 3) }}</td>
                        <td class="p-2 font-mono text-center border">{{ number_format($r->op_c, 3) }}</td>
                        <td class="p-2 font-mono text-center border font-bold">{{ number_format($r->mv_d, 3) }}</td>
                        <td class="p-2 font-mono text-center border font-bold">{{ number_format($r->mv_c, 3) }}</td>
                        <td class="p-2 font-mono text-center border font-black text-emerald-800">{{ number_format($r->cl_d, 3) }}</td>
                        <td class="p-2 font-mono text-center border font-black text-rose-800">{{ number_format($r->cl_c, 3) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="p-6 text-center text-gray-400">{{ t('لا توجد حركة مرحّلة في هذه الفترة.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot class="bg-[#1F2E4A] text-white font-black print-avoid-break">
                <tr>
                    <td colspan="2" class="p-2.5 text-start">{{ t('المجاميع الكلية') }} ({{ $balanced ? t('متوازن') : t('غير متوازن') }})</td>
                    <td class="p-2.5 font-mono text-center"><span class="bidi-ltr">{{ number_format($totals['op_d'], 3) }}</span></td>
                    <td class="p-2.5 font-mono text-center"><span class="bidi-ltr">{{ number_format($totals['op_c'], 3) }}</span></td>
                    <td class="p-2.5 font-mono text-center"><span class="bidi-ltr">{{ number_format($totals['mv_d'], 3) }}</span></td>
                    <td class="p-2.5 font-mono text-center"><span class="bidi-ltr">{{ number_format($totals['mv_c'], 3) }}</span></td>
                    <td class="p-2.5 font-mono text-center text-emerald-300"><span class="bidi-ltr">{{ number_format($totals['cl_d'], 3) }}</span></td>
                    <td class="p-2.5 font-mono text-center text-emerald-300"><span class="bidi-ltr">{{ number_format($totals['cl_c'], 3) }}</span></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection
