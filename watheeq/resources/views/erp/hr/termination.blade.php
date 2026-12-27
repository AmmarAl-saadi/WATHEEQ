@extends('layouts.app')

@section('title', 'إنهاء خدمة موظف | وثيق HR | وثيق ERP')

@section('content')
@php
    $currency = $tenant->currency ?? 'JOD';
    $annualLimitVal = (int) ($annualLimit ?? 14);
    $daysPerMonthVal = (float) ($daysPerMonth ?? 30.4375);
    $usedAnnualMap = $usedAnnualByEmp ?? [];
@endphp
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.hr.termination.store') }}" class="space-y-4 no-print">
        @csrf

        <!-- Ribbon -->
        <div class="bg-white p-2.5 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="submit" class="px-5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('حفظ واعتماد') }}
                </button>
                <button type="button" onclick="window.watheeqPrint ? window.watheeqPrint('printableTerminationArea', 'a4') : window.print()" class="px-3.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded font-bold border transition">
                    {{ t('طباعة السجل (A4)') }}
                </button>
                <a href="{{ route('erp.hr.termination') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
                <a href="{{ route('erp.hr') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('رجوع للموارد البشرية') }}
                </a>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-sm font-black text-gray-800">{{ t('إنهاء خدمة موظف وتصفية المستحقات') }}</span>
                <span class="bg-rose-600 text-white text-[11px] px-2 py-0.5 rounded font-black">{{ t('وثيق HR') }}</span>
            </div>
        </div>

        <!-- Card Form -->
        <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-sm space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5 items-start">
                <div class="space-y-3">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('رقم السند:') }}</label>
                        <input type="text" name="termination_no" value="{{ old('termination_no', 'TERM-' . sprintf('%04d', (int) ($nextNo ?? 1))) }}" required class="w-full bg-gray-50 border border-gray-300 rounded px-2.5 py-1 text-center font-mono font-bold text-gray-800">
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('الموظف:') }}</label>
                        <select name="employee_id" id="emp_term_select" onchange="recalcTerminationSettlement()" required class="w-full border border-gray-300 rounded px-2.5 py-1 font-bold bg-yellow-50">
                            <option value="">{{ t('-- اختر موظف --') }}</option>
                            @foreach($employees as $emp)
                                @php
                                    $gross = round((float) ($emp->basic_salary ?? 0) + (float) ($emp->allowances ?? 0), 3);
                                    $usedDays = (float) ($usedAnnualMap[$emp->id] ?? 0);
                                    $unusedDays = max(0.0, $annualLimitVal - $usedDays);
                                @endphp
                                <option value="{{ $emp->id }}"
                                    data-name="{{ $emp->name }}"
                                    data-hire="{{ $emp->hire_date ?? date('Y-m-d') }}"
                                    data-gross="{{ number_format($gross, 3, '.', '') }}"
                                    data-unused="{{ number_format($unusedDays, 2, '.', '') }}"
                                    {{ (string) old('employee_id') === (string) $emp->id ? 'selected' : '' }}>
                                    {{ $emp->emp_code }} - {{ $emp->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="space-y-3">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('تاريخ الإنهاء:') }}</label>
                        <input type="date" name="termination_date" id="term_date_input" value="{{ old('termination_date', date('Y-m-d')) }}" onchange="recalcTerminationSettlement()" required class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono">
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('الاسم:') }}</label>
                        <input type="text" name="employee_name" id="employee_term_name" value="{{ old('employee_name') }}" readonly class="w-full bg-gray-100 border border-gray-300 rounded px-2.5 py-1 font-bold text-gray-800">
                    </div>
                </div>

                <div class="space-y-3">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('نوع الإنهاء:') }}</label>
                        <select name="status" class="w-full border border-gray-300 rounded px-2.5 py-1 font-bold text-red-600">
                            @foreach(['إنهاء خدمة', 'استقالة', 'فسخ عقد', 'انتهاء مدة العقد'] as $st)
                                <option value="{{ $st }}" {{ old('status', 'إنهاء خدمة') === $st ? 'selected' : '' }}>{{ t($st) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('إجازات غير مستعملة:') }}</label>
                        <input type="number" step="0.5" min="0" max="365" name="unused_leave_days" id="unused_leave_days" value="{{ old('unused_leave_days', '0') }}" oninput="recalcTerminationSettlement()" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono font-bold text-center">
                    </div>
                </div>
            </div>

            <!-- Jordan Labor Law EOS & Leave Settlement Calculator -->
            <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3">
                <div class="flex flex-wrap justify-between items-center gap-2 border-b border-slate-200 pb-2">
                    <span class="font-black text-[#1F2E4A]">{{ t('احتساب مكافأة نهاية الخدمة وبدل الإجازات (قانون العمل الأردني)') }}</span>
                    <label class="flex items-center gap-2 font-bold text-gray-700 cursor-pointer">
                        <input type="hidden" name="include_eos" value="0">
                        <input type="checkbox" name="include_eos" id="include_eos" value="1" {{ old('include_eos', '1') ? 'checked' : '' }} onchange="recalcTerminationSettlement()" class="w-4 h-4 text-[#1F2E4A] rounded">
                        <span>{{ t('احتساب مكافأة نهاية الخدمة (راتب شهر عن كل سنة خدمة)') }}</span>
                    </label>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-center">
                    <div class="bg-white border rounded-lg p-2.5">
                        <div class="text-[10px] text-gray-500 font-bold">{{ t('سنوات الخدمة') }}</div>
                        <div class="font-mono font-black text-base text-[#1F2E4A]" id="eosYearsPreview">0.00</div>
                    </div>
                    <div class="bg-white border rounded-lg p-2.5">
                        <div class="text-[10px] text-gray-500 font-bold">{{ t('مكافأة نهاية الخدمة') }}</div>
                        <div class="font-mono font-black text-base text-blue-700" id="eosAmountPreview">0.000 {{ $currency }}</div>
                    </div>
                    <div class="bg-white border rounded-lg p-2.5">
                        <div class="text-[10px] text-gray-500 font-bold">{{ t('بدل الإجازات غير المستعملة') }}</div>
                        <div class="font-mono font-black text-base text-amber-700" id="leavePayoutPreview">0.000 {{ $currency }}</div>
                    </div>
                    <div class="bg-emerald-50 border border-emerald-200 rounded-lg p-2.5">
                        <div class="text-[10px] text-emerald-700 font-bold">{{ t('إجمالي تصفية المستحقات') }}</div>
                        <div class="font-mono font-black text-base text-emerald-800" id="totalSettlementPreview">0.000 {{ $currency }}</div>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-center pt-2 border-t border-slate-200">
                    <div>
                        <label class="block text-gray-600 font-bold mb-1">{{ t('تعديل مبلغ المكافأة (اختياري):') }}</label>
                        <input type="number" step="0.001" min="0" name="custom_eos_amount" id="custom_eos_amount" value="{{ old('custom_eos_amount') }}" oninput="recalcTerminationSettlement()" placeholder="{{ t('يُحسب آلياً عند تركه فارغاً') }}" class="w-full bg-white border border-gray-300 rounded px-2.5 py-1 font-mono">
                    </div>
                    <div class="pt-3">
                        <label class="flex items-center gap-2 font-bold text-[#1F2E4A] cursor-pointer">
                            <input type="checkbox" name="post_settlement_gl" value="1" {{ old('post_settlement_gl') ? 'checked' : '' }} class="w-4 h-4 text-[#1F2E4A] rounded">
                            <span>{{ t('ترحيل قيد محاسبي متوازن لتصفية المستحقات') }}</span>
                        </label>
                    </div>
                    <div>
                        <label class="block text-gray-600 font-bold mb-1">{{ t('حساب التسوية:') }}</label>
                        <select name="settlement_payment_method" class="w-full bg-white border border-gray-300 rounded px-2.5 py-1 font-bold">
                            <option value="payable" {{ old('settlement_payment_method', 'payable') === 'payable' ? 'selected' : '' }}>{{ t('ذمة رواتب مستحقة (Payable)') }}</option>
                            <option value="cash" {{ old('settlement_payment_method') === 'cash' ? 'selected' : '' }}>{{ t('صرف نقدي مباشر (Cash)') }}</option>
                            <option value="bank" {{ old('settlement_payment_method') === 'bank' ? 'selected' : '' }}>{{ t('تحويل بنكي (Bank)') }}</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="pt-2 border-t border-gray-100">
                <label class="block text-gray-600 font-bold mb-1">{{ t('ملاحظات وسبب إنهاء الخدمة / تفاصيل التصفية:') }}</label>
                <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded p-2 text-xs" placeholder="{{ t('ملاحظات إضافية...') }}">{{ old('notes') }}</textarea>
            </div>
        </div>
    </form>

    <!-- Printable Termination History Registry (QA-062, QA-082) -->
    <div id="printableTerminationArea" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-3.5 border-b border-gray-200 bg-[#F8F9FA] flex flex-wrap justify-between items-center gap-2">
            <div>
                <h3 class="font-black text-gray-900 text-sm">{{ t('سجل سندات إنهاء الخدمة وتصفية المستحقات') }}</h3>
                <p class="text-[11px] text-gray-500">{{ app()->getLocale() === 'en' && !empty($tenant->name_en) ? $tenant->name_en : ($tenant->name ?? '') }}</p>
            </div>
            <span class="text-xs text-gray-500 font-mono font-bold">{{ ($terminations ?? collect())->count() }} {{ t('سند') }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-gray-50 border-b text-gray-700 font-bold">
                    <tr>
                        <th class="p-2.5">{{ t('رقم السند') }}</th>
                        <th class="p-2.5">{{ t('تاريخ الإنهاء') }}</th>
                        <th class="p-2.5">{{ t('الموظف') }}</th>
                        <th class="p-2.5">{{ t('الحالة') }}</th>
                        <th class="p-2.5">{{ t('ملخص التصفية والمستحقات') }}</th>
                        <th class="p-2.5">{{ t('ملاحظات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse(($terminations ?? collect()) as $term)
                        <tr class="hover:bg-gray-50">
                            <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $term->termination_no }}</td>
                            <td class="p-2.5 font-mono"><span dir="ltr" class="inline-block">{{ $term->termination_date }}</span></td>
                            <td class="p-2.5 font-bold text-gray-900">{{ $term->employee_name }}</td>
                            <td class="p-2.5">
                                <span class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 font-bold text-[10px]">{{ t((string) $term->status) }}</span>
                            </td>
                            <td class="p-2.5 text-gray-700 font-mono text-[11px]">{{ $term->reason ?? '—' }}</td>
                            <td class="p-2.5 text-gray-600">{{ $term->notes ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-5 text-center text-gray-400">{{ t('لا توجد سندات إنهاء خدمة مسجلة حالياً.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
const termDaysPerMonth = {{ json_encode($daysPerMonthVal) }};
const termCurrency = {{ json_encode($currency) }};

function recalcTerminationSettlement() {
    const sel = document.getElementById('emp_term_select');
    const nameEl = document.getElementById('employee_term_name');
    const unusedEl = document.getElementById('unused_leave_days');
    const dateEl = document.getElementById('term_date_input');
    const includeEosEl = document.getElementById('include_eos');
    const customEosEl = document.getElementById('custom_eos_amount');

    if (!sel || sel.selectedIndex < 0) return;
    const opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) {
        if (nameEl) nameEl.value = '';
        return;
    }

    if (nameEl) nameEl.value = opt.getAttribute('data-name') || '';

    // Pre-populate unused leave days when changing employee
    if (document.activeElement === sel && unusedEl) {
        unusedEl.value = opt.getAttribute('data-unused') || '0';
    }

    const gross = parseFloat(opt.getAttribute('data-gross') || '0') || 0;
    const hireStr = opt.getAttribute('data-hire') || '';
    const termStr = dateEl ? dateEl.value : '';
    let years = 0;
    if (hireStr && termStr) {
        const d1 = new Date(hireStr + 'T00:00:00');
        const d2 = new Date(termStr + 'T00:00:00');
        const diffDays = Math.max(0, Math.round((d2 - d1) / 86400000));
        years = diffDays / 365.25;
    }

    const customEosRaw = customEosEl ? customEosEl.value.trim() : '';
    let eos = 0;
    if (customEosRaw !== '' && !isNaN(parseFloat(customEosRaw))) {
        eos = Math.max(0, parseFloat(customEosRaw));
    } else if (includeEosEl && includeEosEl.checked) {
        eos = gross * years;
    }

    const unusedDays = Math.max(0, parseFloat(unusedEl ? unusedEl.value : '0') || 0);
    const leavePay = unusedDays * (gross / termDaysPerMonth);
    const total = eos + leavePay;

    document.getElementById('eosYearsPreview').textContent = years.toFixed(2);
    document.getElementById('eosAmountPreview').textContent = eos.toFixed(3) + ' ' + termCurrency;
    document.getElementById('leavePayoutPreview').textContent = leavePay.toFixed(3) + ' ' + termCurrency;
    document.getElementById('totalSettlementPreview').textContent = total.toFixed(3) + ' ' + termCurrency;
}

document.addEventListener('DOMContentLoaded', recalcTerminationSettlement);
</script>
@endsection
