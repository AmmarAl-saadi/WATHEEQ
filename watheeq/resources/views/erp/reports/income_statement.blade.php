@extends('layouts.app')

@section('title', 'قائمة الدخل | وثيق ERP')

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('قائمة الدخل (الأرباح والخسائر)'),
        'dateFrom' => $from ?? null,
        'dateTo' => $to ?? null,
    ])
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.reports') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('التقارير المالية') }}</a>
                <span class="text-xs text-gray-400">/</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('قائمة الدخل') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('قائمة الدخل (Income Statement)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('الإيرادات والمصروفات من القيود المرحّلة خلال الفترة المحددة، وصافي الربح قبل إقفال السنة.') }}</p>
        </div>
        <form method="GET" class="flex flex-wrap items-end gap-2 w-full md:w-auto">
            <div class="min-w-0">
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('من') }}</label>
                <input type="date" name="from" value="{{ $from }}" class="text-xs p-2 border rounded-lg">
            </div>
            <div class="min-w-0">
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('إلى') }}</label>
                <input type="date" name="to" value="{{ $to }}" class="text-xs p-2 border rounded-lg">
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">{{ t('تحديث') }}</button>
            <a href="{{ route('erp.reports.export_csv', ['statement' => 'income', 'from' => $from, 'to' => $to]) }}" class="px-4 py-2 bg-teal-700 hover:bg-teal-800 text-white text-xs font-bold rounded-lg">{{ t('تصدير Excel (CSV)') }}</a>
            <button type="button" onclick="window.print()" class="px-4 py-2 bg-emerald-600 text-white text-xs font-bold rounded-lg">{{ t('طباعة') }}</button>
        </form>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-[#35573E] text-white px-4 py-3 font-black text-sm">{{ t('الإيرادات') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <tbody class="divide-y divide-gray-100">
                        @forelse($statement['revenue'] as $line)
                        <tr>
                            <td class="py-2.5 px-4 text-gray-500 font-mono w-20">{{ $line['code'] }}</td>
                            <td class="py-2.5 px-4">{{ $line['name'] }}</td>
                            <td class="py-2.5 px-4 text-end font-bold">{{ number_format($line['amount'], 3) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="py-6 text-center text-gray-400">{{ t('لا توجد إيرادات في الفترة.') }}</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-50 font-black">
                        <tr>
                            <td colspan="2" class="py-3 px-4">{{ t('إجمالي الإيرادات') }}</td>
                            <td class="py-3 px-4 text-end">{{ number_format($statement['totals']['revenue'], 3) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-[#343A40] text-white px-4 py-3 font-black text-sm">{{ t('المصروفات') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <tbody class="divide-y divide-gray-100">
                        @forelse($statement['expenses'] as $line)
                        <tr>
                            <td class="py-2.5 px-4 text-gray-500 font-mono w-20">{{ $line['code'] }}</td>
                            <td class="py-2.5 px-4">{{ $line['name'] }}</td>
                            <td class="py-2.5 px-4 text-end font-bold">{{ number_format($line['amount'], 3) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="py-6 text-center text-gray-400">{{ t('لا توجد مصروفات في الفترة.') }}</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-50 font-black">
                        <tr>
                            <td colspan="2" class="py-3 px-4">{{ t('إجمالي المصروفات') }}</td>
                            <td class="py-3 px-4 text-end">{{ number_format($statement['totals']['expenses'], 3) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-wrap justify-between items-center gap-2 print-totals print-avoid-break">
        <span class="text-sm font-black text-[#1F2E4A]">{{ t('صافي الربح / (الخسارة) عن الفترة') }} <span class="font-mono bidi-ltr">{{ $from }} &rarr; {{ $to }}</span></span>
        <span class="text-lg font-black font-mono bidi-ltr {{ $statement['totals']['net'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">
            {{ number_format($statement['totals']['net'], 3) }} {{ $tenant->currency ?? 'JOD' }}
        </span>
    </div>
</div>
@endsection
