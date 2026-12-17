@extends('layouts.app')

@section('title', t('طباعة قائمة المواد وأمر الإنتاج | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
    $companyDisplayName = ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
@endphp
<div class="space-y-4 font-sans text-xs" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-2 no-print">
        <div class="flex items-center gap-3">
            <span class="font-bold text-gray-800 text-sm">{{ t('أمر الإنتاج وقائمة المواد (BOM)') }}</span>
            <span class="font-mono font-bold text-base text-[#1F2E4A]">{{ $bom->bom_code }}</span>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" onclick="watheeqPrint('printableA4Area', 'a4')" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg font-bold shadow-sm transition">
                {{ t('طباعة (A4)') }}
            </button>
            <a href="{{ route('erp.manufacturing.bom') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-bold border transition">
                {{ t('رجوع إلى قوائم المواد') }}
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
                <div class="text-base font-black text-[#1F2E4A]">{{ t('أمر إنتاج وقائمة مواد (BOM)') }}</div>
                <div class="text-sm font-mono font-bold text-gray-700 mt-1">{{ $bom->bom_code }}</div>
                <div class="text-[11px] text-gray-500 font-mono">{{ t('تاريخ الطباعة:') }} {{ date('Y-m-d H:i') }}</div>
            </div>
        </div>

        <table class="w-full text-start border-collapse border border-gray-300 text-xs">
            <tbody>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 w-1/3 text-start">{{ t('كود BOM') }}</th>
                    <td class="p-2.5 border border-gray-300 font-mono font-bold">{{ $bom->bom_code }}</td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('المنتج التام') }}</th>
                    <td class="p-2.5 border border-gray-300 font-bold">{{ $bom->product_name }} @if($product) ({{ $product->code }}) @endif</td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('الكمية المنتجة') }}</th>
                    <td class="p-2.5 border border-gray-300 font-mono font-bold">{{ number_format((float) $bom->quantity_produced, 3) }}</td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('تكلفة المواد') }}</th>
                    <td class="p-2.5 border border-gray-300 font-mono">{{ number_format((float) $bom->material_cost, 3) }} {{ $currency }}</td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('تكلفة العمالة') }}</th>
                    <td class="p-2.5 border border-gray-300 font-mono">{{ number_format((float) $bom->labor_cost, 3) }} {{ $currency }}</td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('التكلفة الإجمالية') }}</th>
                    <td class="p-2.5 border border-gray-300 font-mono font-black text-emerald-700">{{ number_format($totalCost, 3) }} {{ $currency }}</td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('تكلفة الوحدة') }}</th>
                    <td class="p-2.5 border border-gray-300 font-mono font-bold text-[#1F2E4A]">{{ number_format($unitCost, 3) }} {{ $currency }}</td>
                </tr>
                <tr>
                    <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('الحالة') }}</th>
                    <td class="p-2.5 border border-gray-300 font-bold">{{ $bom->status === 'completed' ? t('مكتمل') : $bom->status }}</td>
                </tr>
            </tbody>
        </table>

        @if(!empty($bom->notes))
            <div class="border border-gray-300 rounded-lg p-3 bg-gray-50 text-xs">
                <strong class="text-gray-700">{{ t('ملاحظات:') }}</strong>
                <span class="text-gray-800">{{ $bom->notes }}</span>
            </div>
        @endif

        <div class="grid grid-cols-2 gap-8 pt-6 text-center text-[11px] text-gray-600">
            <div class="border-t border-gray-400 pt-2">{{ t('مسؤول الإنتاج') }}</div>
            <div class="border-t border-gray-400 pt-2">{{ t('اعتماد الجودة والمستودع') }}</div>
        </div>
    </div>
</div>
@endsection
