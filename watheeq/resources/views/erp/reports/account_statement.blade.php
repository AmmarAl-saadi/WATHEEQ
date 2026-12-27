@extends('layouts.app')

@section('title', 'كشف حساب الأستاذ العام تفصيلي | ' . ($account->name ?? ''))

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('كشف حساب أستاذ عام تفصيلي'),
        'subtitle' => '[' . ($account->code ?? '') . '] ' . ($account->name ?? ''),
        'dateFrom' => $startDate ?? null,
        'dateTo' => $endDate ?? null,
    ])
    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.reports') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('التقارير المالية والميزان') }}</a>
                <span class="text-xs text-gray-400">/</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('كشف حساب أستاذ عام تفصيلي') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('كشف حساب: [') }}{{ $account->code }}] {{ $account->name }}</h1>
            <p class="text-xs text-gray-500">{{ t('نوع الحساب:') }} <span class="font-bold text-gray-700">{{ strtoupper($account->type) }}</span> {{ t('| العملة:') }} <span class="font-bold text-gray-700">{{ $account->currency ?? ($tenant->currency ?? 'JOD') }}</span></p>
        </div>
        <div class="flex gap-2 flex-wrap items-center">
            <button onclick="window.print()" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('طباعة كشف الحساب (A4)') }}
            </button>
            <a href="{{ route('erp.reports') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold transition">
                {{ t('العودة لميزان المراجعة') }}
            </a>
        </div>
    </div>

    <!-- Date Range Filter -->
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm no-print">
        <form method="GET" action="{{ route('erp.reports.account_statement', $account->id) }}" class="flex flex-wrap items-end gap-3 text-xs font-bold">
            <div>
                <label class="block text-gray-600 mb-1">{{ t('من تاريخ:') }}</label>
                <input type="date" name="start_date" value="{{ $startDate }}" class="p-2 border rounded-lg focus:ring-2 focus:ring-[#1F2E4A]">
            </div>
            <div>
                <label class="block text-gray-600 mb-1">{{ t('إلى تاريخ:') }}</label>
                <input type="date" name="end_date" value="{{ $endDate }}" class="p-2 border rounded-lg focus:ring-2 focus:ring-[#1F2E4A]">
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white rounded-lg hover:bg-opacity-90 transition">
                {{ t('تصفية') }}
            </button>
        </form>
    </div>

    <!-- Summary Balance Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500">{{ t('مجموع الحركات المدينة (Debits)') }}</span>
            <h3 class="text-xl font-black text-emerald-700 mt-1">{{ number_format($totalDebits, 3) }} <span class="text-xs">{{ $tenant->currency ?? 'JOD' }}</span></h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500">{{ t('مجموع الحركات الدائنة (Credits)') }}</span>
            <h3 class="text-xl font-black text-rose-600 mt-1">{{ number_format($totalCredits, 3) }} <span class="text-xs">{{ $tenant->currency ?? 'JOD' }}</span></h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500">{{ t('الرصيد الدفتري الحالي') }}</span>
            <h3 class="text-xl font-black text-[#1F2E4A] mt-1">{{ number_format($account->balance, 3) }} <span class="text-xs">{{ $tenant->currency ?? 'JOD' }}</span></h3>
        </div>
    </div>

    <!-- Detailed Ledger Lines Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-200 flex justify-between items-center bg-[#F8F9FA]">
            <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('الحركات المحاسبية المسجلة بسندات القيد (') }}{{ $lines->count() }} {{ t('حركة)') }}</h2>
            <span class="text-xs text-gray-500">{{ t('محققة وفق شروط القيد المزدوج الإلزامي') }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-[#CED4DA]/30 text-gray-700 border-b font-bold">
                    <tr>
                        <th class="p-3">{{ t('التاريخ') }}</th>
                        <th class="p-3">{{ t('رقم السند') }}</th>
                        <th class="p-3">{{ t('البيان والشرح') }}</th>
                        <th class="p-3 text-end">{{ t('مدين (Debit)') }}</th>
                        <th class="p-3 text-end">{{ t('دائن (Credit)') }}</th>
                        <th class="p-3 text-end">{{ t('الرصيد التراكمي') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @php $running = 0; @endphp
                    @forelse($lines as $line)
                        @php
                            if (in_array(strtolower($account->type), ['asset', 'expense'])) {
                                $running += ($line->debit - $line->credit);
                            } else {
                                $running += ($line->credit - $line->debit);
                            }
                        @endphp
                        <tr class="hover:bg-gray-50 transition">
                            <td class="p-3 text-slate-600 whitespace-nowrap"><span class="font-mono bidi-ltr">{{ $line->date }}</span></td>
                            <td class="p-3 font-mono font-bold text-[#1F2E4A] whitespace-nowrap"><span class="bidi-ltr">{{ $line->entry_no }}</span></td>
                            <td class="p-3 text-gray-800">
                                <div class="font-medium">{{ $line->line_description ?: $line->entry_narration }}</div>
                                @if($line->line_description && $line->entry_narration && $line->line_description !== $line->entry_narration)
                                    <div class="text-[10px] text-slate-500">{{ $line->entry_narration }}</div>
                                @endif
                            </td>
                            <td class="p-3 font-mono font-bold text-end {{ $line->debit > 0 ? 'text-emerald-700' : 'text-slate-400' }}">
                                <span class="bidi-ltr">{{ $line->debit > 0 ? number_format($line->debit, 3) : '-' }}</span>
                            </td>
                            <td class="p-3 font-mono font-bold text-end {{ $line->credit > 0 ? 'text-rose-600' : 'text-slate-400' }}">
                                <span class="bidi-ltr">{{ $line->credit > 0 ? number_format($line->credit, 3) : '-' }}</span>
                            </td>
                            <td class="p-3 font-mono font-black text-end text-gray-900">
                                <span class="bidi-ltr">{{ number_format($running, 3) }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-8 text-center text-slate-500 font-bold">
                                {{ t('لا توجد قيود محاسبية مسجلة لهذا الحساب خلال الفترة المحددة.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-[#F8F9FA] font-bold border-t text-gray-900 print-avoid-break">
                    <tr>
                        <td colspan="3" class="p-3 text-start">{{ t('المجموع الكلي للحركات:') }}</td>
                        <td class="p-3 text-end font-mono text-emerald-700"><span class="bidi-ltr">{{ number_format($totalDebits, 3) }}</span></td>
                        <td class="p-3 text-end font-mono text-rose-600"><span class="bidi-ltr">{{ number_format($totalCredits, 3) }}</span></td>
                        <td class="p-3 text-end font-mono text-[#1F2E4A]"><span class="bidi-ltr">{{ number_format($running, 3) }}</span></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
