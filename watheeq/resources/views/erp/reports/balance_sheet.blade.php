@extends('layouts.app')

@section('title', 'الميزانية العمومية (قائمة المركز المالي) | وثيق ERP')

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('الميزانية العمومية (قائمة المركز المالي)'),
        'asOf' => $asOf ?? null,
    ])
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.reports') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('التقارير المالية') }}</a>
                <span class="text-xs text-gray-400">/</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('المركز المالي') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('قائمة المركز المالي (Statement of Financial Position)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('مستخرجة من القيود المرحّلة حتى تاريخ معين — لا تعتمد على الأرصدة المخزّنة.') }}</p>
        </div>
        <form method="GET" class="flex flex-wrap items-end gap-2 w-full md:w-auto">
            <div class="min-w-0">
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('حتى تاريخ') }}</label>
                <input type="date" name="as_of" value="{{ $asOf }}" class="text-xs p-2 border rounded-lg">
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">{{ t('تحديث') }}</button>
            <a href="{{ route('erp.reports.export_csv', ['statement' => 'balance', 'to' => $asOf]) }}" class="px-4 py-2 bg-teal-700 hover:bg-teal-800 text-white text-xs font-bold rounded-lg">{{ t('تصدير Excel (CSV)') }}</a>
            <button type="button" onclick="window.print()" class="px-4 py-2 bg-emerald-600 text-white text-xs font-bold rounded-lg">{{ t('طباعة') }}</button>
        </form>
    </div>

    <div class="bg-white p-4 rounded-xl border shadow-sm text-xs print-avoid-break">
        <span class="font-bold text-slate-600">{{ t('المنشأة:') }}</span> {{ $tenant->name ?? '—' }}
        <span class="mx-3 text-gray-300">|</span>
        <span class="font-bold text-slate-600">{{ t('العملة:') }}</span> {{ $tenant->currency ?? 'JOD' }}
        <span class="mx-3 text-gray-300">|</span>
        <span class="font-bold text-slate-600">{{ t('كما في:') }}</span> <span class="font-mono bidi-ltr">{{ $asOf }}</span>
        <span class="mx-3 text-gray-300">|</span>
        @if($statement['balanced'])
            <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">{{ t('الميزانية متوازنة') }}</span>
        @else
            <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-bold">{{ t('فرق غير مفسّر:') }} <span class="font-mono bidi-ltr">{{ number_format($statement['totals']['difference'], 3) }}</span></span>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-[#1F2E4A] text-white px-4 py-3 font-black text-sm">{{ t('الأصول') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <tbody class="divide-y divide-gray-100">
                        @forelse($statement['assets'] as $line)
                        <tr>
                            <td class="py-2.5 px-4 text-gray-500 font-mono w-20">{{ $line['code'] }}</td>
                            <td class="py-2.5 px-4">{{ $line['name'] }}</td>
                            <td class="py-2.5 px-4 text-end font-bold">{{ number_format($line['amount'], 3) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="py-6 text-center text-gray-400">{{ t('لا توجد أرصدة أصول.') }}</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-50 font-black">
                        <tr>
                            <td colspan="2" class="py-3 px-4">{{ t('إجمالي الأصول') }}</td>
                            <td class="py-3 px-4 text-end">{{ number_format($statement['totals']['assets'], 3) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="bg-[#343A40] text-white px-4 py-3 font-black text-sm">{{ t('الالتزامات') }}</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-start text-xs">
                        <tbody class="divide-y divide-gray-100">
                            @forelse($statement['liabilities'] as $line)
                            <tr>
                                <td class="py-2.5 px-4 text-gray-500 font-mono w-20">{{ $line['code'] }}</td>
                                <td class="py-2.5 px-4">{{ $line['name'] }}</td>
                                <td class="py-2.5 px-4 text-end font-bold">{{ number_format($line['amount'], 3) }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="3" class="py-6 text-center text-gray-400">{{ t('لا توجد التزامات.') }}</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot class="bg-gray-50 font-black">
                            <tr>
                                <td colspan="2" class="py-3 px-4">{{ t('إجمالي الالتزامات') }}</td>
                                <td class="py-3 px-4 text-end">{{ number_format($statement['totals']['liabilities'], 3) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="bg-[#35573E] text-white px-4 py-3 font-black text-sm">{{ t('حقوق الملكية') }}</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-start text-xs">
                        <tbody class="divide-y divide-gray-100">
                            @forelse($statement['equity'] as $line)
                            <tr>
                                <td class="py-2.5 px-4 text-gray-500 font-mono w-20">{{ $line['code'] }}</td>
                                <td class="py-2.5 px-4">{{ $line['name'] }}</td>
                                <td class="py-2.5 px-4 text-end font-bold">{{ number_format($line['amount'], 3) }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="3" class="py-6 text-center text-gray-400">{{ t('لا توجد حقوق ملكية.') }}</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot class="bg-gray-50 font-black">
                            <tr>
                                <td colspan="2" class="py-3 px-4">{{ t('إجمالي حقوق الملكية') }}</td>
                                <td class="py-3 px-4 text-end">{{ number_format($statement['totals']['equity'], 3) }}</td>
                            </tr>
                            <tr class="bg-[#1F2E4A] text-white">
                                <td colspan="2" class="py-3 px-4">{{ t('إجمالي الالتزامات وحقوق الملكية') }}</td>
                                <td class="py-3 px-4 text-end">{{ number_format($statement['totals']['liabilities_and_equity'], 3) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
