@extends('layouts.app')

@section('title', 'كشف فواتير وحركات نقاط البيع POS | وثيق ERP')

@section('content')
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Top Ribbon & Filter Header (Hesabate POS Frame 42) -->
    <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
        <div class="flex items-center gap-2">
            <span class="text-sm font-black text-gray-800">{{ t('كشف فواتير نقاط البيع (POS Invoices Report)') }}</span>
            <span class="bg-[#1F2E4A] text-white text-[11px] px-2 py-0.5 rounded font-black">{{ t('وثيق POS') }}</span>
        </div>
        <div class="flex items-center gap-1.5 flex-wrap">
            <button type="button" onclick="window.print()" class="px-3.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                {{ t('طباعة الكشف') }}
            </button>
            <a href="{{ route('erp.pos') }}" class="px-3.5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold transition shadow-sm">
                {{ t('نقطة البيع POS') }}
            </a>
        </div>
    </div>

    <!-- Real GET Filter Form -->
    <form method="GET" action="{{ route('erp.pos.reports') }}" class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3 no-print">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('من تاريخ:') }}</label>
                <input type="date" name="from" value="{{ $from ?? date('Y-m-01') }}" class="w-full border rounded px-2.5 py-1">
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('إلى تاريخ:') }}</label>
                <input type="date" name="to" value="{{ $to ?? date('Y-m-d') }}" class="w-full border rounded px-2.5 py-1">
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('طريقة الدفع:') }}</label>
                <select name="payment_method" class="w-full border rounded px-2 py-1 font-bold">
                    <option value="all" {{ ($paymentMethod ?? 'all') === 'all' ? 'selected' : '' }}>{{ t('الكل (نقدي، ذمم، بطاقات)') }}</option>
                    <option value="cash" {{ ($paymentMethod ?? '') === 'cash' ? 'selected' : '' }}>{{ t('نقدي') }}</option>
                    <option value="card" {{ ($paymentMethod ?? '') === 'card' ? 'selected' : '' }}>{{ t('بطاقات ائتمان') }}</option>
                    <option value="credit" {{ ($paymentMethod ?? '') === 'credit' ? 'selected' : '' }}>{{ t('ذمم') }}</option>
                </select>
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('حالة الفاتورة:') }}</label>
                <select name="status" class="w-full border rounded px-2 py-1">
                    <option value="all" {{ ($status ?? 'all') === 'all' ? 'selected' : '' }}>{{ t('الكل') }}</option>
                    <option value="completed" {{ ($status ?? '') === 'completed' ? 'selected' : '' }}>{{ t('مسددة بالكامل') }}</option>
                    <option value="unpaid" {{ ($status ?? '') === 'unpaid' ? 'selected' : '' }}>{{ t('معلقة / ذمم') }}</option>
                </select>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-gray-100">
            <div class="flex flex-wrap items-center gap-4 text-[11px] font-bold">
                <span class="text-gray-600">{{ t('عدد الفواتير:') }} <strong class="font-mono text-[#1F2E4A]">{{ $summary['count'] ?? count($invoices) }}</strong></span>
                <span class="text-emerald-700">{{ t('إجمالي المبيعات:') }} <strong class="font-mono">{{ number_format((float) ($summary['grand'] ?? 0), 3) }} {{ $tenant->currency ?? 'JOD' }}</strong></span>
            </div>
            <button type="submit" class="px-6 py-1.5 bg-[#1F2E4A] text-white font-bold rounded shadow-sm hover:bg-[#343A40] transition">
                {{ t('تطبيق الفلتر') }}
            </button>
        </div>
    </form>

    <!-- Data Grid Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="w-full border-collapse border border-gray-200 text-right text-xs">
            <thead>
                <tr class="bg-gray-100 text-gray-700 font-bold">
                    <th class="p-2.5 border">{{ t('رقم الفاتورة') }}</th>
                    <th class="p-2.5 border">{{ t('التاريخ والوقت') }}</th>
                    <th class="p-2.5 border">{{ t('نقطة البيع (Terminal)') }}</th>
                    <th class="p-2.5 border">{{ t('الكاشير') }}</th>
                    <th class="p-2.5 border">{{ t('العميل / الطاولة') }}</th>
                    <th class="p-2.5 border">{{ t('طريقة الدفع') }}</th>
                    <th class="p-2.5 border">{{ t('الصافي') }}</th>
                    <th class="p-2.5 border">{{ t('الضريبة 16%') }}</th>
                    <th class="p-2.5 border">{{ t('الإجمالي') }}</th>
                    <th class="p-2.5 border text-center">{{ t('الحالة') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse($invoices as $inv)
                    @php
                        $isPaidPos = ($inv->status ?? '') === 'paid' || in_array((string) ($inv->payment_method ?? ''), ['cash', 'card'], true);
                        $pmLabel = match ((string) ($inv->payment_method ?? 'cash')) {
                            'cash' => t('نقدي'),
                            'card' => t('بطاقة'),
                            'credit' => t('ذمم'),
                            default => $inv->payment_method,
                        };
                    @endphp
                    <tr class="hover:bg-gray-50 transition">
                        <td class="p-2.5 border font-bold text-[#1F2E4A]">{{ $inv->invoice_no }}</td>
                        <td class="p-2.5 border text-gray-600 font-mono">{{ $inv->date ?? date('Y-m-d') }}</td>
                        <td class="p-2.5 border font-mono">{{ str_starts_with((string) $inv->invoice_no, 'POS') ? 'POS-01' : t('فوترة مباشرة') }}</td>
                        <td class="p-2.5 border font-bold">{{ $currentUser->name ?? t('المشرف') }}</td>
                        <td class="p-2.5 border">{{ $inv->contact_name ?? t('عميل نقدي') }}</td>
                        <td class="p-2.5 border font-bold">{{ $pmLabel }}</td>
                        <td class="p-2.5 border font-mono">{{ number_format($inv->subtotal ?? 0, 3) }}</td>
                        <td class="p-2.5 border font-mono text-emerald-700">{{ number_format($inv->tax_total ?? 0, 3) }}</td>
                        <td class="p-2.5 border font-mono font-black text-gray-900">{{ number_format($inv->grand_total ?? 0, 3) }} {{ $tenant->currency ?? 'JOD' }}</td>
                        <td class="p-2.5 border text-center">
                            @if($isPaidPos)
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('مسددة') }}</span>
                            @else
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">{{ t('ذمم / غير مسددة') }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="p-8 text-center text-gray-400">{{ t('لا توجد حركات فواتير معلقة حتى الآن') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
