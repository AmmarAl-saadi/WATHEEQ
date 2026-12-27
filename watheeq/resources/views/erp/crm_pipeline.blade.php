@extends('layouts.app')

@section('title', t('مسار المبيعات والفرص | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $hasStages = isset($stages) && $stages->isNotEmpty();
@endphp
<div class="space-y-6" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
        <div>
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('مسار المبيعات والتنبؤ المرجّح') }}</h2>
            <p class="text-xs text-gray-500">{{ t('فرص بيعية بمراحل ذات احتمالية، وتنبؤ مرجّح بقيمة خط الأنابيب') }}</p>
        </div>
        <form action="{{ route('erp.crm.pipelines.store') }}" method="POST" class="flex flex-wrap gap-2 w-full sm:w-auto">
            @csrf
            <input type="text" name="name" value="{{ old('name') }}" required placeholder="{{ t('اسم المسار') }}" class="p-2 border rounded-lg bg-gray-50 text-xs flex-1 sm:flex-initial min-w-0">
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg whitespace-nowrap">{{ t('إنشاء مسار') }}</button>
        </form>
    </div>

    @if(!$hasStages)
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-xs text-amber-900 font-semibold">
            {{ t('لا توجد مراحل مبيعات مفعّلة بعد. استخدم نموذج "إنشاء مسار" أعلاه لإنشاء المسار الافتراضي ومراحله قبل إضافة الفرص البيعية.') }}
        </div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <span class="text-xs text-gray-500">{{ t('قيمة خط الأنابيب') }}</span>
            <div class="text-2xl font-black text-[#1F2E4A] font-mono bidi-ltr">{{ number_format((float) $forecast['unweighted'], 3) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <span class="text-xs text-gray-500">{{ t('التنبؤ المرجّح') }}</span>
            <div class="text-2xl font-black text-emerald-700 font-mono bidi-ltr">{{ number_format((float) $forecast['weighted'], 3) }}</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('الفرص البيعية') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3 text-start">{{ t('الفرصة') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('القيمة') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('المرحلة') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('الاحتمالية') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('نقل المرحلة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($opportunities as $opp)
                        <tr>
                            <td class="py-2 px-3 font-bold">{{ $opp->name }}</td>
                            <td class="py-2 px-3 font-mono"><span class="bidi-ltr">{{ number_format((float) $opp->value, 3) }}</span></td>
                            <td class="py-2 px-3">{{ ($isEn ? ($opp->stage_name_en ?: $opp->stage_name_ar) : ($opp->stage_name_ar ?: $opp->stage_name_en)) ?? '—' }}</td>
                            <td class="py-2 px-3 font-mono"><span class="bidi-ltr">{{ $opp->probability ?? 0 }}%</span></td>
                            <td class="py-2 px-3">
                                <form action="{{ route('erp.crm.opportunities.stage', $opp->id) }}" method="POST" class="flex flex-wrap gap-1">
                                    @csrf
                                    <select name="stage_id" required class="p-1 border rounded text-[10px]">
                                        @foreach($stages as $stage)
                                            <option value="{{ $stage->id }}" {{ (int) $opp->stage_id === (int) $stage->id ? 'selected' : '' }}>
                                                {{ $isEn ? ($stage->name_en ?: $stage->name_ar) : ($stage->name_ar ?: $stage->name_en) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <input type="text" name="reason" placeholder="{{ t('السبب') }}" class="p-1 border rounded text-[10px] w-24">
                                    <button type="submit" class="px-2 py-1 bg-[#1F2E4A] text-white rounded text-[10px] font-bold">{{ t('نقل') }}</button>
                                </form>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد فرص بيعية') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-2 text-xs">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('فرصة جديدة') }}</h3>
            <form action="{{ route('erp.crm.opportunities.store') }}" method="POST" class="space-y-2">
                @csrf
                <label class="block font-bold text-gray-700">{{ t('اسم الفرصة') }}</label>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="{{ t('اسم الفرصة') }}" class="w-full p-2 border rounded-lg bg-gray-50" {{ $hasStages ? '' : 'disabled' }}>
                <label class="block font-bold text-gray-700">{{ t('القيمة') }}</label>
                <input type="number" step="0.001" min="0" name="value" value="{{ old('value') }}" required placeholder="{{ t('القيمة') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono" {{ $hasStages ? '' : 'disabled' }}>
                <label class="block font-bold text-gray-700">{{ t('المرحلة') }}</label>
                <select name="stage_id" required class="w-full p-2 border rounded-lg bg-gray-50" {{ $hasStages ? '' : 'disabled' }}>
                    @foreach($stages as $stage)
                        <option value="{{ $stage->id }}" {{ (string) old('stage_id') === (string) $stage->id ? 'selected' : '' }}>{{ $isEn ? ($stage->name_en ?: $stage->name_ar) : ($stage->name_ar ?: $stage->name_en) }}</option>
                    @endforeach
                </select>
                <label class="block font-bold text-gray-700">{{ t('العميل') }}</label>
                <select name="customer_id" class="w-full p-2 border rounded-lg bg-gray-50" {{ $hasStages ? '' : 'disabled' }}>
                    <option value="">{{ t('بدون عميل محدد') }}</option>
                    @foreach($contacts as $contact)
                        <option value="{{ $contact->id }}" {{ (string) old('customer_id') === (string) $contact->id ? 'selected' : '' }}>{{ $contact->name }}</option>
                    @endforeach
                </select>
                <label class="block font-bold text-gray-700">{{ t('تاريخ الإغلاق المتوقع') }}</label>
                <input type="date" name="expected_close" value="{{ old('expected_close') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono" {{ $hasStages ? '' : 'disabled' }}>
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg {{ $hasStages ? '' : 'opacity-50 cursor-not-allowed' }}" {{ $hasStages ? '' : 'disabled' }}>{{ t('حفظ الفرصة') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
