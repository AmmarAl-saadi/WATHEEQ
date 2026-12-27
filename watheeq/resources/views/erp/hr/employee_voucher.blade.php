@extends('layouts.app')

@section('title', 'سندات الموظفين المالية | وثيق HR | وثيق ERP')

@section('content')
<style>
    @media print {
        .no-print { display: none !important; }
        #printableEmployeeVoucherCard input,
        #printableEmployeeVoucherCard select,
        #printableEmployeeVoucherCard textarea {
            border: none !important;
            background: transparent !important;
            box-shadow: none !important;
            appearance: none !important;
            -webkit-appearance: none !important;
            padding: 0 !important;
        }
    }
</style>
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    @php
        $voucherTitles = [
            'payment' => 'سند المدفوعات للموظف',
            'discount' => 'سند خصم للموظف',
            'bonus' => 'سند مكافأة للموظف',
            'transport' => 'سند مواصلات',
            'overtime' => 'سند عمل إضافي',
            'advance' => 'سند سلفة',
            'housing' => 'سند بدل سكن',
            'dues_settlement' => 'سند تسديد مستحقات'
        ];
        $currentTitle = $voucherTitles[$type] ?? 'سند مالي للموظف';
    @endphp

    <form method="POST" action="{{ route('erp.hr.employee_voucher.store') }}" id="voucherForm">
        @csrf
        <input type="hidden" name="voucher_type" value="{{ $type }}">

        <!-- Navigation Ribbon -->
        <div class="bg-white p-2 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('حفظ وترحيل') }}
                </button>
                <button type="button" onclick="window.watheeqPrint ? window.watheeqPrint('printableEmployeeVoucherCard', 'a4') : window.print()" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('طباعة') }}
                </button>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => $type]) }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
                <a href="{{ route('erp.hr') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('رجوع للموارد البشرية') }}
                </a>
                <a href="{{ route('erp.attachments') }}" target="_blank" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('مرفقات') }}
                </a>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-sm font-black text-gray-800">{{ t($currentTitle) }}</span>
                <span class="bg-emerald-600 text-white text-[11px] px-2 py-0.5 rounded font-black">{{ t('جديد') }}</span>
            </div>
        </div>

        <!-- Main Voucher Card -->
        <div id="printableEmployeeVoucherCard" class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3">
            <div class="hidden print:flex justify-between items-start border-b-2 border-[#1F2E4A] pb-3 mb-2">
                <div>
                    <div class="text-base font-black text-[#1F2E4A]">{{ app()->getLocale() === 'en' && !empty($tenant->name_en) ? $tenant->name_en : ($tenant->name ?? '') }}</div>
                    <div class="text-[11px] text-gray-500">{{ t($currentTitle) }}</div>
                </div>
                <div class="font-mono text-xs text-gray-600" dir="ltr">{{ date('Y-m-d') }}</div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <!-- Col 1: رقم وتاريخ -->
                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('رقم السند:') }}</label>
                        <input type="text" name="voucher_no" value="{{ old('voucher_no', $nextVoucherNo ?? '1') }}" required class="w-full bg-gray-50 border border-gray-300 rounded px-2.5 py-1 text-center font-bold text-gray-800">
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('سند يدوي:') }}</label>
                        <input type="text" name="manual_no" value="{{ old('manual_no') }}" class="w-full border border-gray-300 rounded px-2.5 py-1">
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('تاريخه:') }}</label>
                        <input type="date" name="voucher_date" value="{{ old('voucher_date', date('Y-m-d')) }}" required class="w-full border border-gray-300 rounded px-2.5 py-1">
                    </div>
                </div>

                <!-- Col 2: الموظف ودفتر السندات -->
                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('الموظف:') }}</label>
                        <select name="employee_id" id="employee_select" onchange="updateEmpName(this)" required class="w-full border border-gray-300 rounded px-2 py-1 font-bold text-gray-900 bg-yellow-50">
                            <option value="">{{ t('-- اختر موظف --') }}</option>
                            @foreach($employees as $emp)
                                <option value="{{ $emp->id }}" data-name="{{ $emp->name }}" {{ (string) old('employee_id') === (string) $emp->id ? 'selected' : '' }}>{{ $emp->emp_code }} - {{ $emp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <input type="hidden" name="employee_name" id="employee_name_hidden" value="{{ old('employee_name') }}">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('دفتر السندات:') }}</label>
                        <select name="voucher_book" class="w-full border border-gray-300 rounded px-2 py-1">
                            <option value="الرئيسي" {{ old('voucher_book', 'الرئيسي') === 'الرئيسي' ? 'selected' : '' }}>{{ t('الدفتر الرئيسي') }}</option>
                            <option value="فرعي" {{ old('voucher_book') === 'فرعي' ? 'selected' : '' }}>{{ t('دفتر فرعي') }}</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('مركز التكلفة:') }}</label>
                        <input type="text" name="cost_center" value="{{ old('cost_center') }}" placeholder="{{ t('عام') }}" class="w-full border border-gray-300 rounded px-2.5 py-1">
                    </div>
                </div>

                <!-- Col 3: المبالغ والعملة -->
                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('المبلغ:') }}</label>
                        <input type="number" step="0.001" min="0.001" name="amount" id="amount" value="{{ old('amount', '0.000') }}" oninput="calcVoucherTotal()" required class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono font-black text-gray-900 bg-yellow-50 text-end">
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('العملة:') }}</label>
                        <div class="flex w-full">
                            <select name="currency_code" id="currency_code" onchange="onVoucherCurrencyChange(this)" class="w-1/2 border border-gray-300 rounded-s px-2 py-1 font-bold">
                                <option value="JOD" data-rate="1.000" {{ old('currency_code', 'JOD') === 'JOD' ? 'selected' : '' }}>JOD</option>
                                <option value="USD" data-rate="0.709" {{ old('currency_code') === 'USD' ? 'selected' : '' }}>USD</option>
                            </select>
                            <input type="number" step="0.0001" min="0.0001" name="exchange_rate" id="exchange_rate" value="{{ old('exchange_rate', '1.000') }}" oninput="calcVoucherTotal()" class="w-1/2 border border-s-0 border-gray-300 rounded-e px-2 py-1 text-center bg-gray-50 font-mono">
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('بالرئيسية:') }}</label>
                        <input type="text" id="amount_base_currency" readonly class="w-full bg-gray-100 border border-gray-300 rounded px-2.5 py-1 font-mono font-bold text-gray-700 text-end">
                    </div>
                </div>

                <!-- Col 4: خاضع للضريبة وحالة السند -->
                <div class="space-y-2 bg-gray-50 p-2.5 rounded-xl border border-gray-200">
                    <label class="flex items-center gap-2 font-bold text-gray-700 cursor-pointer">
                        <input type="checkbox" name="subject_to_income_tax" value="1" {{ old('subject_to_income_tax') ? 'checked' : '' }} class="w-4 h-4 text-[#1F2E4A] rounded">
                        <span>{{ t('خاضع لضريبة الدخل الأردنية') }}</span>
                    </label>
                    <div class="text-[11px] text-gray-500 pt-1">
                        {{ t('وفقاً لمعايير ضريبة الدخل الأردنية (ISTD): المكافآت والعمل الإضافي قد تخضع للاقتطاع الشهري.') }}
                    </div>
                </div>
            </div>

            <!-- Notes Section -->
            <div class="pt-2 border-t border-gray-100">
                <label class="block text-gray-600 font-bold mb-1">{{ t('ملاحظات وبيان السند:') }}</label>
                <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded p-2 text-xs" placeholder="{{ t('ملاحظات إضافية...') }}">{{ old('notes') }}</textarea>
            </div>
        </div>

        <!-- Accounting & Payroll Relationship Notice -->
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-3 text-[11px] text-blue-900 no-print">
            {{ t('ترحّل سندات الموظفين (سلف، مكافآت، دفعات) قيودها المحاسبية مباشرة عند حفظها ولا تُكرر داخل قيد مسير الرواتب؛ البدلات والاقتطاعات الشهرية الثابتة تُضبط من بطاقة الموظف.') }}
        </div>

        <!-- Quick Switcher to Other HR Vouchers -->
        <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between flex-wrap gap-2 no-print">
            <span class="font-bold text-gray-700">{{ t('التنقل السريع بين سندات الموارد البشرية:') }}</span>
            <div class="flex items-center gap-1.5 flex-wrap">
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'payment']) }}" class="px-2.5 py-1 rounded border {{ $type == 'payment' ? 'bg-[#1F2E4A] text-white' : 'bg-gray-50 hover:bg-gray-100 text-gray-700' }}">{{ t('سند المدفوعات') }}</a>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'discount']) }}" class="px-2.5 py-1 rounded border {{ $type == 'discount' ? 'bg-[#1F2E4A] text-white' : 'bg-gray-50 hover:bg-gray-100 text-gray-700' }}">{{ t('سند خصم') }}</a>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'bonus']) }}" class="px-2.5 py-1 rounded border {{ $type == 'bonus' ? 'bg-[#1F2E4A] text-white' : 'bg-gray-50 hover:bg-gray-100 text-gray-700' }}">{{ t('سند مكافأة') }}</a>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'transport']) }}" class="px-2.5 py-1 rounded border {{ $type == 'transport' ? 'bg-[#1F2E4A] text-white' : 'bg-gray-50 hover:bg-gray-100 text-gray-700' }}">{{ t('سند مواصلات') }}</a>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'overtime']) }}" class="px-2.5 py-1 rounded border {{ $type == 'overtime' ? 'bg-[#1F2E4A] text-white' : 'bg-gray-50 hover:bg-gray-100 text-gray-700' }}">{{ t('سند عمل إضافي') }}</a>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'advance']) }}" class="px-2.5 py-1 rounded border {{ $type == 'advance' ? 'bg-[#1F2E4A] text-white' : 'bg-gray-50 hover:bg-gray-100 text-gray-700' }}">{{ t('سند سلفة') }}</a>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'housing']) }}" class="px-2.5 py-1 rounded border {{ $type == 'housing' ? 'bg-[#1F2E4A] text-white' : 'bg-gray-50 hover:bg-gray-100 text-gray-700' }}">{{ t('سند بدل سكن') }}</a>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'dues_settlement']) }}" class="px-2.5 py-1 rounded border {{ $type == 'dues_settlement' ? 'bg-[#1F2E4A] text-white' : 'bg-gray-50 hover:bg-gray-100 text-gray-700' }}">{{ t('تسديد مستحقات') }}</a>
            </div>
        </div>
    </form>

    @php
        $recentVouchers = isset($recentVouchers) ? $recentVouchers : (
            \Illuminate\Support\Facades\Schema::hasTable('employee_vouchers')
                ? \Illuminate\Support\Facades\DB::table('employee_vouchers')
                    ->where('tenant_id', (int) ($tenant->id ?? 1))
                    ->orderByDesc('id')
                    ->limit(25)
                    ->get()
                : collect()
        );
    @endphp
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden no-print">
        <div class="p-3 border-b border-gray-200 bg-[#F8F9FA] flex justify-between items-center">
            <h3 class="font-black text-gray-900 text-sm">{{ t('سجل سندات الموظفين المسجلة') }}</h3>
            <span class="text-xs text-gray-500 font-mono">{{ $recentVouchers->count() }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-gray-50 border-b text-gray-700 font-bold">
                    <tr>
                        <th class="p-2.5">{{ t('رقم السند') }}</th>
                        <th class="p-2.5">{{ t('التاريخ') }}</th>
                        <th class="p-2.5">{{ t('الموظف') }}</th>
                        <th class="p-2.5">{{ t('نوع السند') }}</th>
                        <th class="p-2.5">{{ t('المبلغ بالرئيسية') }}</th>
                        <th class="p-2.5">{{ t('ملاحظات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($recentVouchers as $rv)
                        <tr class="hover:bg-gray-50">
                            <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $rv->voucher_no }}</td>
                            <td class="p-2.5 font-mono">{{ $rv->voucher_date }}</td>
                            <td class="p-2.5 font-bold">{{ $rv->employee_name }}</td>
                            <td class="p-2.5">{{ t($voucherTitles[$rv->voucher_type] ?? $rv->voucher_type) }}</td>
                            <td class="p-2.5 font-mono font-bold text-emerald-700">{{ number_format((float) ($rv->amount_base_currency ?? $rv->amount), 3) }}</td>
                            <td class="p-2.5 text-gray-600">{{ $rv->notes ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-5 text-center text-gray-400">{{ t('لا توجد سندات موظفين مسجلة حالياً.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function updateEmpName(select) {
    const selectedOption = select.options[select.selectedIndex];
    document.getElementById('employee_name_hidden').value = selectedOption ? (selectedOption.getAttribute('data-name') || '') : '';
}

function onVoucherCurrencyChange(select) {
    const opt = select.options[select.selectedIndex];
    const rate = opt && opt.dataset && opt.dataset.rate ? opt.dataset.rate : '1.000';
    const rateInput = document.getElementById('exchange_rate');
    if (rateInput) {
        rateInput.value = rate;
    }
    calcVoucherTotal();
}

function calcVoucherTotal() {
    const amount = parseFloat(document.getElementById('amount').value) || 0;
    const rate = parseFloat(document.getElementById('exchange_rate').value) || 1.0;
    const baseTotal = (amount * rate).toFixed(3);
    document.getElementById('amount_base_currency').value = baseTotal;
}

window.addEventListener('DOMContentLoaded', () => {
    calcVoucherTotal();
    const sel = document.getElementById('employee_select');
    if (sel) updateEmpName(sel);
});
</script>
@endsection
