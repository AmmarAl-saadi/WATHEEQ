@extends('layouts.app')

@section('title', t('التصنيع وقوائم المواد (BOM) | وثيق ERP'))

@section('content')
@php
    $currency = $tenant->currency ?? 'JOD';
@endphp
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
        <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('التصنيع والإنتاج (Manufacturing)') }}</span>
        <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('قوائم المواد (BOM) وأوامر الإنتاج') }}</h1>
        <p class="text-xs text-gray-500">{{ t('تسجيل تكلفة المواد الخام والعمالة وحساب تكلفة الوحدة المنتجة واستلامها مخزنياً') }}</p>
    </div>

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
        <h2 class="font-black text-sm text-[#1F2E4A] border-b pb-2 mb-4">{{ t('إنشاء أمر إنتاج / قائمة مواد جديدة') }}</h2>
        <form method="POST" action="{{ route('erp.manufacturing.bom.store') }}" class="grid grid-cols-1 md:grid-cols-5 gap-3 text-xs font-bold">
            @csrf
            <div>
                <label class="block text-gray-700 mb-1">{{ t('كود BOM:') }}</label>
                <input type="text" name="bom_code" value="{{ old('bom_code', 'BOM-' . rand(100, 999)) }}" required class="w-full p-2 border rounded-lg font-mono">
            </div>
            <div>
                <label class="block text-gray-700 mb-1">{{ t('المنتج التام (من المخزون):') }}</label>
                <select name="finished_product_id" required class="w-full p-2 border rounded-lg bg-white">
                    <option value="">{{ t('اختر الصنف التام...') }}</option>
                    @foreach(($products ?? collect()) as $product)
                        <option value="{{ $product->id }}" {{ (string) old('finished_product_id') === (string) $product->id ? 'selected' : '' }}>
                            {{ $product->name }} ({{ $product->code ?? ('#' . $product->id) }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-gray-700 mb-1">{{ t('الكمية المنتجة:') }}</label>
                <input type="number" step="0.001" min="0.001" name="quantity_produced" value="{{ old('quantity_produced', '1.000') }}" required class="w-full p-2 border rounded-lg font-mono">
            </div>
            <div>
                <label class="block text-gray-700 mb-1">{{ t('تكلفة المواد:') }} (<span class="bidi-ltr">{{ $currency }}</span>)</label>
                <input type="number" step="0.001" min="0" name="material_cost" value="{{ old('material_cost', '0.000') }}" required class="w-full p-2 border rounded-lg font-mono">
            </div>
            <div>
                <label class="block text-gray-700 mb-1">{{ t('تكلفة العمالة:') }} (<span class="bidi-ltr">{{ $currency }}</span>)</label>
                <input type="number" step="0.001" min="0" name="labor_cost" value="{{ old('labor_cost', '0.000') }}" required class="w-full p-2 border rounded-lg font-mono">
            </div>
            <div class="md:col-span-5 flex justify-end">
                <button type="submit" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg transition font-bold">
                    {{ t('+ اعتماد أمر الإنتاج') }}
                </button>
            </div>
        </form>
    </div>

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-[#CED4DA]/30 text-gray-700 border-b font-bold">
                    <tr>
                        <th class="p-3 text-start">{{ t('كود BOM') }}</th>
                        <th class="p-3 text-start">{{ t('المنتج التام') }}</th>
                        <th class="p-3 text-end">{{ t('الكمية') }}</th>
                        <th class="p-3 text-end">{{ t('تكلفة المواد') }}</th>
                        <th class="p-3 text-end">{{ t('تكلفة العمالة') }}</th>
                        <th class="p-3 text-end">{{ t('التكلفة الإجمالية') }}</th>
                        <th class="p-3 text-center">{{ t('طباعة') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($boms as $bom)
                        <tr class="hover:bg-gray-50">
                            <td class="p-3 font-mono font-bold text-[#1F2E4A]"><span class="bidi-ltr">{{ $bom->bom_code }}</span></td>
                            <td class="p-3 font-bold text-gray-900">{{ $bom->product_name }}</td>
                            <td class="p-3 font-mono text-end"><span class="bidi-ltr">{{ number_format((float) $bom->quantity_produced, 3) }}</span></td>
                            <td class="p-3 font-mono text-end"><span class="bidi-ltr">{{ number_format((float) $bom->material_cost, 3) }}</span></td>
                            <td class="p-3 font-mono text-end"><span class="bidi-ltr">{{ number_format((float) $bom->labor_cost, 3) }}</span></td>
                            <td class="p-3 font-mono font-black text-end text-emerald-700"><span class="bidi-ltr">{{ number_format((float) $bom->material_cost + (float) $bom->labor_cost, 3) }} {{ $currency }}</span></td>
                            <td class="p-3 text-center">
                                <a href="{{ route('erp.manufacturing.bom.print', ['id' => $bom->id]) }}" class="inline-flex items-center gap-1 px-2.5 py-1 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded font-bold border transition whitespace-nowrap">
                                    {{ t('طباعة') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-6 text-center text-gray-400">{{ t('لا توجد أوامر إنتاج مسجلة.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
