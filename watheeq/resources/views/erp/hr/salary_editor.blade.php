@extends('layouts.app')

@section('title', 'تعديل راتب موظف | وثيق ERP')

@section('content')
@php
    $currency = $tenant->currency ?? 'JOD';
    $daysPerMonthVal = max(1.0, (float) ($hrSettings->days_per_month ?? 30.4375));
    $overtimeMultVal = !empty($hrSettings->count_leave_day_as_overtime) ? 1.5 : 1.25;
    $firstEmp = $employees->first();
    $defaultMonthly = (float) old('monthly_salary', (float) ($firstEmp->basic_salary ?? 0));
    $defaultDaily = $defaultMonthly > 0 ? ($defaultMonthly / $daysPerMonthVal) : 0.0;
    $defaultHourly = $defaultDaily / 8;
    $defaultOvertime = $defaultHourly * $overtimeMultVal;
@endphp
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.hr.salary_editor.store') }}" id="salaryEditorForm" class="space-y-3">
        @csrf
        <input type="hidden" name="currency" value="{{ $currency }}">

        <!-- Top Tool Command Ribbon -->
        <div class="bg-white p-2 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('حفظ التعديل') }}
                </button>
                <a href="{{ route('erp.hr.salary_editor') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
                <a href="{{ route('erp.hr') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('رجوع للموارد البشرية') }}
                </a>
            </div>

            <div class="flex items-center gap-3">
                <span class="px-2.5 py-1 bg-emerald-500 text-white font-bold rounded text-[11px]">
                    {{ t('جديد') }}
                </span>
                <span class="font-bold text-gray-800 text-sm">
                    {{ t('تعديل راتب (+)') }}
                </span>
            </div>
        </div>

        <!-- Master Document Header Meta Box -->
        <div class="bg-[#F8F9FA] p-3.5 rounded-xl border border-gray-200 shadow-sm space-y-3">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-20 font-bold text-gray-600 text-start shrink-0">{{ t('رقم السند:') }}</span>
                    <input type="text" name="voucher_no" value="{{ old('voucher_no', 'SAL-VCH-' . sprintf('%04d', $nextNo)) }}" readonly class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-gray-800 text-center">
                </div>

                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-16 font-bold text-gray-600 text-start shrink-0">{{ t('تاريخه:') }}</span>
                    <input type="date" name="date" value="{{ old('date', date('Y-m-d')) }}" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-gray-800 text-center">
                </div>

                <div class="md:col-span-6 flex items-center gap-2">
                    <span class="w-20 font-bold text-gray-600 text-start shrink-0">{{ t('الموظف:') }}</span>
                    <div class="flex-1 min-w-0 flex gap-1">
                        <select name="employee_name" id="employeeSelect" onchange="fillEmployeeData()" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
                            @forelse($employees as $emp)
                                <option value="{{ $emp->name }}"
                                    data-salary="{{ number_format((float) ($emp->basic_salary ?? $emp->salary ?? 0), 3, '.', '') }}"
                                    data-dept="{{ $emp->department }}"
                                    data-comm="{{ number_format((float) ($emp->sales_commission_pct ?? 0), 1, '.', '') }}"
                                    {{ old('employee_name') === $emp->name ? 'selected' : '' }}>
                                    {{ $emp->name }} ({{ $emp->job_title ?? $emp->position ?? t('موظف') }})
                                </option>
                            @empty
                                <option value="">{{ t('-- لا يوجد موظفون نشطون حالياً --') }}</option>
                            @endforelse
                        </select>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                <div class="md:col-span-4 flex items-center gap-2">
                    <span class="w-24 font-bold text-gray-600 text-start shrink-0">{{ t('احتساب من تاريخ:') }}</span>
                    <input type="date" name="effective_from" value="{{ old('effective_from', date('Y-m-01')) }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center">
                </div>
                <div class="md:col-span-4 flex items-center gap-2">
                    <span class="w-20 font-bold text-gray-600 text-start shrink-0">{{ t('القسم:') }}</span>
                    <input type="text" name="department" id="deptInput" value="{{ old('department', optional($firstEmp)->department ?? t('المالية والإدارة')) }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1">
                </div>
                <div class="md:col-span-4 flex items-center gap-2">
                    <span class="w-20 font-bold text-gray-600 text-start shrink-0">{{ t('التصنيف:') }}</span>
                    <select name="classification" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                        <option value="{{ t('معلومات إدارية + معلومات مالية') }}" {{ old('classification') === t('معلومات إدارية + معلومات مالية') ? 'selected' : '' }}>{{ t('معلومات إدارية + معلومات مالية') }}</option>
                        <option value="{{ t('معلومات مالية فقط') }}" {{ old('classification') === t('معلومات مالية فقط') ? 'selected' : '' }}>{{ t('معلومات مالية فقط') }}</option>
                        <option value="{{ t('معلومات إدارية فقط') }}" {{ old('classification') === t('معلومات إدارية فقط') ? 'selected' : '' }}>{{ t('معلومات إدارية فقط') }}</option>
                    </select>
                </div>
            </div>

            <!-- Notes -->
            <div class="flex items-center gap-2 pt-1">
                <span class="w-20 font-bold text-gray-600 text-start shrink-0">{{ t('ملاحظات:') }}</span>
                <input type="text" name="notes" value="{{ old('notes') }}" placeholder="{{ t('ملاحظات وتفاصيل تعديل الراتب أو الترقية...') }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1">
            </div>
        </div>

        <!-- Salary Breakdown Form Grid (مطابق بالمللي لشاشة تعديل راتب بوثيق) -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-4">
            <h4 class="font-black text-[#1F2E4A] border-b pb-2 text-sm">{{ t('محددات الراتب، الساعات والعمولات:') }}</h4>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <!-- Col 1 -->
                <div class="space-y-3 bg-[#F8F9FA] p-3 rounded-xl border border-gray-200">
                    <div>
                        <div class="flex justify-between items-center mb-1">
                            <label class="font-bold text-gray-700">{{ t('الراتب الشهري') }} ({{ $currency }}):</label>
                            <button type="button" onclick="calcRates()" class="text-[10px] bg-[#1F2E4A] text-white px-2 py-0.5 rounded font-bold hover:bg-[#343A40]">
                                {{ t('احتساب الراتب اليومي') }}
                            </button>
                        </div>
                        <input type="number" step="0.001" min="0" name="monthly_salary" id="monthlySalaryInput" value="{{ number_format($defaultMonthly, 3, '.', '') }}" oninput="calcRates()" class="w-full bg-white border border-gray-300 rounded px-2.5 py-1 font-mono font-bold text-base text-center text-[#1F2E4A]">
                    </div>

                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('الراتب اليومي:') }}</label>
                        <input type="text" name="daily_salary" id="dailySalaryInput" value="{{ old('daily_salary', number_format($defaultDaily, 3, '.', '')) }}" readonly class="w-full bg-gray-100 border border-gray-300 rounded px-2 py-1 font-mono text-center font-bold">
                    </div>

                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('راتب الساعة:') }}</label>
                        <input type="text" name="hourly_salary" id="hourlySalaryInput" value="{{ old('hourly_salary', number_format($defaultHourly, 3, '.', '')) }}" readonly class="w-full bg-gray-100 border border-gray-300 rounded px-2 py-1 font-mono text-center font-bold">
                    </div>
                </div>

                <!-- Col 2 -->
                <div class="space-y-3 bg-[#F8F9FA] p-3 rounded-xl border border-gray-200">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('راتب الساعة إضافي:') }}</label>
                        <input type="number" step="0.001" min="0" name="overtime_rate" id="overtimeInput" value="{{ old('overtime_rate', number_format($defaultOvertime, 3, '.', '')) }}" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center font-bold">
                    </div>

                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('عمولة المبيعات (%):') }}</label>
                        <input type="number" step="0.1" min="0" max="100" name="sales_commission" id="salesCommissionInput" value="{{ old('sales_commission', number_format((float) ($firstEmp->sales_commission_pct ?? 0), 1, '.', '')) }}" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center font-bold">
                    </div>

                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('عمولة التحصيل للشيكات (%):') }}</label>
                        <input type="number" step="0.1" min="0" max="100" name="collection_commission" value="{{ old('collection_commission', '0.0') }}" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center font-bold">
                    </div>
                </div>

                <!-- Col 3 -->
                <div class="space-y-3 bg-[#F8F9FA] p-3 rounded-xl border border-gray-200">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('إجازة أسبوعية 1:') }}</label>
                        <select name="weekend_day_1" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                            <option value="الجمعة" {{ old('weekend_day_1', 'الجمعة') === 'الجمعة' ? 'selected' : '' }}>{{ t('الجمعة') }}</option>
                            <option value="السبت" {{ old('weekend_day_1') === 'السبت' ? 'selected' : '' }}>{{ t('السبت') }}</option>
                            <option value="الأحد" {{ old('weekend_day_1') === 'الأحد' ? 'selected' : '' }}>{{ t('الأحد') }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('إجازة أسبوعية 2:') }}</label>
                        <select name="weekend_day_2" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                            <option value="السبت" {{ old('weekend_day_2', 'السبت') === 'السبت' ? 'selected' : '' }}>{{ t('السبت') }}</option>
                            <option value="الجمعة" {{ old('weekend_day_2') === 'الجمعة' ? 'selected' : '' }}>{{ t('الجمعة') }}</option>
                            <option value="بدون" {{ old('weekend_day_2') === 'بدون' ? 'selected' : '' }}>{{ t('بدون (يوم واحد فقط)') }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('قسيمة الراتب المعتمدة:') }}</label>
                        <select name="payslip_mode" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                            <option value="{{ t('آلي - احتساب تلقائي للضمان والاستقطاعات') }}" {{ old('payslip_mode') === t('آلي - احتساب تلقائي للضمان والاستقطاعات') ? 'selected' : '' }}>{{ t('آلي - احتساب تلقائي للضمان والاستقطاعات') }}</option>
                            <option value="{{ t('يدوي - ثابت') }}" {{ old('payslip_mode') === t('يدوي - ثابت') ? 'selected' : '' }}>{{ t('يدوي - ثابت') }}</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

    </form>

    <!-- Tenant-Scoped Salary Adjustments History (QA-102, QA-008) -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-3 border-b bg-[#F8F9FA] flex justify-between items-center">
            <h4 class="font-black text-[#1F2E4A] text-sm">{{ t('سجل سندات تعديل الرواتب') }}</h4>
            <span class="font-mono text-xs text-gray-500">{{ ($adjustments ?? collect())->count() }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-gray-50 border-b text-gray-700 font-bold">
                    <tr>
                        <th class="p-2.5">{{ t('رقم السند') }}</th>
                        <th class="p-2.5">{{ t('التاريخ') }}</th>
                        <th class="p-2.5">{{ t('الموظف') }}</th>
                        <th class="p-2.5">{{ t('القسم') }}</th>
                        <th class="p-2.5 text-end">{{ t('الراتب الشهري') }}</th>
                        <th class="p-2.5 text-end">{{ t('اليومي') }}</th>
                        <th class="p-2.5 text-end">{{ t('الإضافي / ساعة') }}</th>
                        <th class="p-2.5 text-center">{{ t('العطلة الأسبوعية') }}</th>
                        <th class="p-2.5">{{ t('ملاحظات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse(($adjustments ?? collect()) as $adj)
                        <tr class="hover:bg-gray-50">
                            <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $adj->voucher_no }}</td>
                            <td class="p-2.5 font-mono"><span dir="ltr" class="inline-block">{{ $adj->date }}</span></td>
                            <td class="p-2.5 font-bold">{{ $adj->employee_name }} @if(!empty($adj->employee_code))<span class="text-[10px] text-gray-400 font-mono">({{ $adj->employee_code }})</span>@endif</td>
                            <td class="p-2.5 text-gray-600">{{ $adj->department ?? '—' }}</td>
                            <td class="p-2.5 font-mono font-black text-end text-emerald-700">{{ number_format((float) ($adj->monthly_salary ?? 0), 3) }} {{ $adj->currency ?? $currency }}</td>
                            <td class="p-2.5 font-mono text-end">{{ number_format((float) ($adj->daily_salary ?? 0), 3) }}</td>
                            <td class="p-2.5 font-mono text-end">{{ number_format((float) ($adj->overtime_rate ?? 0), 3) }}</td>
                            <td class="p-2.5 text-center text-[11px]">{{ trim(($adj->weekend_day_1 ?? '') . (!empty($adj->weekend_day_2) && $adj->weekend_day_2 !== 'بدون' ? ' / ' . $adj->weekend_day_2 : '')) ?: '—' }}</td>
                            <td class="p-2.5 text-gray-600">{{ $adj->notes ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="p-5 text-center text-gray-400">{{ t('لا توجد تعديلات رواتب مسجلة بعد.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
    const hrDaysPerMonth = {{ json_encode($daysPerMonthVal) }};
    const hrOvertimeMult = {{ json_encode($overtimeMultVal) }};

    function calcRates() {
        const monthly = parseFloat(document.getElementById('monthlySalaryInput')?.value || '0') || 0;
        const daily = monthly / hrDaysPerMonth;
        const hourly = daily / 8;
        const overtime = hourly * hrOvertimeMult;

        const dEl = document.getElementById('dailySalaryInput');
        const hEl = document.getElementById('hourlySalaryInput');
        const oEl = document.getElementById('overtimeInput');
        if (dEl) dEl.value = daily.toFixed(3);
        if (hEl) hEl.value = hourly.toFixed(3);
        if (oEl) oEl.value = overtime.toFixed(3);
    }

    function fillEmployeeData() {
        const sel = document.getElementById('employeeSelect');
        if (!sel || sel.selectedIndex < 0) return;
        const opt = sel.options[sel.selectedIndex];
        if (opt && opt.value) {
            const sal = opt.getAttribute('data-salary');
            const dept = opt.getAttribute('data-dept');
            const comm = opt.getAttribute('data-comm');
            if (sal !== null && sal !== '') document.getElementById('monthlySalaryInput').value = parseFloat(sal).toFixed(3);
            if (dept) document.getElementById('deptInput').value = dept;
            if (comm !== null && comm !== '' && document.getElementById('salesCommissionInput')) {
                document.getElementById('salesCommissionInput').value = parseFloat(comm).toFixed(1);
            }
            calcRates();
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        @if(!old('monthly_salary'))
            fillEmployeeData();
        @else
            calcRates();
        @endif
    });
</script>
@endsection


