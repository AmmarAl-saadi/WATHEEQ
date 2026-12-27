@extends('layouts.app')

@section('title', t('كشف حساب عميل مفصل | وثيق ERP'))

@section('content')
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('كشف حساب العميل والذمم المدينة'),
        'subtitle' => $selectedContact ? ($selectedContact->name . (!empty($selectedContact->code) ? (' (' . $selectedContact->code . ')') : '')) : null,
        'dateFrom' => $from ?? date('Y-01-01'),
        'dateTo' => $to ?? date('Y-m-d'),
    ])

    <!-- Top Ribbon -->
    <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
        <div class="flex items-center gap-2">
            <span class="text-sm font-black text-gray-800">{{ t('كشف حساب عميل (Account Statement)') }}</span>
            <span class="bg-[#1F2E4A] text-white text-[11px] px-2 py-0.5 rounded font-black">{{ t('وثيق التقارير') }}</span>
        </div>
        <div class="flex items-center gap-1.5 flex-wrap">
            <button type="button" onclick="window.print()" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                {{ t('طباعة الكشف (A4)') }}
            </button>
            <a href="{{ route('erp.reports') }}" class="px-3.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                {{ t('شجرة التقارير') }}
            </a>
        </div>
    </div>

    <!-- Filter & Options Matrix -->
    <form method="GET" action="{{ route('erp.reports.customer_statement') }}" class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3 no-print">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="min-w-0">
                <label class="block text-gray-600 font-bold mb-1">{{ t('العميل / الحساب:') }}</label>
                <select name="contact_id" class="w-full border rounded px-2 py-1 font-bold bg-slate-50">
                    <option value="">{{ t('-- اختر عميل أو حساب --') }}</option>
                    @foreach($contacts as $c)
                        <option value="{{ $c->id }}" {{ ($selectedContact && (int) $selectedContact->id === (int) $c->id) ? 'selected' : '' }}>
                            {{ $c->name }} ({{ $c->phone ?: t('لا يوجد هاتف') }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label class="block text-gray-600 font-bold mb-1">{{ t('من تاريخ:') }}</label>
                <input type="date" name="from" value="{{ $from ?? date('Y-01-01') }}" class="w-full border rounded px-2.5 py-1">
            </div>
            <div class="min-w-0">
                <label class="block text-gray-600 font-bold mb-1">{{ t('إلى تاريخ:') }}</label>
                <input type="date" name="to" value="{{ $to ?? date('Y-m-d') }}" class="w-full border rounded px-2.5 py-1">
            </div>
            <div class="min-w-0">
                <label class="block text-gray-600 font-bold mb-1">{{ t('العملة:') }}</label>
                <input type="text" readonly value="{{ $tenant->currency ?? 'JOD' }}" class="w-full border rounded px-2 py-1 font-bold bg-gray-50 font-mono">
            </div>
        </div>

        <div class="pt-3 border-t border-gray-100">
            <span class="block font-bold text-gray-700 mb-2">{{ t('خيارات العرض والاحتساب المتقدمة:') }}</span>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-[11px]">
                <label class="flex items-center gap-1.5 cursor-pointer">
                    <input type="checkbox" name="include_opening" value="1" {{ ($includeOpening ?? true) ? 'checked' : '' }} class="w-3.5 h-3.5 text-[#1F2E4A] rounded">
                    <span>{{ t('احتساب الرصيد المدور') }}</span>
                </label>
                <label class="flex items-center gap-1.5 cursor-pointer">
                    <input type="checkbox" name="show_invoices" value="1" {{ ($showInvoices ?? true) ? 'checked' : '' }} class="w-3.5 h-3.5 text-[#1F2E4A] rounded">
                    <span>{{ t('إظهار تفاصيل الفواتير') }}</span>
                </label>
                <label class="flex items-center gap-1.5 cursor-pointer">
                    <input type="checkbox" name="show_vouchers" value="1" {{ ($showVouchers ?? true) ? 'checked' : '' }} class="w-3.5 h-3.5 text-[#1F2E4A] rounded">
                    <span>{{ t('إظهار تفاصيل السندات') }}</span>
                </label>
            </div>
            <div class="flex flex-wrap justify-end gap-2 mt-3">
                @if($selectedContact)
                    <a href="{{ route('erp.contacts.statement', $selectedContact->id) }}" class="px-4 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded border transition">
                        {{ t('النسخة الرسمية الكاملة') }}
                    </a>
                @endif
                <button type="submit" class="px-6 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded shadow-sm transition">
                    {{ t('تطبيق الكشف') }}
                </button>
            </div>
        </div>
    </form>

    <!-- Printable Statement Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-4">
        <div class="border-b pb-3 flex flex-wrap justify-between items-center gap-3">
            <div>
                <h3 class="font-black text-sm text-[#1F2E4A]">
                    {{ t('كشف حساب العميل والذمم المدينة') }}
                    @if($selectedContact)
                        — {{ $selectedContact->name }} ({{ $selectedContact->code }})
                    @endif
                </h3>
                <span class="text-slate-600">{{ t('الفترة من') }} <span class="font-mono bidi-ltr">{{ $from ?? date('Y-01-01') }}</span> {{ t('إلى') }} <span class="font-mono bidi-ltr">{{ $to ?? date('Y-m-d') }}</span></span>
            </div>
            <div class="text-end font-mono">
                <span class="text-xs text-slate-600 block">{{ t('الرصيد القائم:') }}</span>
                <span class="text-base font-black bidi-ltr {{ ($statement['closing_balance'] ?? 0) > 0 ? 'text-rose-700' : 'text-[#1F2E4A]' }}">
                    {{ number_format((float) ($statement['closing_balance'] ?? 0), 3) }} {{ $tenant->currency ?? 'JOD' }}
                </span>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse border border-gray-200 text-start text-xs min-w-[720px]">
                <thead>
                    <tr class="bg-[#1F2E4A] text-white">
                        <th class="p-2 border border-gray-300">{{ t('التاريخ') }}</th>
                        <th class="p-2 border border-gray-300">{{ t('نوع الحركة والسند') }}</th>
                        <th class="p-2 border border-gray-300">{{ t('الرقم المرجعي') }}</th>
                        <th class="p-2 border border-gray-300">{{ t('البيان والتفاصيل') }}</th>
                        <th class="p-2 border border-gray-300 text-end">{{ t('مدين (+)') }}</th>
                        <th class="p-2 border border-gray-300 text-end">{{ t('دائن (-)') }}</th>
                        <th class="p-2 border border-gray-300 text-end">{{ t('الرصيد التراكمي') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 font-mono">
                    <tr class="bg-gray-50/80 font-bold">
                        <td class="p-2 border font-sans" colspan="4">{{ t('الرصيد المدور الافتتاحي') }}</td>
                        <td class="p-2 border text-end">0.000</td>
                        <td class="p-2 border text-end">0.000</td>
                        <td class="p-2 border text-end text-[#1F2E4A]">{{ number_format((float) ($statement['opening_balance'] ?? 0), 3) }}</td>
                    </tr>
                    @forelse($statement['rows'] ?? [] as $row)
                        <tr class="hover:bg-gray-50/80 transition">
                            <td class="p-2 border font-mono"><span class="bidi-ltr">{{ $row->date }}</span></td>
                            <td class="p-2 border font-sans font-bold">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $row->badge }}">{{ $row->label }}</span>
                            </td>
                            <td class="p-2 border font-bold text-[#1F2E4A]"><span class="bidi-ltr">{{ $row->ref }}</span></td>
                            <td class="p-2 border font-sans">{{ $row->description }}</td>
                            <td class="p-2 border text-end {{ $row->debit > 0 ? 'text-rose-700 font-bold' : 'text-slate-400' }}"><span class="bidi-ltr">{{ number_format((float) $row->debit, 3) }}</span></td>
                            <td class="p-2 border text-end {{ $row->credit > 0 ? 'text-emerald-700 font-bold' : 'text-slate-400' }}"><span class="bidi-ltr">{{ number_format((float) $row->credit, 3) }}</span></td>
                            <td class="p-2 border text-end font-bold text-[#1F2E4A]"><span class="bidi-ltr">{{ number_format((float) $row->running_balance, 3) }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 text-center text-gray-400 font-sans">
                                {{ $selectedContact ? t('لا توجد حركات مسجلة لهذا الحساب خلال الفترة المحددة.') : t('اختر عميلاً أو مورداً من الأعلى لعرض كشف الحساب الحقيقي.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="bg-gray-100 font-bold text-gray-900">
                        <td colspan="4" class="p-2 border text-end font-sans">{{ t('مجموع الحركات والرصيد النهائي:') }}</td>
                        <td class="p-2 border text-end font-mono text-rose-700">{{ number_format((float) ($statement['total_debit'] ?? 0), 3) }}</td>
                        <td class="p-2 border text-end font-mono text-emerald-700">{{ number_format((float) ($statement['total_credit'] ?? 0), 3) }}</td>
                        <td class="p-2 border text-end font-mono font-black text-[#1F2E4A]">{{ number_format((float) ($statement['closing_balance'] ?? 0), 3) }} {{ $tenant->currency ?? 'JOD' }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
