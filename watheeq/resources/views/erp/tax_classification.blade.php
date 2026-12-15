@extends('layouts.app')

@section('title', t('تصنيف الضريبة وأسباب الإعفاء | وثيق ERP'))

@section('content')
<div class="space-y-6">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
        <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('تصنيف رموز الضريبة وأسباب الإعفاء') }}</h2>
        <p class="text-xs text-gray-500">{{ t('كل رمز ضريبة يحمل تصنيفاً واضحاً؛ الرموز الصفرية والمعفاة تتطلب سبباً نظامياً') }}</p>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('رموز الضريبة') }}</div>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-[#1F2E4A] text-white">
                    <tr>
                        <th class="py-2 px-3">{{ t('الرمز') }}</th>
                        <th class="py-2 px-3">{{ t('الاسم') }}</th>
                        <th class="py-2 px-3">{{ t('التصنيف') }}</th>
                        <th class="py-2 px-3">{{ t('يتطلب سبباً') }}</th>
                        <th class="py-2 px-3">{{ t('تحديث') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($codes as $code)
                    <tr>
                        <td class="py-2 px-3 font-mono font-bold">{{ $code->code }}</td>
                        <td class="py-2 px-3">{{ $code->name }}</td>
                        <td class="py-2 px-3">{{ $code->classification ?? 'standard' }}</td>
                        <td class="py-2 px-3">{{ !empty($code->requires_reason) ? t('نعم') : t('لا') }}</td>
                        <td class="py-2 px-3">
                            <form action="{{ route('erp.tax_classification.codes.update', $code->id) }}" method="POST" class="flex gap-1">
                                @csrf
                                <select name="classification" class="p-1 border rounded text-[10px]">
                                    <option value="standard" @selected(($code->classification ?? 'standard') === 'standard')>{{ t('قياسية') }}</option>
                                    <option value="zero_rated" @selected(($code->classification ?? '') === 'zero_rated')>{{ t('صفرية') }}</option>
                                    <option value="exempt" @selected(($code->classification ?? '') === 'exempt')>{{ t('معفاة') }}</option>
                                    <option value="out_of_scope" @selected(($code->classification ?? '') === 'out_of_scope')>{{ t('خارج النطاق') }}</option>
                                    <option value="reverse_charge" @selected(($code->classification ?? '') === 'reverse_charge')>{{ t('احتساب عكسي') }}</option>
                                </select>
                                <button type="submit" class="px-2 py-1 bg-[#1F2E4A] text-white rounded text-[10px] font-bold">{{ t('حفظ') }}</button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد رموز ضريبة معرّفة') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('أسباب الإعفاء') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3">{{ t('الرمز') }}</th>
                            <th class="py-2 px-3">{{ t('الاسم بالعربية') }}</th>
                            <th class="py-2 px-3">{{ t('الاسم بالإنجليزية') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($reasons as $reason)
                        <tr>
                            <td class="py-2 px-3 font-mono">{{ $reason->code }}</td>
                            <td class="py-2 px-3">{{ $reason->name_ar }}</td>
                            <td class="py-2 px-3">{{ $reason->name_en }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="py-6 text-center text-gray-400">{{ t('لا توجد أسباب إعفاء') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-2 text-xs">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('إضافة سبب إعفاء') }}</h3>
            <form action="{{ route('erp.tax_classification.reasons.store') }}" method="POST" class="space-y-2">
                @csrf
                <input type="text" name="code" required placeholder="{{ t('رمز السبب') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                <input type="text" name="name_ar" required placeholder="{{ t('الاسم بالعربية') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                <input type="text" name="name_en" required placeholder="{{ t('الاسم بالإنجليزية') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('إضافة') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
