@extends('layouts.app')

@section('title', t('تسليم العهدة وورديات الكاشير | وثيق POS'))

@section('content')
<div class="space-y-6 min-w-0" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('الخزينة والكاشير') }}</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('تسليم العهدة والورديات') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('إقفال وردية الكاشير ومطابقة الصندوق الفعلي') }}</h1>
            <p class="text-xs text-gray-500">{{ t('جرد النقدية المستلمة، مقارنة المبيعات المتوقعة، واحتساب فروقات العهدة (عجز / زيادة)') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($currentShift)
                <button type="button" onclick="document.getElementById('closeShiftModal').classList.remove('hidden')" class="px-4 py-2 bg-rose-700 hover:bg-rose-800 text-white rounded-xl text-xs font-bold transition shadow-sm">
                    {{ t('إقفال وتسليم الوردية (Z-Report)') }}
                </button>
                <a href="{{ route('erp.pos.shifts.zreport', $currentShift->id) }}" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                    {{ t('معاينة Z-Report') }}
                </a>
            @else
                <button type="button" onclick="document.getElementById('openShiftModal').classList.remove('hidden')" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm">
                    {{ t('+ فتح وردية كاشير جديدة') }}
                </button>
            @endif
            <button type="button" onclick="watheeqPrint('printableA4Area', 'a4')" class="px-4 py-2 border border-gray-300 hover:bg-gray-50 text-gray-700 rounded-xl text-xs font-bold transition">
                {{ t('طباعة تقرير الإقفال (A4)') }}
            </button>
        </div>
    </div>

    <!-- Active Shift Status Card -->
    @if($currentShift)
        <div class="bg-gradient-to-r from-[#1F2E4A] to-[#243b2a] text-white p-6 rounded-2xl shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 border-b border-white/20 pb-3">
                <div class="min-w-0">
                    <span class="text-xs text-[#CED4DA] font-bold block">{{ t('الوردية المفتوحة حالياً') }}</span>
                    <h2 class="text-lg font-black break-words">{{ $currentShift->shift_no }} {{ t('- الكاشير:') }} {{ $currentShift->cashier_name }}</h2>
                </div>
                <div class="bg-white/20 px-3 py-1 rounded-lg text-xs font-bold font-mono">
                    {{ t('وقت الفتح:') }} {{ $currentShift->opened_at }}
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
                <div>
                    <span class="text-gray-300 block">{{ t('رصيد بداية الوردية (العهدة):') }}</span>
                    <span class="text-lg font-black font-mono">{{ number_format((float) $currentShift->opening_cash, 3) }} {{ $tenant->currency ?? 'JOD' }}</span>
                </div>
                <div>
                    <span class="text-gray-300 block">{{ t('مبيعات نقدية (كاش):') }}</span>
                    <span class="text-lg font-black font-mono text-emerald-300">{{ number_format((float) $currentShift->cash_sales, 3) }} {{ $tenant->currency ?? 'JOD' }}</span>
                </div>
                <div>
                    <span class="text-gray-300 block">{{ t('مبيعات بطاقات (فيزا):') }}</span>
                    <span class="text-lg font-black font-mono text-blue-300">{{ number_format((float) $currentShift->card_sales, 3) }} {{ $tenant->currency ?? 'JOD' }}</span>
                </div>
                <div>
                    <span class="text-gray-300 block">{{ t('المبلغ المتوقع في الدرج:') }}</span>
                    <span class="text-lg font-black font-mono text-[#CED4DA]">{{ number_format((float) $currentShift->expected_cash, 3) }} {{ $tenant->currency ?? 'JOD' }}</span>
                </div>
            </div>
        </div>
    @endif

    <!-- Shifts History Table -->
    <div id="printableA4Area" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-200 bg-gray-50/70 flex justify-between items-center gap-2">
            <h2 class="text-sm font-black text-gray-800">{{ t('سجل ورديات الكاشير وتسليم العهدة') }}</h2>
            <span class="text-xs text-gray-500 font-mono">{{ t('العدد:') }} {{ count($shifts) }}</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead>
                    <tr class="bg-gray-100/80 text-gray-600 border-b border-gray-200 font-bold">
                        <th class="py-3 px-4">{{ t('رقم الوردية') }}</th>
                        <th class="py-3 px-4">{{ t('اسم الكاشير') }}</th>
                        <th class="py-3 px-4">{{ t('وقت البدء') }}</th>
                        <th class="py-3 px-4">{{ t('وقت الإقفال') }}</th>
                        <th class="py-3 px-4 text-end font-mono">{{ t('عهدة البداية') }}</th>
                        <th class="py-3 px-4 text-end font-mono">{{ t('مبيعات الكاش') }}</th>
                        <th class="py-3 px-4 text-end font-mono">{{ t('المتوقع') }}</th>
                        <th class="py-3 px-4 text-end font-mono">{{ t('الفعلي بالدرج') }}</th>
                        <th class="py-3 px-4 text-end font-mono">{{ t('الفارق') }}</th>
                        <th class="py-3 px-4 text-center">{{ t('الحالة') }}</th>
                        <th class="py-3 px-4 text-center no-print">{{ t('تقرير Z-Report') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($shifts as $s)
                        @php
                            $sVariance = $s->difference ?? ($s->variance ?? null);
                            $sIsClosed = $s->closed_at !== null || ($s->status ?? '') === 'closed';
                            $sActualText = $s->actual_cash !== null ? number_format((float) $s->actual_cash, 3) : '-';
                            $sVarianceText = ($sIsClosed && $sVariance !== null) ? number_format((float) $sVariance, 3) : '-';
                            $sVarianceVal = $sVariance !== null ? (float) $sVariance : 0.0;
                        @endphp
                        <tr class="hover:bg-gray-50/80 transition">
                            <td class="py-3 px-4 font-mono font-bold text-[#1F2E4A]">{{ $s->shift_no }}</td>
                            <td class="py-3 px-4 font-bold text-gray-900">{{ $s->cashier_name }}</td>
                            <td class="py-3 px-4 font-mono text-gray-600">{{ $s->opened_at }}</td>
                            <td class="py-3 px-4 font-mono text-gray-600">{{ $s->closed_at ?? t('قيد العمل') }}</td>
                            <td class="py-3 px-4 text-end font-mono">{{ number_format((float) $s->opening_cash, 3) }}</td>
                            <td class="py-3 px-4 text-end font-mono text-emerald-600 font-bold">{{ number_format((float) $s->cash_sales, 3) }}</td>
                            <td class="py-3 px-4 text-end font-mono font-bold text-gray-800">{{ number_format((float) $s->expected_cash, 3) }}</td>
                            <td class="py-3 px-4 text-end font-mono font-bold">{{ $sActualText }}</td>
                            <td class="py-3 px-4 text-end font-mono font-bold {{ $sVarianceVal < 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                                {{ $sVarianceText }}
                            </td>
                            <td class="py-3 px-4 text-center">
                                @if($s->status === 'open')
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 text-emerald-800">{{ t('مفتوحة') }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-gray-100 text-gray-800">{{ t('مقفلة ومطابقة') }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center no-print">
                                <a href="{{ route('erp.pos.shifts.zreport', $s->id) }}" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-[#1F2E4A] hover:bg-[#343A40] text-white text-[10px] font-bold transition shadow-sm">
                                    {{ t('طباعة Z-Report') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="py-8 text-center text-gray-400">{{ t('لا توجد ورديات مسجلة.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- Modal: Close Shift -->
@if($currentShift)
<div id="closeShiftModal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-gray-200" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-3 mb-4">
            <h3 class="text-base font-black text-gray-800">{{ t('إقفال الوردية وجرد النقدية الفعلي') }}</h3>
            <button type="button" onclick="document.getElementById('closeShiftModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 font-bold text-sm">{{ t('إغلاق [x]') }}</button>
        </div>

        <form method="POST" action="{{ route('erp.pos.shifts.close') }}" class="space-y-3 text-xs">
            @csrf
            <div class="bg-gray-50 p-3 rounded-xl border space-y-1">
                <div class="flex justify-between">
                    <span class="text-gray-500">{{ t('المبلغ المتوقع في الصندوق:') }}</span>
                    <span class="font-bold font-mono">{{ number_format((float) $currentShift->expected_cash, 3) }} {{ $tenant->currency ?? 'JOD' }}</span>
                </div>
            </div>

            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('المبلغ الفعلي المعدود في الصندوق (الكاش)') }}</label>
                <input type="number" step="0.001" name="actual_cash" required placeholder="0.000" class="w-full border rounded-lg p-2 font-mono font-black text-base text-[#1F2E4A]">
            </div>

            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('ملاحظات الإقفال وفروقات الجرد') }}</label>
                <textarea name="notes" rows="2" placeholder="{{ t('ملاحظات إضافية...') }}" class="w-full border rounded-lg p-2"></textarea>
            </div>

            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('closeShiftModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl font-bold">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 bg-rose-700 hover:bg-rose-800 text-white rounded-xl font-bold">{{ t('تأكيد الإقفال وترحيل العهدة') }}</button>
            </div>
        </form>
    </div>
</div>
@endif
<!-- Modal: Open Shift -->
<div id="openShiftModal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-gray-200" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-3 mb-4">
            <h3 class="text-base font-black text-gray-800">{{ t('فتح وردية كاشير جديدة واستلام العهدة') }}</h3>
            <button type="button" onclick="document.getElementById('openShiftModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 font-bold text-sm">{{ t('إغلاق [x]') }}</button>
        </div>

        <form method="POST" action="{{ route('erp.pos.shifts.open') }}" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('المبلغ الافتتاحي في الدرج (العهدة النقدية كاش)') }}</label>
                <input type="number" step="0.001" name="opening_balance" required value="50.000" class="w-full border rounded-lg p-2 font-mono font-black text-base text-[#1F2E4A]">
            </div>

            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('ملاحظات فتح الوردية') }}</label>
                <textarea name="notes" rows="2" placeholder="{{ t('ملاحظات إضافية...') }}" class="w-full border rounded-lg p-2"></textarea>
            </div>

            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('openShiftModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl font-bold">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold">{{ t('تأكيد بدء الوردية') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection


