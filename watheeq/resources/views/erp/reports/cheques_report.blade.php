@extends('layouts.app')

@section('title', t('كشف حركات الشيكات الواردة والصادرة | وثيق ERP'))

@section('content')
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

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

    <!-- Filter Matrix (طابق شاشة حساباتي Frame 35) -->
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('نوع الشيك:') }}</label>
                <select class="w-full border rounded px-2 py-1 font-bold bg-yellow-50">
                    <option value="all">{{ t('كافة الشيكات (واردة وصادرة)') }}</option>
                    <option value="inbound">{{ t('شيكات واردة (قبض)') }}</option>
                    <option value="outbound">{{ t('شيكات صادرة (دفع)') }}</option>
                </select>
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('حالة الشيك في البنك:') }}</label>
                <select class="w-full border rounded px-2 py-1 font-bold">
                    <option value="all">{{ t('الكل') }}</option>
                    <option value="portfolio">{{ t('في المحفظة / برسم التحصيل') }}</option>
                    <option value="cleared">{{ t('محصل ومودع في الحساب') }}</option>
                    <option value="bounced">{{ t('مرجع / مرفوض') }}</option>
                    <option value="endorsed">{{ t('مجير لطرف ثالث') }}</option>
                </select>
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('البنك المسحوب عليه:') }}</label>
                <input type="text" placeholder="{{ t('البنك العربي، بنك الإسكان...') }}" class="w-full border rounded px-2.5 py-1">
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('تاريخ الاستحقاق:') }}</label>
                <div class="flex gap-1">
                    <input type="date" value="{{ date('Y-m-01') }}" class="w-1/2 border rounded px-1.5 py-1">
                    <input type="date" value="{{ date('Y-m-d', strtotime('+3 months')) }}" class="w-1/2 border rounded px-1.5 py-1">
                </div>
            </div>
        </div>

        <div class="pt-2 border-t border-gray-100 flex items-center justify-between">
            <label class="flex items-center gap-1.5 cursor-pointer font-bold text-gray-700">
                <input type="checkbox" checked class="w-4 h-4 text-[#1F2E4A] rounded">
                <span>{{ t('احتساب الرصيد الإجمالي للشيكات القائمة') }}</span>
            </label>
            <button type="button" class="px-6 py-1.5 bg-[#1F2E4A] text-white font-bold rounded shadow-sm hover:bg-[#343A40] transition">
                {{ t('تطبيق الفلتر') }}
            </button>
        </div>
    </div>

    <!-- Cheques Grid Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
        <table class="w-full border-collapse border border-gray-200 text-right text-xs">
            <thead>
                <tr class="bg-[#1F2E4A] text-white">
                    <th class="p-2 border">{{ t('رقم الشيك') }}</th>
                    <th class="p-2 border">{{ t('تاريخ الاستحقاق') }}</th>
                    <th class="p-2 border">{{ t('البنك') }}</th>
                    <th class="p-2 border">{{ t('الساحب / المستفيد') }}</th>
                    <th class="p-2 border">{{ t('المبلغ') }}</th>
                    <th class="p-2 border">{{ t('العملة') }}</th>
                    <th class="p-2 border">{{ t('الحالة') }}</th>
                    <th class="p-2 border">{{ t('ملاحظات') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 font-mono">
                @forelse($cheques as $chk)
                    <tr>
                        <td class="p-2 border font-bold">{{ $chk->cheque_no }}</td>
                        <td class="p-2 border font-sans">{{ $chk->due_date }}</td>
                        <td class="p-2 border font-sans">{{ $chk->bank_name }}</td>
                        <td class="p-2 border font-sans font-bold">{{ t('عميل تجاري') }}</td>
                        <td class="p-2 border font-bold text-[#1F2E4A]">{{ number_format($chk->amount, 3) }}</td>
                        <td class="p-2 border font-sans">{{ $chk->currency }}</td>
                        <td class="p-2 border font-sans">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">{{ t('برسم التحصيل') }}</span>
                        </td>
                        <td class="p-2 border font-sans text-gray-500">{{ t('دفعة فاتورة') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="p-6 text-center text-gray-400 font-sans">{{ t('لا توجد شيكات مسجلة مطابقة للبحث') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
