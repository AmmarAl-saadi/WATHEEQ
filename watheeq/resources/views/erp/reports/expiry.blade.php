@extends('layouts.app')

@section('title', t('تقارير الصلاحية والتشغيلات | وثيق ERP'))

@section('content')
<div class="space-y-5 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('تقرير تواريخ الصلاحية وأرقام التشغيلات'),
        'subtitle' => t('التنبيه خلال (يوم)') . ': ' . ($days ?? 30),
    ])
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-4 no-print">
        <div>
            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-rose-50 text-rose-800 border border-rose-200">{{ t('الصيدليات والمواد الغذائية والتوزيع') }}</span>
            <h1 class="text-xl font-black text-[#1F2E4A] mt-1">{{ t('تقرير تواريخ الصلاحية وأرقام التشغيلات (Batch & Expiry)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('مراقبة الأصناف منتهية الصلاحية والأصناف التي شارفت على الانتهاء قبل وقوع الخسائر') }}</p>
        </div>
        <form method="GET" class="flex items-end gap-2">
            <div>
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('التنبيه خلال (يوم)') }}</label>
                <select name="days" class="p-2 border rounded-lg text-xs font-bold">
                    <option value="30" {{ $days == 30 ? 'selected' : '' }}>30 {{ t('يوم') }}</option>
                    <option value="60" {{ $days == 60 ? 'selected' : '' }}>60 {{ t('يوم') }}</option>
                    <option value="90" {{ $days == 90 ? 'selected' : '' }}>90 {{ t('يوم') }}</option>
                    <option value="180" {{ $days == 180 ? 'selected' : '' }}>180 {{ t('يوم') }}</option>
                </select>
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('تحديث') }}</button>
            <button type="button" onclick="window.print()" class="px-4 py-2 bg-emerald-600 text-white font-bold rounded-lg">{{ t('طباعة') }}</button>
        </form>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="bg-rose-50 border border-rose-200 p-4 rounded-xl">
            <span class="text-[11px] font-bold text-rose-800">{{ t('أصناف منتهية الصلاحية') }}</span>
            <div class="text-2xl font-black text-rose-900 font-mono mt-1">{{ $expired->count() }}</div>
        </div>
        <div class="bg-amber-50 border border-amber-200 p-4 rounded-xl">
            <span class="text-[11px] font-bold text-amber-800">{{ t('تنتهي خلال') }} {{ $days }} {{ t('يوم') }}</span>
            <div class="text-2xl font-black text-amber-900 font-mono mt-1">{{ $expiringSoon->count() }}</div>
        </div>
        <div class="bg-emerald-50 border border-emerald-200 p-4 rounded-xl">
            <span class="text-[11px] font-bold text-emerald-800">{{ t('أصناف صالحة (آمنة)') }}</span>
            <div class="text-2xl font-black text-emerald-900 font-mono mt-1">{{ $safe->count() }}</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border shadow-sm overflow-x-auto">
        <table class="w-full text-start text-xs border-collapse">
            <thead class="bg-[#1F2E4A] text-white font-bold">
                <tr>
                    <th class="p-2.5">{{ t('الرمز') }}</th>
                    <th class="p-2.5">{{ t('اسم الصنف') }}</th>
                    <th class="p-2.5 text-center">{{ t('الكمية') }}</th>
                    <th class="p-2.5 text-center">{{ t('رقم التشغيلة (Batch)') }}</th>
                    <th class="p-2.5 text-center">{{ t('تاريخ الصلاحية') }}</th>
                    <th class="p-2.5 text-center">{{ t('الحالة') }}</th>
                    <th class="p-2.5 text-center no-print">{{ t('تحديث سريع') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @foreach($allProducts as $p)
                    @php
                        $isExp = !empty($p->expiry_date) && $p->expiry_date < $today;
                        $isSoon = !empty($p->expiry_date) && !$isExp && $p->expiry_date <= $cutoff;
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $p->code }}</td>
                        <td class="p-2.5 font-bold text-gray-800">{{ $p->name }}</td>
                        <td class="p-2.5 font-mono text-center font-bold">{{ $p->quantity }}</td>
                        <td class="p-2.5 font-mono text-center"><span class="bidi-ltr">{{ $p->batch_no ?? '—' }}</span></td>
                        <td class="p-2.5 font-mono text-center font-bold"><span class="bidi-ltr">{{ $p->expiry_date ?? '—' }}</span></td>
                        <td class="p-2.5 text-center">
                            @if($isExp)
                                <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold text-[10px]">{{ t('منتهي الصلاحية') }}</span>
                            @elseif($isSoon)
                                <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold text-[10px]">{{ t('قارب على الانتهاء') }}</span>
                            @elseif(!empty($p->expiry_date))
                                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]">{{ t('صالح') }}</span>
                            @else
                                <span class="text-gray-400 text-[10px]">{{ t('غير محدد') }}</span>
                            @endif
                        </td>
                        <td class="p-2 text-center no-print">
                            <form method="POST" action="{{ route('erp.reports.expiry.update') }}" class="inline-flex items-center gap-1">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $p->id }}">
                                <input type="text" name="batch_no" value="{{ $p->batch_no }}" placeholder="B-2026" class="w-20 p-1 border rounded font-mono text-[10px]">
                                <input type="date" name="expiry_date" value="{{ $p->expiry_date }}" class="p-1 border rounded font-mono text-[10px]">
                                <button type="submit" class="px-2 py-1 bg-[#1F2E4A] text-white rounded text-[10px] font-bold">{{ t('حفظ') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
