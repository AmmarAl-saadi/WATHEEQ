@extends('layouts.app')

@section('title', 'بطاقة الموظف | وثيق HR | وثيق ERP')

@section('content')
@php
    $fmt3 = static fn ($val): string => number_format((float) ($val ?? 0), 3, '.', '');
    $curDept = old('department', $employee->department ?? 'المالية والإدارة');
    $curGender = old('gender', $employee->gender ?? 'male');
    $curMarital = old('marital_status', $employee->marital_status ?? 'single');
    $curStatus = old('status', $employee->status ?? 'active');
    $curResident = (string) old('is_resident', isset($employee->is_resident) ? (int) $employee->is_resident : 1);
    $curWorkNature = old('work_nature', $employee->work_nature ?? 'مندوب');
    $curCurrency = old('currency_code', $employee->currency_code ?? ($tenant->currency ?? 'JOD'));
    $curPaymentMethod = old('payment_method', $employee->payment_method ?? 'نقدي');
    $basicVal = old('basic_salary', $fmt3($employee->basic_salary ?? 0));
    $allowVal = old('allowances', $fmt3($employee->allowances ?? 0));
    $deductVal = old('deductions', $fmt3($employee->deductions ?? 0));
    $netVal = number_format(max(0, (float) $basicVal + (float) $allowVal - (float) $deductVal), 3, '.', '');
