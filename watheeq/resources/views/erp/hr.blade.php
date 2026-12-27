@extends('layouts.app')

@section('title', 'الموارد البشرية (HR) | وثيق ERP')

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('نظام الموارد البشرية والرواتب') }}</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('الموارد البشرية') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('الموارد البشرية (HR): الموظفين، الرواتب، وساعات الدوام') }}</h1>
            <p class="text-xs text-gray-500">{{ t('بطاقات الموظفين، سندات الرواتب، اقتطاعات الضمان الاجتماعي الأردني، والإعفاءات الضريبية') }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('erp.hr.employee_editor') }}" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('+ بطاقة موظف جديدة') }}
            </a>
            <a href="{{ route('erp.hr.payroll') }}" class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('مسير الرواتب الشهري') }}
            </a>
            <a href="{{ route('erp.hr.employee_voucher', ['type' => 'payment']) }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] rounded-xl text-xs font-bold transition border border-slate-200">
                {{ t('+ سندات الموظفين المالية') }}
            </a>
            <a href="{{ route('erp.hr.leaves') }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] rounded-xl text-xs font-bold transition border border-slate-200">
                {{ t('إجازات الموظفين') }}
            </a>
            <a href="{{ route('erp.hr.settings') }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] rounded-xl text-xs font-bold transition border border-slate-200">
                {{ t('خصائص الدوام والإجازات') }}
            </a>
            <a href="{{ route('erp.hr.salary_editor') }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] rounded-xl text-xs font-bold transition border border-slate-200">
                {{ t('محطة تعديل راتب') }}
            </a>
            <a href="{{ route('erp.hr.tax_exempt') }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] rounded-xl text-xs font-bold transition border border-slate-200">
                {{ t('سند الإعفاءات') }}
            </a>
            <a href="{{ route('erp.hr.biometric') }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] rounded-xl text-xs font-bold transition border border-slate-200">
                {{ t('ساعة البصمة والحضور') }}
            </a>
            <a href="{{ route('erp.hr.termination') }}" class="px-3.5 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded-xl text-xs font-bold transition border border-rose-200">
                {{ t('إنهاء خدمة') }}
            </a>
        </div>
    </div>

    <!-- Quick KPIs -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('إجمالي الكادر النشط') }}</div>
            <div class="text-2xl font-black text-[#1F2E4A]">{{ $totalEmployees }} <span class="text-xs font-normal text-gray-600">{{ t('موظف') }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('مسجلين في الضمان الاجتماعي') }}</div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('فاتورة الرواتب الشهرية الصافية') }}</div>
            <div class="text-2xl font-black text-gray-900">{{ number_format($totalPayroll, 3) }} <span class="text-xs font-normal text-gray-600">{{ $tenant->currency ?? 'JOD' }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('شاملة البدلات بعد الاقتطاعات') }}</div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('مساهمة المنشأة في الضمان الاجتماعي') }}</div>
            @if($sscConfigured && $companySscShare !== null)
                <div class="text-2xl font-black text-emerald-600">{{ number_format($companySscShare, 3) }} <span class="text-xs font-normal text-gray-600">{{ $tenant->currency ?? 'JOD' }}</span></div>
                <div class="text-[11px] text-gray-400 mt-1">{{ t('حصة الموظف') }} {{ number_format($employeeSscShare, 3) }} {{ t('· الإجمالي المستحق') }} {{ number_format($totalSscLiability, 3) }}</div>
            @else
                <div class="text-sm font-bold text-amber-600">{{ t('النسب غير مضبوطة') }}</div>
                <div class="text-[11px] text-gray-400 mt-1"><a href="{{ route('erp.hr.payroll') }}" class="underline">{{ t('أدخل النسب المعتمدة من شاشة مسير الرواتب') }}</a></div>
            @endif
        </div>
    </div>

    <div class="flex">
        <a href="{{ route('erp.hr.payroll') }}" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm">{{ t('مسير الرواتب الشهري (معاينة / اعتماد / السجل)') }}</a>
    </div>

    <!-- 8 Master Modules of watheeq HR (مطابقة تماماً لفيديو وثيق الأصلي Frame 105) -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">

        <!-- Card 1: تعريفات -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('1. تعريفات') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('كادر') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <button type="button" onclick="document.getElementById('newEmpModal').classList.remove('hidden')" class="w-full text-start block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• بطاقة الموظف') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('+ جديد') }}</span>
                </button>
                <a href="#employeesTableSection" class="block p-1 rounded hover:bg-gray-50">{{ t('• طبيعة العمل والأقسام') }}</a>
                <a href="#employeesTableSection" class="block p-1 rounded hover:bg-gray-50">{{ t('• الدرجات الوظيفية والجنسية') }}</a>
                <a href="#employeesTableSection" class="block p-1 rounded hover:bg-gray-50">{{ t('• العهد والمخالفات والجزاءات') }}</a>
                <a href="{{ route('erp.customizer') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• المدن والقرى ومعلومات الشركة') }}</a>
            </div>
        </div>

        <!-- Card 2: تعريفات الدوام -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('2. تعريفات الدوام') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('ورديات') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.hr.settings') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• نظام وساعات الدوام') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('إعدادات') }}</span>
                </a>
                <a href="{{ route('erp.hr.settings') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• خصائص ضبط الدوام') }}</a>
                <a href="{{ route('erp.hr.leaves') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• إجازات الموظفين والعطل') }}</span>
                    <span class="text-[9px] text-amber-600 font-bold">{{ t('اعتماد') }}</span>
                </a>
            </div>
        </div>

        <!-- Card 3: سندات الرواتب -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('3. سندات الرواتب') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700">{{ t('رواتب') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.hr.salary_editor') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• تعديل راتب موظف') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('محطة عمل') }}</span>
                </a>
                <a href="{{ route('erp.hr.payroll') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• قيد إثبات راتب شهري') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('مسير') }}</span>
                </a>
                <a href="#employeesTableSection" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• قسيمة راتب (Pay Slip)') }}</span>
                    <span class="text-[9px] text-blue-600 font-bold">{{ t('طباعة') }}</span>
                </a>
            </div>
        </div>

        <!-- Card 4: سندات مالية -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('4. سندات مالية للموظفين') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('مستحقات') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'payment']) }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند المدفوعات والخصم') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('صرف') }}</span>
                </a>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'advance']) }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند سلفة على الراتب') }}</a>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'bonus']) }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند مكافأة وعمل إضافي') }}</a>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'housing']) }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند بدل سكن ومواصلات') }}</a>
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'dues_settlement']) }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند تسديد مستحقات') }}</a>
                <a href="{{ route('erp.cheques') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند تحويل من حساب البنك') }}</a>
            </div>
        </div>

        <!-- Card 5: تعريفات مالية -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('5. تعريفات مالية') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('اقتطاعات') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.hr.employee_voucher', ['type' => 'bonus']) }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• الخصومات والمكافآت') }}</a>
                <a href="{{ route('erp.hr.payroll') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• شرائح ضريبة الدخل') }}</a>
                <a href="{{ route('erp.hr.payroll') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• اشتراكات الضمان والتأمين الصحي') }}</a>
                <a href="{{ route('erp.accounts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• حسابات أصول وخصوم الميزانية') }}</a>
            </div>
        </div>

        <!-- Card 6: سندات الضريبة -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('6. سندات الضريبة') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('ضريبة') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.hr.tax_exempt') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند الإعفاءات الضريبية') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('محطة') }}</span>
                </a>
                <a href="{{ route('erp.hr.payroll') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند ترحيل الضريبة والرواتب') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('ترحيل') }}</span>
                </a>
            </div>
        </div>

        <!-- Card 7: سندات عامة -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('7. سندات عامة') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('خدمة') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.hr.termination') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• إنهاء خدمة وتصفية مستحقات موظف') }}</a>
                <a href="{{ route('erp.customizer') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• عمليات آلية ومصطلحات HR') }}</a>
            </div>
        </div>

        <!-- Card 8: ضبط الدوام -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('8. ضبط الدوام') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('بصمة') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.hr.biometric') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• قراءة ساعة البصمة التلقائية') }}</span>
                    <span class="text-[9px] text-indigo-600 font-bold">{{ t('بصمة') }}</span>
                </a>
                <a href="{{ route('erp.hr.biometric') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• تسجيل حضور وانصراف يدوي') }}</a>
                <a href="{{ route('erp.hr.settings') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• معالج التأخير والغياب اليومي') }}</a>
            </div>
        </div>

    </div>

    <!-- Active Employees Registry Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden" id="employeesTableSection">
        <div class="p-4 border-b border-gray-200 flex justify-between items-center bg-[#F8F9FA]">
            <h3 class="font-bold text-gray-900 text-sm">{{ t('سجل الكادر الوظيفي والرواتب الشهرية') }}</h3>
            <span class="text-xs text-gray-500 font-mono">{{ $employees->count() }} {{ t('موظف مسجل') }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-gray-50 border-b border-gray-200 text-gray-600">
                    <tr>
                        <th class="p-3">#</th>
                        <th class="p-3">{{ t('اسم الموظف') }}</th>
                        <th class="p-3">{{ t('الرقم الوطني') }}</th>
                        <th class="p-3">{{ t('القسم') }}</th>
                        <th class="p-3">{{ t('المسمى الوظيفي') }}</th>
                        <th class="p-3">{{ t('إجمالي الراتب (أساسي + بدلات)') }}</th>
                        <th class="p-3">{{ t('اقتطاع الضمان') }} ({{ rtrim(rtrim(number_format((float) ($sscEmployeeRate ?? 7.5), 2, '.', ''), '0'), '.') }}%)</th>
                        <th class="p-3">{{ t('صافي الراتب المستحق') }}</th>
                        <th class="p-3 text-center">{{ t('إجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($employees as $index => $emp)
                        @php
                            $basic = (float) ($emp->basic_salary ?? $emp->salary ?? 0);
                            $allow = (float) ($emp->allowances ?? 0);
                            $otherDed = (float) ($emp->deductions ?? 0);
                            $gross = $basic + $allow;
                            $empStatus = (string) ($emp->status ?? 'active');
                            $isActiveEmp = $empStatus === 'active';
                            $isOnLeaveEmp = $empStatus === 'on_leave';
                            $statusBadgeClass = $isActiveEmp
                                ? 'bg-emerald-50 text-emerald-700'
                                : ($isOnLeaveEmp ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-rose-50 text-rose-700');
                            $statusBadgeLabel = $isActiveEmp
                                ? t('نشط')
                                : ($isOnLeaveEmp ? t('في إجازة') : t('منتهي الخدمة'));
                            $calcLine = $payrollByEmployee[(int) $emp->id] ?? null;
                            if ($calcLine !== null) {
                                $deduction = (float) $calcLine['ssc_employee'];
                                $incomeTax = (float) ($calcLine['income_tax'] ?? 0);
                                $net = (float) $calcLine['net'];
                            } elseif (($sscEmployeeRate ?? null) !== null) {
                                $sscRawBase = ($sscIncludeAllowances ?? false) ? ($basic + $allow) : $basic;
                                $sscBase = ($sscCeiling ?? 0) > 0 ? min($sscRawBase, (float) $sscCeiling) : $sscRawBase;
                                $deduction = round($sscBase * ((float) $sscEmployeeRate / 100), 3);
                                $incomeTax = 0.0;
                                $net = round($gross - $deduction - $otherDed, 3);
                            } else {
                                $deduction = 0.0;
                                $incomeTax = 0.0;
                                $net = round($gross - $otherDed, 3);
                            }
                        @endphp
                        <tr class="hover:bg-gray-50 transition {{ $empStatus === 'terminated' ? 'opacity-60 bg-gray-50/50' : '' }}">
                            <td class="p-3 font-mono font-bold text-gray-400">{{ $index + 1 }}</td>
                            <td class="p-3 font-bold text-gray-900">
                                <span>{{ $emp->name }}</span>
                                <span class="ms-1 px-1.5 py-0.5 rounded text-[10px] font-bold {{ $statusBadgeClass }}">
                                    {{ $statusBadgeLabel }}
                                </span>
                            </td>
                            <td class="p-3 font-mono text-gray-600"><span dir="ltr" class="inline-block">{{ $emp->national_id }}</span></td>
                            <td class="p-3"><span class="px-2 py-0.5 rounded bg-gray-100 text-gray-700 font-bold text-[11px]">{{ $emp->department }}</span></td>
                            <td class="p-3 text-gray-700">{{ $emp->job_title ?? $emp->position ?? t('موظف') }}</td>
                            <td class="p-3 font-mono font-bold text-gray-900" title="{{ t('الأساسي') }} {{ number_format($basic, 3) }} + {{ t('بدلات') }} {{ number_format($allow, 3) }}">{{ number_format($gross, 3) }}</td>
                            <td class="p-3 font-mono text-red-600 font-semibold">{{ number_format($deduction, 3) }}</td>
                            <td class="p-3 font-mono font-black text-emerald-700" title="{{ t('إجمالي') }} {{ number_format($gross, 3) }} - {{ t('ضمان') }} {{ number_format($deduction, 3) }}{{ $otherDed > 0 ? ' - ' . t('خصومات') . ' ' . number_format($otherDed, 3) : '' }}{{ $incomeTax > 0 ? ' - ' . t('ضريبة') . ' ' . number_format($incomeTax, 3) : '' }}">{{ number_format($net, 3) }}</td>
                            <td class="p-3 text-center">
                                <div class="flex items-center justify-center gap-2 flex-wrap">
                                    <a href="{{ route('erp.hr.payslip', $emp->id) }}" target="_blank" class="px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg font-bold text-[11px] transition">{{ t('قسيمة راتب') }}</a>
                                    <a href="{{ route('erp.hr.employee_editor', $emp->id) }}" class="text-emerald-700 hover:underline font-bold text-[11px]">{{ t('تعديل البطاقة') }}</a>
                                    <a href="{{ route('erp.hr.salary_editor') }}" class="text-[#1F2E4A] hover:underline font-bold text-[11px]">{{ t('تعديل الراتب') }}</a>
                                    @if($empStatus !== 'terminated')
                                        <form method="POST" action="{{ route('erp.hr.employees.deactivate', $emp->id) }}" class="inline m-0" onsubmit="return confirm('{{ t('هل أنت متأكد من إيقاف هذا الموظف؟') }}')">
                                            @csrf
                                            <button type="submit" class="text-rose-600 hover:underline font-bold text-[11px]">{{ t('إيقاف') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="p-6 text-center text-gray-400">{{ t('لا يوجد موظفين مسجلين حالياً.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal to Add Employee -->
    <div id="newEmpModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-5 space-y-4 shadow-2xl border border-gray-200">
            <div class="flex justify-between items-center border-b pb-2">
                <h3 class="font-black text-[#1F2E4A] text-base">{{ t('إضافة موظف جديد للكادر') }}</h3>
                <button type="button" onclick="document.getElementById('newEmpModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 font-bold text-lg">✕</button>
            </div>
            <form method="POST" action="{{ route('erp.hr.store') }}" class="space-y-3 text-xs">
                @csrf
                <input type="hidden" name="status" value="active">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('الرقم الوظيفي:') }}</label>
                        <input type="text" name="emp_code" value="{{ old('emp_code', $nextEmpCode ?? 'EMP-101') }}" required class="w-full border rounded px-3 py-1.5 font-mono font-bold">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-gray-700 mb-1">{{ t('اسم الموظف الرباعي:') }}</label>
                        <input type="text" name="name" value="{{ old('name') }}" required placeholder="{{ t('الاسم الكامل') }}" class="w-full border rounded px-3 py-1.5 font-bold">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('الرقم الوطني:') }}</label>
                        <input type="text" name="national_id" value="{{ old('national_id') }}" placeholder="{{ t('10 أرقام') }}" class="w-full border rounded px-3 py-1.5 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('رقم الهاتف:') }}</label>
                        <input type="text" name="phone" value="{{ old('phone') }}" placeholder="079..." class="w-full border rounded px-3 py-1.5 font-mono">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('القسم:') }}</label>
                        <select name="department" class="w-full border rounded px-3 py-1.5 font-bold">
                            <option value="الإدارة العامة">{{ t('الإدارة العامة') }}</option>
                            <option value="المالية والمحاسبة">{{ t('المالية والمحاسبة') }}</option>
                            <option value="المبيعات والتسويق">{{ t('المبيعات والتسويق') }}</option>
                            <option value="المستودعات واللوجستيات">{{ t('المستودعات واللوجستيات') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('المسمى الوظيفي:') }}</label>
                        <input type="text" name="job_title" value="{{ old('job_title') }}" required placeholder="{{ t('محاسب، بائع...') }}" class="w-full border rounded px-3 py-1.5">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('الراتب الأساسي:') }}</label>
                        <input type="number" step="0.001" min="0" name="basic_salary" value="{{ old('basic_salary') }}" required placeholder="700.000" class="w-full border rounded px-3 py-1.5 font-mono font-bold">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ التعيين:') }}</label>
                        <input type="date" name="hire_date" value="{{ old('hire_date', date('Y-m-d')) }}" required class="w-full border rounded px-3 py-1.5 font-mono">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('البدلات والعلاوات الشهرية:') }}</label>
                        <input type="number" step="0.001" min="0" name="allowances" value="{{ old('allowances', '0.000') }}" placeholder="0.000" class="w-full border rounded px-3 py-1.5 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('استقطاعات ثابتة:') }}</label>
                        <input type="number" step="0.001" min="0" name="deductions" value="{{ old('deductions', '0.000') }}" placeholder="0.000" class="w-full border rounded px-3 py-1.5 font-mono">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t">
                    <button type="button" onclick="document.getElementById('newEmpModal').classList.add('hidden')" class="px-4 py-2 border rounded font-bold text-gray-600">{{ t('إلغاء') }}</button>
                    <button type="submit" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold">{{ t('حفظ الموظف') }}</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection

