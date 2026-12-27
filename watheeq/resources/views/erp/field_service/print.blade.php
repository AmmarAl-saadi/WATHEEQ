@extends('layouts.app')

@section('title', t('طباعة أمر الخدمة الميدانية | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
    $companyDisplayName = ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
    $serviceTypeLabels = [
        'maintenance' => t('صيانة دورية'),
        'installation' => t('تركيب وتشغيل'),
        'repair' => t('إصلاح طارئ'),
    ];
    $statusLabels = [
        'scheduled' => t('مجدول'),
        'in_progress' => t('قيد التنفيذ'),
        'completed' => t('مكتمل'),
        'cancelled' => t('ملغي'),
    ];
@endphp
<div class="space-y-4 font-sans text-xs" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-2 no-print">
        <div class="flex items-center gap-3">
            <span class="font-bold text-gray-800 text-sm">{{ t('أمر عمل الخدمة الميدانية') }}</span>
            <span class="font-mono font-bold text-base text-[#1F2E4A]">{{ $order->order_no }}</span>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" onclick="watheeqPrint('printableA4Area', 'a4')" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg font-bold shadow-sm transition">
                {{ t('طباعة (A4)') }}
            </button>
            <a href="{{ route('erp.field_service') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-bold border transition">
                {{ t('رجوع إلى الخدمة الميدانية') }}
            </a>
        </div>
    </div>

    <div id="printableA4Area" class="bg-white text-gray-900 border border-gray-300 shadow-sm p-6 max-w-3xl mx-auto space-y-5" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex flex-wrap justify-between items-start gap-4 border-b-2 border-[#1F2E4A] pb-4">
            <div>
                <h1 class="text-lg font-black text-[#1F2E4A]">{{ $companyDisplayName }}</h1>
                @if(!empty($tenant->tax_number))
                    <div class="text-[11px] font-mono text-gray-600">{{ t('الرقم الضريبي:') }} {{ $tenant->tax_number }}</div>
                @endif
                @if(!empty($tenant->phone))
                    <div class="text-[11px] font-mono text-gray-600">{{ t('هاتف:') }} {{ $tenant->phone }}</div>
                @endif
            </div>
            <div class="text-end">
                <div class="text-base font-black text-[#1F2E4A]">{{ t('أمر عمل الخدمة الميدانية') }}</div>
                <div class="text-sm font-mono font-bold text-gray-700 mt-1"><span class="bidi-ltr">{{ $order->order_no }}</span></div>
                <div class="text-[11px] text-gray-500 font-mono">{{ t('تاريخ الطباعة:') }} <span class="bidi-ltr">{{ date('Y-m-d H:i') }}</span></div>
            </div>
        </div>

        <table class="w-full text-start border-collapse border border-gray-300 text-xs">
            <tbody>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 w-1/3 text-start">{{ t('رقم الأمر') }}</th>
                    <td class="p-2.5 border border-gray-300 font-mono font-bold"><span class="bidi-ltr">{{ $order->order_no }}</span></td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('العميل') }}</th>
                    <td class="p-2.5 border border-gray-300 font-bold">{{ $order->customer_name }}</td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('الفني المسؤول') }}</th>
                    <td class="p-2.5 border border-gray-300">{{ $order->technician_name ?? '—' }}</td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('نوع الخدمة') }}</th>
                    <td class="p-2.5 border border-gray-300">{{ $serviceTypeLabels[$order->service_type] ?? $order->service_type }}</td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('التاريخ المجدول') }}</th>
                    <td class="p-2.5 border border-gray-300 font-mono"><span class="bidi-ltr">{{ $order->scheduled_date ?? '—' }}</span></td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('الحالة') }}</th>
                    <td class="p-2.5 border border-gray-300 font-bold">{{ $statusLabels[$order->status] ?? $order->status }}</td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('رسوم الخدمة') }}</th>
                    <td class="p-2.5 border border-gray-300 font-mono font-black text-emerald-700"><span class="bidi-ltr">{{ number_format((float) $order->service_fee, 3) }} {{ $currency }}</span></td>
                </tr>
            </tbody>
        </table>

        <div class="border border-gray-300 rounded-lg p-3 bg-gray-50 min-h-[70px]">
            <div class="font-bold text-gray-700 mb-1">{{ t('ملاحظات وتقرير الفني:') }}</div>
            <div class="text-gray-800">{{ $order->notes ?: '—' }}</div>
        </div>

        <div class="grid grid-cols-2 gap-8 pt-6 text-center text-[11px] text-gray-600">
            <div class="border-t border-gray-400 pt-2">{{ t('توقيع الفني') }}</div>
            <div class="border-t border-gray-400 pt-2">{{ t('توقيع العميل') }}</div>
        </div>
    </div>
</div>
@endsection