@endphp
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.hr.employee_editor.store') }}" id="employeeForm">
        @csrf
        <input type="hidden" name="id" value="{{ $employee->id ?? '' }}">

        <!-- Top Navigation & Action Ribbon -->
        <div class="bg-white p-2.5 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('حفظ') }}
                </button>
                <a href="{{ route('erp.hr') }}" class="px-3 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-800 rounded font-bold border border-sky-200 transition">
                    {{ t('سجل الموظفين') }}
                </a>
                <a href="{{ route('erp.hr.employee_editor') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
                <a href="{{ route('erp.attachments') }}" target="_blank" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('مرفقات') }}
                </a>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-gray-500 font-semibold">{{ t('شاشة بطاقة الموظف المعتمدة') }}</span>
                <span class="bg-[#1F2E4A] text-white text-[11px] px-2.5 py-0.5 rounded font-black">{{ t('وثيق HR') }}</span>
            </div>
        </div>

        <!-- Card Header Info (الرقم، الاسم، اسم الحساب) -->
        <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm grid grid-cols-1 md:grid-cols-12 gap-3 items-center mt-3">
            <div class="md:col-span-2 flex items-center gap-1.5">
                <label class="text-gray-600 font-bold whitespace-nowrap">{{ t('الرقم:') }}</label>
                <input type="text" name="emp_code" value="{{ old('emp_code', $employee->emp_code ?? ($nextCode ?? '1')) }}" required class="w-full min-w-0 bg-gray-50 border border-gray-300 rounded px-2.5 py-1 text-center font-bold text-gray-800 focus:bg-white focus:border-[#1F2E4A] outline-none">
            </div>
            <div class="md:col-span-5 flex items-center gap-1.5">
                <label class="text-gray-600 font-bold whitespace-nowrap">{{ t('الاسم:') }}</label>
                <input type="text" name="name" value="{{ old('name', $employee->name ?? '') }}" placeholder="{{ t('اسم الموظف الرباعي') }}" required class="w-full min-w-0 bg-yellow-50 border border-gray-300 rounded px-2.5 py-1 font-bold text-gray-900 focus:bg-white focus:border-[#1F2E4A] outline-none">
            </div>
            <div class="md:col-span-5 flex items-center gap-1.5">
                <label class="text-gray-600 font-bold whitespace-nowrap">{{ t('اسم الحساب:') }}</label>
                <input type="text" name="account_name" value="{{ old('account_name', $employee->account_name ?? 'رواتب مستحقة') }}" class="w-full min-w-0 bg-gray-50 border border-gray-300 rounded px-2.5 py-1 text-gray-800 outline-none">
            </div>
        </div>

        <!-- Tabs -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden mt-3">
            <div class="flex items-center gap-1 overflow-x-auto border-b border-gray-200 bg-gray-50 p-1.5 text-[11px] font-bold">
                <button type="button" onclick="switchTab('personal')" id="tab-btn-personal" class="tab-btn px-3 py-1.5 rounded text-white bg-[#1F2E4A] whitespace-nowrap">{{ t('المعلومات الشخصية') }}</button>
                <button type="button" onclick="switchTab('financial')" id="tab-btn-financial" class="tab-btn px-3 py-1.5 rounded text-gray-600 hover:bg-gray-200 whitespace-nowrap">{{ t('معلومات مالية') }}</button>
            </div>

            <!-- Tab 1: المعلومات الشخصية -->
            <div id="tab-personal" class="tab-pane p-4 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <!-- Column 1 -->
                    <div class="space-y-2">
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('رقم الهوية / الرقم الوطني:') }}</label>
                            <input type="text" name="national_id" value="{{ old('national_id', $employee->national_id ?? '') }}" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('تاريخ الميلاد:') }}</label>
                            <input type="date" name="birth_date" value="{{ old('birth_date', $employee->birth_date ?? '1990-01-01') }}" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('رقم الضمان الاجتماعي:') }}</label>
                            <input type="text" name="social_security_no" value="{{ old('social_security_no', $employee->social_security_no ?? '') }}" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('المسمى الوظيفي:') }}</label>
                            <input type="text" name="job_title" value="{{ old('job_title', $employee->job_title ?? '') }}" required class="w-full border border-gray-300 rounded px-2.5 py-1">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('القسم:') }}</label>
                            @php
                                $standardDepts = [
                                    'المالية والإدارة' => 'المالية والإدارة',
                                    'المبيعات' => 'المبيعات',
                                    'المستودعات' => 'المستودعات',
                                    'الإنتاج' => 'الإنتاج',
                                    'خدمة العملاء' => 'خدمة العملاء',
                                    'الإدارة العامة' => 'الإدارة العامة',
                                    'المالية والمحاسبة' => 'المالية والمحاسبة',
                                    'المبيعات والتسويق' => 'المبيعات والتسويق',
                                    'المستودعات واللوجستيات' => 'المستودعات واللوجستيات',
                                ];
                            @endphp
                            <select name="department" class="w-full border border-gray-300 rounded px-2 py-1">
                                @if(!empty($curDept) && !array_key_exists($curDept, $standardDepts))
                                    <option value="{{ $curDept }}" selected>{{ $curDept }}</option>
                                @endif
                                @foreach($standardDepts as $deptVal => $deptLabel)
                                    <option value="{{ $deptVal }}" {{ $curDept === $deptVal ? 'selected' : '' }}>{{ t($deptLabel) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Column 2 -->
                    <div class="space-y-2">
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('الجنس:') }}</label>
                            <div class="flex items-center gap-4 py-1">
                                <label class="flex items-center gap-1 cursor-pointer">
                                    <input type="radio" name="gender" value="male" {{ $curGender === 'male' ? 'checked' : '' }}> {{ t('ذكر') }}
                                </label>
                                <label class="flex items-center gap-1 cursor-pointer">
                                    <input type="radio" name="gender" value="female" {{ $curGender === 'female' ? 'checked' : '' }}> {{ t('أنثى') }}
                                </label>
                            </div>
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('بدأ العمل من تاريخ:') }}</label>
                            <input type="date" name="hire_date" value="{{ old('hire_date', $employee->hire_date ?? date('Y-m-d')) }}" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('البريد الإلكتروني:') }}</label>
                            <input type="email" name="email" value="{{ old('email', $employee->email ?? '') }}" class="w-full border border-gray-300 rounded px-2.5 py-1">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('المدينة:') }}</label>
                            <input type="text" name="city" value="{{ old('city', $employee->city ?? 'عمان') }}" class="w-full border border-gray-300 rounded px-2.5 py-1">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('الحالة:') }}</label>
                            <select name="status" class="w-full border border-gray-300 rounded px-2 py-1 font-bold text-emerald-700">
                                <option value="active" {{ $curStatus === 'active' ? 'selected' : '' }}>{{ t('فعال') }}</option>
                                <option value="on_leave" {{ $curStatus === 'on_leave' ? 'selected' : '' }}>{{ t('إجازة') }}</option>
                                <option value="terminated" {{ $curStatus === 'terminated' ? 'selected' : '' }}>{{ t('إنهاء خدمة') }}</option>
                            </select>
                        </div>
                    </div>

                    <!-- Column 3 -->
                    <div class="space-y-2">
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('الحالة الاجتماعية:') }}</label>
                            <div class="flex items-center gap-4 py-1">
                                <label class="flex items-center gap-1 cursor-pointer">
                                    <input type="radio" name="marital_status" value="single" {{ $curMarital === 'single' ? 'checked' : '' }}> {{ t('أعزب') }}
                                </label>
                                <label class="flex items-center gap-1 cursor-pointer">
                                    <input type="radio" name="marital_status" value="married" {{ $curMarital === 'married' ? 'checked' : '' }}> {{ t('متزوج') }}
                                </label>
                            </div>
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('الجنسية:') }}</label>
                            <input type="text" name="nationality" value="{{ old('nationality', $employee->nationality ?? 'أردني') }}" class="w-full border border-gray-300 rounded px-2.5 py-1">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('مقيم / غير مقيم (ضريبياً):') }}</label>
                            <select name="is_resident" class="w-full border border-gray-300 rounded px-2 py-1">
                                <option value="1" {{ $curResident === '1' ? 'selected' : '' }}>{{ t('مقيم (خاضع للإعفاءات الأردنية 9,000 د.أ)') }}</option>
                                <option value="0" {{ $curResident === '0' ? 'selected' : '' }}>{{ t('غير مقيم') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('طبيعة العمل:') }}</label>
                            <select name="work_nature" class="w-full border border-gray-300 rounded px-2 py-1">
                                @foreach(['مندوب', 'إداري', 'فني', 'محاسب', 'عامل'] as $wn)
                                    <option value="{{ $wn }}" {{ $curWorkNature === $wn ? 'selected' : '' }}>{{ t($wn) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('رقم الهاتف / الموبايل:') }}</label>
                            <input type="text" name="mobile" value="{{ old('mobile', $employee->mobile ?? $employee->phone ?? '') }}" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono">
                        </div>
                    </div>

                    <!-- Column 4 (Notes & Quick Links) -->
                    <div class="space-y-2 flex flex-col justify-start border border-gray-100 rounded-xl p-3 bg-gray-50/50">
                        <div class="w-full">
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('ملاحظات عامة:') }}</label>
                            <textarea name="notes" rows="7" class="w-full border border-gray-300 rounded p-1.5 text-xs">{{ old('notes', $employee->notes ?? '') }}</textarea>
                        </div>
                        @if(!empty($employee->id))
                            <div class="pt-2 border-t border-gray-200 flex flex-wrap gap-1.5">
                                <a href="{{ route('erp.hr.payslip', $employee->id) }}" target="_blank" class="px-2.5 py-1 bg-[#1F2E4A] text-white rounded text-[11px] font-bold">{{ t('قسيمة الراتب') }}</a>
                                <a href="{{ route('erp.hr.leaves') }}" class="px-2.5 py-1 bg-white border border-gray-300 text-gray-700 rounded text-[11px] font-bold">{{ t('الإجازات') }}</a>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            @php
                $daysPerMonthVal = (float) ($hrSettings->days_per_month ?? 30.4375);
                $liveSscEe = is_numeric($payrollSettings['ssc_employee_rate'] ?? null) ? rtrim(rtrim(number_format((float) $payrollSettings['ssc_employee_rate'], 3, '.', ''), '0'), '.') . '%' : t('غير مضبوطة');
                $liveSscEr = is_numeric($payrollSettings['ssc_employer_rate'] ?? null) ? rtrim(rtrim(number_format((float) $payrollSettings['ssc_employer_rate'], 3, '.', ''), '0'), '.') . '%' : t('غير مضبوطة');
                $liveAnnualExempt = number_format((float) ($hrSettings->annual_resident_exemption ?? 9000), 3);
                $currency = $tenant->currency ?? 'JOD';
            @endphp
            <!-- Tab 2: معلومات مالية (3-Decimal JOD Precision + Allowances & Deductions) -->
            <div id="tab-financial" class="tab-pane hidden p-4 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-gray-200">
                    <span class="font-bold text-gray-800">{{ t('بيانات الأجور والرواتب والعمولات والضمان') }}</span>
                    <button type="button" onclick="calcDailySalary()" class="px-3 py-1 bg-blue-50 text-blue-700 border border-blue-200 rounded font-bold hover:bg-blue-100">
                        {{ t('احتساب الراتب اليومي تلقائياً') }} (÷ {{ rtrim(rtrim(number_format($daysPerMonthVal, 4, '.', ''), '0'), '.') }})
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="space-y-2">
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('الراتب الشهري الأساسي:') }}</label>
                            <div class="flex">
                                <input type="number" step="0.001" min="0" name="basic_salary" id="basic_salary" value="{{ $basicVal }}" oninput="recalcEmpNet()" required class="w-full border border-gray-300 rounded-s px-2.5 py-1 font-mono font-bold text-gray-900 bg-yellow-50 focus:bg-white">
                                <select name="currency_code" class="bg-gray-100 border border-s-0 border-gray-300 rounded-e px-2 font-bold text-gray-700">
                                    <option value="JOD" {{ $curCurrency === 'JOD' ? 'selected' : '' }}>JOD</option>
                                    <option value="USD" {{ $curCurrency === 'USD' ? 'selected' : '' }}>USD</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('البدلات والعلاوات الشهرية:') }}</label>
                            <input type="number" step="0.001" min="0" name="allowances" id="allowances" value="{{ $allowVal }}" oninput="recalcEmpNet()" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono font-bold text-emerald-800 bg-emerald-50/40">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('استقطاعات ثابتة:') }}</label>
                            <input type="number" step="0.001" min="0" name="deductions" id="deductions" value="{{ $deductVal }}" oninput="recalcEmpNet()" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono font-bold text-rose-800 bg-rose-50/40">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('صافي الراتب الأساسي (قبل الضمان والضريبة):') }}</label>
                            <input type="text" id="net_preview" value="{{ $netVal }}" readonly class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono font-black text-[#1F2E4A] bg-gray-100">
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('الراتب اليومي:') }}</label>
                            <input type="number" step="0.001" min="0" name="daily_salary" id="daily_salary" value="{{ old('daily_salary', $fmt3($employee->daily_salary ?? 0)) }}" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono bg-gray-50">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('راتب الساعة:') }}</label>
                            <input type="number" step="0.001" min="0" name="hourly_rate" id="hourly_rate" value="{{ old('hourly_rate', $fmt3($employee->hourly_rate ?? 0)) }}" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono bg-gray-50">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('راتب الساعة إضافي:') }}</label>
                            <input type="number" step="0.001" min="0" name="overtime_hourly_rate" id="overtime_hourly_rate" value="{{ old('overtime_hourly_rate', $fmt3($employee->overtime_hourly_rate ?? 0)) }}" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('نسبة عمولة المبيعات %:') }}</label>
                            <input type="number" step="0.1" min="0" max="100" name="sales_commission_pct" value="{{ old('sales_commission_pct', number_format((float) ($employee->sales_commission_pct ?? 0), 1, '.', '')) }}" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono">
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('طريقة الدفع:') }}</label>
                            <select name="payment_method" class="w-full border border-gray-300 rounded px-2 py-1">
                                <option value="نقدي" {{ $curPaymentMethod === 'نقدي' ? 'selected' : '' }}>{{ t('نقدي') }}</option>
                                <option value="شيك" {{ $curPaymentMethod === 'شيك' ? 'selected' : '' }}>{{ t('شيك') }}</option>
                                <option value="تحويل بنكي" {{ $curPaymentMethod === 'تحويل بنكي' ? 'selected' : '' }}>{{ t('تحويل بنكي') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('البنك المحول إليه:') }}</label>
                            <input type="text" name="bank_name" value="{{ old('bank_name', $employee->bank_name ?? '') }}" placeholder="{{ t('مثل: البنك العربي، بنك الإسكان') }}" class="w-full border border-gray-300 rounded px-2.5 py-1">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-semibold mb-0.5">{{ t('رقم الحساب / IBAN:') }}</label>
                            <input type="text" name="bank_account_no" value="{{ old('bank_account_no', $employee->bank_account_no ?? '') }}" class="w-full border border-gray-300 rounded px-2.5 py-1 font-mono">
                        </div>
                        <div class="space-y-1.5 bg-emerald-50/50 p-3 rounded-xl border border-emerald-100 text-[11px] text-gray-700">
                            <span class="font-bold text-emerald-900 block border-b border-emerald-200 pb-1">{{ t('الضمان الاجتماعي وضريبة الدخل المعتمدة') }}</span>
                            <div class="flex justify-between">
                                <span>{{ t('اقتطاع الموظف للضمان:') }}</span>
                                <span class="font-bold text-gray-900 font-mono">{{ $liveSscEe }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span>{{ t('مساهمة المنشأة في الضمان:') }}</span>
                                <span class="font-bold text-emerald-700 font-mono">{{ $liveSscEr }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span>{{ t('الإعفاء السنوي للمقيم:') }}</span>
                                <span class="font-bold text-blue-700 font-mono">{{ $liveAnnualExempt }} {{ $currency }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
function switchTab(tabId) {
    document.querySelectorAll('.tab-pane').forEach(el => el.classList.add('hidden'));
    document.querySelectorAll('.tab-btn').forEach(el => {
        el.classList.remove('bg-[#1F2E4A]', 'text-white');
        el.classList.add('text-gray-600');
    });

    const activePane = document.getElementById('tab-' + tabId);
    const activeBtn = document.getElementById('tab-btn-' + tabId);
    if (activePane) activePane.classList.remove('hidden');
    if (activeBtn) {
        activeBtn.classList.add('bg-[#1F2E4A]', 'text-white');
        activeBtn.classList.remove('text-gray-600');
    }
}

function recalcEmpNet() {
    const basic = parseFloat(document.getElementById('basic_salary')?.value || '0') || 0;
    const allow = parseFloat(document.getElementById('allowances')?.value || '0') || 0;
    const ded = parseFloat(document.getElementById('deductions')?.value || '0') || 0;
    const netEl = document.getElementById('net_preview');
    if (netEl) {
        netEl.value = Math.max(0, basic + allow - ded).toFixed(3);
    }
}

function calcDailySalary() {
    const basic = parseFloat(document.getElementById('basic_salary').value) || 0;
    const daysInMonth = {{ json_encode((float) ($hrSettings->days_per_month ?? 30.4375)) }};
    const otMult = {{ json_encode(!empty($hrSettings->count_leave_day_as_overtime) ? 1.5 : 1.25) }};
    const daily = basic > 0 ? (basic / daysInMonth).toFixed(3) : '0.000';
    const hourly = daily > 0 ? (parseFloat(daily) / 8).toFixed(3) : '0.000';
    const overtime = hourly > 0 ? (parseFloat(hourly) * otMult).toFixed(3) : '0.000';

    document.getElementById('daily_salary').value = daily;
    document.getElementById('hourly_rate').value = hourly;
    document.getElementById('overtime_hourly_rate').value = overtime;
}
</script>
@endsection
