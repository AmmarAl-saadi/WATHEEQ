@extends('layouts.app')

@section('title', 'سند الإعفاءات الضريبية | وثيق ERP')

@section('content')
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.hr.tax_exempt.store') }}" id="taxExemptForm" class="space-y-3">
        @csrf

        <!-- Top Tool Command Ribbon -->
        <div class="bg-white p-2.5 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('حفظ') }}
                </button>
                <button type="button" onclick="window.watheeqPrint ? window.watheeqPrint('printableTaxExemptArea', 'a4') : window.print()" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('طباعة') }}
                </button>
                <a href="{{ route('erp.hr.tax_exempt') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
                <a href="{{ route('erp.hr') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('رجوع للموارد البشرية') }}
                </a>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <span class="px-2.5 py-1 bg-emerald-500 text-white font-bold rounded text-[11px]">
                    {{ t('جديد') }}
                </span>
                <span class="font-bold text-gray-800 text-sm">
                    {{ t('سند الإعفاءات') }}
                </span>
            </div>
        </div>

        <!-- Master Document Header Meta Box -->
        <div class="bg-[#F8F9FA] p-4 rounded-xl border border-gray-200 shadow-sm space-y-3">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
                <div class="md:col-span-3 flex items-center gap-2">
                    <label class="w-24 font-bold text-gray-600 text-start shrink-0">{{ t('رقم السند:') }}</label>
                    <input type="text" name="voucher_no" value="{{ old('voucher_no', $nextNo) }}" readonly class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-gray-800 text-center">
                </div>

                <div class="md:col-span-3 flex items-center gap-2">
                    <label class="w-20 font-bold text-gray-600 text-start shrink-0">{{ t('تاريخه:') }}</label>
                    <input type="date" name="voucher_date" value="{{ old('voucher_date', date('Y-m-d')) }}" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center">
                </div>

                <div class="md:col-span-3 flex items-center gap-2">
                    <label class="w-24 font-bold text-gray-600 text-start shrink-0">{{ t('دفتر السندات:') }}</label>
                    <select name="voucher_book" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                        <option value="الدفتر الرئيسي للإعفاءات" {{ old('voucher_book') === 'الدفتر الرئيسي للإعفاءات' ? 'selected' : '' }}>{{ t('الدفتر الرئيسي للإعفاءات') }}</option>
                        <option value="دفتر ضريبة الدخل" {{ old('voucher_book') === 'دفتر ضريبة الدخل' ? 'selected' : '' }}>{{ t('دفتر ضريبة الدخل') }}</option>
                    </select>
                </div>

                <div class="md:col-span-3 flex items-center gap-2">
                    <label class="w-16 font-bold text-gray-600 text-start shrink-0">{{ t('النوع:') }}</label>
                    <select name="exemption_type" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                        <option value="إعفاء شخصي / عائلي" {{ old('exemption_type') === 'إعفاء شخصي / عائلي' ? 'selected' : '' }}>{{ t('إعفاء شخصي / عائلي') }}</option>
                        <option value="إعفاء نفقات علاج واستشفاء" {{ old('exemption_type') === 'إعفاء نفقات علاج واستشفاء' ? 'selected' : '' }}>{{ t('إعفاء نفقات علاج واستشفاء') }}</option>
                        <option value="إعفاء فوائد قروض سكنية" {{ old('exemption_type') === 'إعفاء فوائد قروض سكنية' ? 'selected' : '' }}>{{ t('إعفاء فوائد قروض سكنية') }}</option>
                        <option value="إعفاء التعليم الجامعي" {{ old('exemption_type') === 'إعفاء التعليم الجامعي' ? 'selected' : '' }}>{{ t('إعفاء التعليم الجامعي') }}</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
                <div class="md:col-span-6 flex items-center gap-2">
                    <label class="w-24 font-bold text-gray-600 text-start shrink-0">{{ t('الموظف:') }}</label>
                    <select name="employee_id" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                        <option value="">{{ t('-- اختر موظف --') }}</option>
                        @foreach($employees as $emp)
                            <option value="{{ $emp->id }}" {{ (string) old('employee_id') === (string) $emp->id ? 'selected' : '' }}>
                                {{ $emp->emp_code ? $emp->emp_code . ' - ' : '' }}{{ $emp->name }} {{ $emp->national_id ? '(' . $emp->national_id . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-6 flex items-center gap-2">
                    <label class="w-28 font-bold text-gray-600 text-start shrink-0">{{ t('قيمة الإعفاء السنوي:') }}</label>
                    <input type="number" step="0.001" min="0.001" name="annual_amount" value="{{ old('annual_amount', '1000.000') }}" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2.5 py-1 font-mono font-bold text-[#1F2E4A]">
                    <span class="font-bold text-gray-600 shrink-0">{{ $tenant->currency ?? 'JOD' }}</span>
                </div>
            </div>

            <!-- Notes -->
            <div class="flex items-center gap-2 pt-1">
                <label class="w-24 font-bold text-gray-600 text-start shrink-0">{{ t('ملاحظات:') }}</label>
                <input type="text" name="notes" value="{{ old('notes') }}" placeholder="{{ t('سند إعفاء ضريبي معتمد بموجب المستندات المرفقة...') }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1">
            </div>

            <div class="bg-blue-50 border border-blue-200 rounded-lg px-3 py-2 text-[11px] text-blue-900">
                {{ t('يُخصم ما يعادل (الإعفاء السنوي ÷ 12) شهرياً من الدخل الخاضع لضريبة الدخل للموظف عند معاينة وترحيل مسير الرواتب في نفس السنة.') }}
            </div>
        </div>

        <div class="flex justify-end gap-2 no-print">
            <button type="submit" class="px-6 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                {{ t('حفظ وترحيل سند الإعفاء') }}
            </button>
        </div>
    </form>

    <!-- Saved Tax Exemptions Registry -->
    <div id="printableTaxExemptArea" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-3.5 border-b border-gray-200 bg-[#F8F9FA] flex flex-wrap justify-between items-center gap-2">
            <h3 class="font-black text-gray-900 text-sm">{{ t('سجل سندات الإعفاءات الضريبية المسجلة') }}</h3>
            <span class="text-xs text-gray-500 font-mono">{{ count($exemptions ?? []) }} {{ t('سند') }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-gray-50 border-b border-gray-200 text-gray-700 font-bold">
                    <tr>
                        <th class="p-2.5">{{ t('رقم السند') }}</th>
                        <th class="p-2.5">{{ t('التاريخ') }}</th>
                        <th class="p-2.5">{{ t('الموظف') }}</th>
                        <th class="p-2.5">{{ t('النوع') }}</th>
                        <th class="p-2.5">{{ t('الإعفاء السنوي') }}</th>
                        <th class="p-2.5">{{ t('الإعفاء الشهري') }}</th>
                        <th class="p-2.5">{{ t('ملاحظات') }}</th>
                        <th class="p-2.5 text-center no-print">{{ t('حذف') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse(($exemptions ?? []) as $exIdx => $ex)
                        @php
                            $annual = (float) ($ex['annual_amount'] ?? $ex['exemption_amount'] ?? 0);
                            $monthly = (float) ($ex['monthly_amount'] ?? round($annual / 12, 3));
                            $delKey = !empty($ex['voucher_no']) ? (string) $ex['voucher_no'] : (string) $exIdx;
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $ex['voucher_no'] ?? '—' }}</td>
                            <td class="p-2.5 font-mono"><span dir="ltr" class="inline-block">{{ $ex['voucher_date'] ?? '—' }}</span></td>
                            <td class="p-2.5 font-bold text-gray-900">{{ $ex['employee_name'] ?? ('#' . ($ex['employee_id'] ?? '')) }}</td>
                            <td class="p-2.5">{{ t((string) ($ex['exemption_type'] ?? 'إعفاء شخصي / عائلي')) }}</td>
                            <td class="p-2.5 font-mono font-bold text-emerald-700">{{ number_format($annual, 3) }}</td>
                            <td class="p-2.5 font-mono font-bold text-blue-700">{{ number_format($monthly, 3) }}</td>
                            <td class="p-2.5 text-gray-600">{{ $ex['notes'] ?? '—' }}</td>
                            <td class="p-2.5 text-center no-print">
                                <form method="POST" action="{{ route('erp.hr.tax_exempt.delete', ['id' => $delKey]) }}" class="inline m-0" onsubmit="return confirm('{{ t('هل أنت متأكد من حذف سند الإعفاء الضريبي؟') }}')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-rose-600 hover:text-rose-800 font-bold">{{ t('حذف') }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-5 text-center text-gray-400">{{ t('لا توجد سندات إعفاءات ضريبية مسجلة حالياً.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
