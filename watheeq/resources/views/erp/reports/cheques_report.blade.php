@extends('layouts.app')

@section('title', t('كشف حركات الشيكات الواردة والصادرة | وثيق ERP'))

@section('content')
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('كشف حركات الشيكات الواردة والصادرة'),
        'dateFrom' => $filterFrom ?? null,
        'dateTo' => $filterTo ?? null,
    ])

    <!-- Top Ribbon (Hesabate Reports Frame 5_12i) -->
    <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
        <div class="flex items-center gap-2">
            <span class="text-sm font-black text-gray-800">{{ t('كشف حركات الشيكات (Cheque Portfolio Report)') }}</span>
            <span class="bg-[#1F2E4A] text-white text-[11px] px-2 py-0.5 rounded font-black">{{ t('البنوك والشيكات') }}</span>
        </div>
        <div class="flex items-center gap-1.5 flex-wrap">
            <button type="button" onclick="window.print()" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                {{ t('طباعة الكشف (A4)') }}
            </button>
            <a href="{{ route('erp.cheques') }}" class="px-3.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                {{ t('محفظة الشيكات') }}
            </a>
        </div>
    </div>

    <!-- Filter Matrix -->
    <form method="GET" action="{{ route('erp.reports.cheques') }}" class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3 no-print">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="min-w-0">
                <label class="block text-gray-600 font-bold mb-1">{{ t('نوع الشيك:') }}</label>
                <select name="type" class="w-full border rounded px-2 py-1 font-bold bg-slate-50">
                    <option value="all" {{ ($filterType ?? 'all') === 'all' ? 'selected' : '' }}>{{ t('كافة الشيكات (واردة وصادرة)') }}</option>
                    <option value="received" {{ in_array(($filterType ?? ''), ['received', 'inbound'], true) ? 'selected' : '' }}>{{ t('شيكات واردة (قبض)') }}</option>
                    <option value="issued" {{ in_array(($filterType ?? ''), ['issued', 'outbound'], true) ? 'selected' : '' }}>{{ t('شيكات صادرة (دفع)') }}</option>
                </select>
            </div>
            <div class="min-w-0">
                <label class="block text-gray-600 font-bold mb-1">{{ t('حالة الشيك في البنك:') }}</label>
                <select name="status" class="w-full border rounded px-2 py-1 font-bold">
                    <option value="all" {{ ($filterStatus ?? 'all') === 'all' ? 'selected' : '' }}>{{ t('الكل') }}</option>
                    <option value="portfolio" {{ ($filterStatus ?? '') === 'portfolio' ? 'selected' : '' }}>{{ t('في المحفظة / برسم التحصيل') }}</option>
                    <option value="under_collection" {{ ($filterStatus ?? '') === 'under_collection' ? 'selected' : '' }}>{{ t('برسم التحصيل') }}</option>
                    <option value="deposited" {{ ($filterStatus ?? '') === 'deposited' ? 'selected' : '' }}>{{ t('مودع بالبنك') }}</option>
                    <option value="cleared" {{ ($filterStatus ?? '') === 'cleared' ? 'selected' : '' }}>{{ t('محصل ومودع في الحساب') }}</option>
                    <option value="bounced" {{ ($filterStatus ?? '') === 'bounced' ? 'selected' : '' }}>{{ t('مرجع / مرفوض') }}</option>
                    <option value="endorsed" {{ ($filterStatus ?? '') === 'endorsed' ? 'selected' : '' }}>{{ t('مجير لطرف ثالث') }}</option>
                </select>
            </div>
            <div class="min-w-0">
                <label class="block text-gray-600 font-bold mb-1">{{ t('البنك المسحوب عليه:') }}</label>
                <input type="text" name="q" value="{{ $filterQ ?? '' }}" placeholder="{{ t('البنك العربي، بنك الإسكان...') }}" class="w-full border rounded px-2.5 py-1">
            </div>
            <div class="min-w-0">
                <label class="block text-gray-600 font-bold mb-1">{{ t('تاريخ الاستحقاق:') }}</label>
                <div class="flex flex-wrap sm:flex-nowrap gap-1">
                    <input type="date" name="from" value="{{ $filterFrom ?? '' }}" class="w-full sm:w-1/2 border rounded px-1.5 py-1">
                    <input type="date" name="to" value="{{ $filterTo ?? '' }}" class="w-full sm:w-1/2 border rounded px-1.5 py-1">
                </div>
            </div>
        </div>

        <div class="pt-2 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <label class="flex items-center gap-1.5 cursor-pointer font-bold text-gray-700">
                <input type="checkbox" name="include_total" value="1" {{ ($includeTotal ?? true) ? 'checked' : '' }} class="w-4 h-4 text-[#1F2E4A] rounded">
                <span>{{ t('احتساب الرصيد الإجمالي للشيكات القائمة') }}</span>
            </label>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.reports.cheques') }}" class="px-4 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded border transition">
                    {{ t('إعادة ضبط') }}
                </a>
                <button type="submit" class="px-6 py-1.5 bg-[#1F2E4A] text-white font-bold rounded shadow-sm hover:bg-[#343A40] transition">
                    {{ t('تطبيق الفلتر') }}
                </button>
            </div>
        </div>
    </form>

    <!-- Cheques Grid Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3 overflow-x-auto">
        <table class="w-full border-collapse border border-gray-200 text-start text-xs min-w-[700px]">
            <thead>
                <tr class="bg-[#1F2E4A] text-white">
                    <th class="p-2 border">{{ t('رقم الشيك') }}</th>
                    <th class="p-2 border">{{ t('النوع') }}</th>
                    <th class="p-2 border">{{ t('تاريخ الاستحقاق') }}</th>
                    <th class="p-2 border">{{ t('البنك') }}</th>
                    <th class="p-2 border">{{ t('الساحب / المستفيد') }}</th>
                    <th class="p-2 border text-end">{{ t('المبلغ') }}</th>
                    <th class="p-2 border">{{ t('العملة') }}</th>
                    <th class="p-2 border">{{ t('الحالة') }}</th>
                    <th class="p-2 border">{{ t('ملاحظات') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 font-mono">
                @php
                    $statusStyles = [
                        'under_collection' => ['bg-amber-100 text-amber-800', t('برسم التحصيل')],
                        'pending' => ['bg-amber-100 text-amber-800', t('برسم التحصيل')],
                        'received' => ['bg-amber-100 text-amber-800', t('برسم التحصيل')],
                        'deposited' => ['bg-blue-100 text-blue-800', t('مودع بالبنك')],
                        'cleared' => ['bg-emerald-100 text-emerald-800', t('محصل / مسدد')],
                        'bounced' => ['bg-rose-100 text-rose-800', t('مرتجع')],
                        'endorsed' => ['bg-purple-100 text-purple-800', t('مجير لطرف ثالث')],
                    ];
                @endphp
                @forelse($cheques as $chk)
                    @php
                        [$badgeClass, $statusLabel] = $statusStyles[$chk->status] ?? ['bg-gray-100 text-gray-800', $chk->status];
                    @endphp
                    <tr class="hover:bg-gray-50 transition">
                        <td class="p-2 border font-bold"><span class="bidi-ltr">{{ $chk->cheque_no }}</span></td>
                        <td class="p-2 border font-sans">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $chk->type === 'received' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                {{ $chk->type === 'received' ? t('شيك وارد') : t('شيك صادر') }}
                            </span>
                        </td>
                        <td class="p-2 border font-mono"><span class="bidi-ltr">{{ $chk->due_date ?: '—' }}</span></td>
                        <td class="p-2 border font-sans">{{ $chk->bank_name ?: '—' }}</td>
                        <td class="p-2 border font-sans font-bold">{{ $chk->party }}</td>
                        <td class="p-2 border font-bold text-[#1F2E4A] text-end"><span class="bidi-ltr">{{ number_format((float) $chk->amount, 3) }}</span></td>
                        <td class="p-2 border font-sans">{{ $chk->currency }}</td>
                        <td class="p-2 border font-sans">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $badgeClass }}">{{ $statusLabel }}</span>
                        </td>
                        <td class="p-2 border font-sans text-gray-600">{{ $chk->notes }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="p-6 text-center text-gray-400 font-sans">{{ t('لا توجد شيكات مسجلة مطابقة للبحث') }}</td>
                    </tr>
                @endforelse
            </tbody>
            @if(($includeTotal ?? true) && $cheques->isNotEmpty())
                <tfoot>
                    <tr class="bg-gray-100 font-bold text-gray-900">
                        <td colspan="5" class="p-2 border font-sans text-end">{{ t('الإجمالي:') }}</td>
                        <td class="p-2 border font-mono font-black text-[#1F2E4A] text-end">{{ number_format((float) ($totalAmount ?? 0), 3) }}</td>
                        <td colspan="3" class="p-2 border font-sans">{{ $tenant->currency ?? 'JOD' }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>
@endsection
