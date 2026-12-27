@extends('layouts.app')

@section('title', t('قسيمة الراتب الرسمية | وثيق ERP'))

@section('content')
@php $currency = $tenant->currency ?? 'JOD'; @endphp
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-4 rounded-xl border shadow-sm flex flex-wrap justify-between items-center gap-2 no-print">
        <div class="flex items-center gap-2 flex-wrap">
            <span class="font-bold text-gray-800 text-sm">{{ t('قسيمة راتب موظف:') }}</span>
            <span class="font-black text-[#1F2E4A]">{{ $employee->name }}</span>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <form method="GET" class="inline-flex items-center gap-1">
                <input type="month" name="month" value="{{ $month }}" class="p-1.5 border rounded-lg text-xs font-mono">
                <button type="submit" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 rounded-lg font-bold border">{{ t('تحديث') }}</button>
            </form>
            <button type="button" onclick="window.print()" class="px-4 py-1.5 bg-[#1F2E4A] text-white rounded-lg font-bold shadow-sm">{{ t('طباعة القسيمة (A4)') }}</button>
            <a href="{{ route('erp.hr') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-bold border">{{ t('رجوع') }}</a>
        </div>
    </div>

    <div class="bg-white rounded-2xl border shadow-sm p-8 max-w-3xl mx-auto space-y-5">
        <div class="border-b-2 border-[#1F2E4A] pb-4 flex justify-between items-start">
            <div>
                <h1 class="text-xl font-black text-[#1F2E4A]">{{ app()->getLocale() === 'en' && !empty($tenant->name_en) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال')) }}</h1>
                <p class="text-[11px] text-gray-500">{{ t('الرقم الضريبي:') }} <span class="font-mono font-bold">{{ $tenant->tax_number ?? '-' }}</span></p>
            </div>
            <div class="text-center">
                <span class="px-3 py-1 bg-[#1F2E4A] text-white font-bold rounded text-xs block">{{ t('قسيمة راتب رسمية (Official Payslip)') }}</span>
                <span class="font-mono text-xs font-bold text-gray-700 block mt-1">{{ t('عن شهر:') }} <span dir="ltr" class="inline-block">{{ $month }}</span></span>
                @if($isPostedSnapshot ?? false)
                    <span class="inline-block mt-1 px-2 py-0.5 bg-emerald-100 text-emerald-800 border border-emerald-200 rounded text-[10px] font-bold">{{ t('مسير رواتب مرحّل') }}</span>
                @elseif(isset($sscConfigured) && !$sscConfigured)
                    <span class="inline-block mt-1 px-2 py-0.5 bg-amber-100 text-amber-800 border border-amber-200 rounded text-[10px] font-bold">{{ t('نسب الضمان غير مضبوطة لهذا الشهر') }}</span>
                @endif
            </div>
        </div>

        <div class="bg-gray-50 rounded-xl border p-4 grid grid-cols-2 md:grid-cols-3 gap-3 text-xs">
            <div><span class="text-gray-400 block text-[10px]">{{ t('الاسم الكامل') }}</span><strong class="text-gray-900">{{ $employee->name }}</strong></div>
            <div><span class="text-gray-400 block text-[10px]">{{ t('الرقم الوظيفي') }}</span><strong class="font-mono"><span dir="ltr" class="inline-block">{{ $employee->emp_code }}</span></strong></div>
            <div><span class="text-gray-400 block text-[10px]">{{ t('الرقم الوطني') }}</span><strong class="font-mono"><span dir="ltr" class="inline-block">{{ $employee->national_id ?? '—' }}</span></strong></div>
            <div><span class="text-gray-400 block text-[10px]">{{ t('المسمى الوظيفي') }}</span><strong>{{ $employee->job_title }}</strong></div>
            <div><span class="text-gray-400 block text-[10px]">{{ t('القسم') }}</span><strong>{{ $employee->department }}</strong></div>
            <div><span class="text-gray-400 block text-[10px]">{{ t('تاريخ التعيين') }}</span><strong class="font-mono"><span dir="ltr" class="inline-block">{{ $employee->hire_date }}</span></strong></div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="border rounded-xl overflow-hidden">
                <div class="bg-emerald-800 text-white px-3 py-2 font-bold">{{ t('الاستحقاقات (Earnings)') }}</div>
                <div class="p-3 space-y-2">
                    <div class="flex justify-between"><span>{{ t('الراتب الأساسي') }}</span><span class="font-mono font-bold">{{ number_format($basic, 3) }} {{ $currency }}</span></div>
                    <div class="flex justify-between"><span>{{ t('العلاوات والبدلات') }}</span><span class="font-mono font-bold">{{ number_format($allowances, 3) }} {{ $currency }}</span></div>
                    <div class="border-t pt-2 flex justify-between font-black text-emerald-900"><span>{{ t('إجمالي الراتب (Gross)') }}</span><span class="font-mono">{{ number_format($gross, 3) }} {{ $currency }}</span></div>
                </div>
            </div>

            <div class="border rounded-xl overflow-hidden">
                <div class="bg-rose-800 text-white px-3 py-2 font-bold">{{ t('الاقتطاعات (Deductions)') }}</div>
                <div class="p-3 space-y-2">
                    <div class="flex justify-between"><span>{{ t('اقتطاع الضمان الاجتماعي') }} ({{ $empSscPct }}%)</span><span class="font-mono font-bold">{{ number_format($empSsc, 3) }} {{ $currency }}</span></div>
                    @if(($incomeTax ?? 0) > 0)
                        <div class="flex justify-between"><span>{{ t('ضريبة دخل') }}</span><span class="font-mono font-bold">{{ number_format((float) $incomeTax, 3) }} {{ $currency }}</span></div>
                    @endif
                    <div class="flex justify-between"><span>{{ t('خصومات وسلف أخرى') }}</span><span class="font-mono font-bold">{{ number_format($otherDed, 3) }} {{ $currency }}</span></div>
                    <div class="border-t pt-2 flex justify-between font-black text-rose-900"><span>{{ t('إجمالي الاقتطاعات') }}</span><span class="font-mono">{{ number_format($empSsc + (float) ($incomeTax ?? 0) + $otherDed, 3) }} {{ $currency }}</span></div>
                </div>
            </div>
        </div>

        <div class="bg-[#1F2E4A] text-white rounded-xl p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2">
            <div>
                <span class="text-[11px] text-white/75 block">{{ t('صافي الراتب المستحق للصرف (Net Salary Payable)') }}</span>
                <span class="text-xs font-bold text-amber-300">{{ $amountInWords }}</span>
            </div>
            <div class="text-2xl font-black font-mono"><span dir="ltr" class="inline-block">{{ number_format($netPay, 3) }}</span> {{ $currency }}</div>
        </div>

        <div class="bg-blue-50/70 border border-blue-200 rounded-lg p-3 text-[11px] text-blue-900 flex justify-between">
            <span>{{ t('مساهمة المنشأة في الضمان الاجتماعي (إفصاح غير مقتطع من الموظف):') }} ({{ $erSscPct }}%)</span>
            <strong class="font-mono">{{ number_format($erSsc, 3) }} {{ $currency }}</strong>
        </div>

        <div class="grid grid-cols-2 gap-6 pt-6 text-center text-[11px] text-gray-600">
            <div>
                <div class="font-bold mb-8">{{ t('توقيع شؤون الموظفين / المدير المالي') }}</div>
                <div class="border-t border-dashed border-gray-400 pt-1">{{ t('الاسم والتوقيع') }}</div>
            </div>
            <div>
                <div class="font-bold mb-8">{{ t('توقيع الموظف بالاستلام') }}</div>
                <div class="border-t border-dashed border-gray-400 pt-1">{{ $employee->name }}</div>
            </div>
        </div>
    </div>
</div>
@endsection
