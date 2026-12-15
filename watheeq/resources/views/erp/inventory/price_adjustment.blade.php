@extends('layouts.app')

@section('title', 'سند تعديل أسعار البيع | وثيق ERP')

@section('content')
<div class="space-y-3 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.price_adjustment.store') }}" id="priceAdjustmentForm">
        @csrf

        <!-- Top Tool Command Ribbon -->
        <div class="bg-white p-2 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('تطبيق وحفظ التعديل') }}
                </button>
                <a href="{{ route('erp.price_lists') }}" class="px-3 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-800 rounded font-bold border border-sky-200 transition">
                    {{ t('فئات سعر البيع') }}
                </a>
                <a href="{{ route('erp.price_adjustment.editor') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
            </div>

            <div class="flex items-center gap-3">
                <span class="px-2.5 py-1 bg-emerald-500 text-white font-bold rounded text-[11px]">
                    {{ t('جديد') }}
                </span>
                <span class="font-bold text-gray-800 text-sm">
                    {{ t('سند تعديل أسعار البيع') }}
                </span>
            </div>
        </div>

        <!-- Master Document Header Meta Box -->
        <div class="bg-[#F8F9FA] p-3.5 rounded-xl border border-gray-200 shadow-sm space-y-3">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-16 font-bold text-gray-600 text-left">{{ t('الرقم:') }}</span>
                    <input type="text" name="voucher_no" value="PRC-ADJ-{{ sprintf('%04d', $nextNo) }}" readonly class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-gray-800 text-center">
                </div>

                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-16 font-bold text-gray-600 text-left">{{ t('من تاريخ:') }}</span>
                    <input type="date" name="from_date" value="{{ date('Y-m-d') }}" required class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center">
                </div>

                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-16 font-bold text-gray-600 text-left">{{ t('إلى تاريخ:') }}</span>
                    <input type="date" name="to_date" value="{{ date('Y-m-d', strtotime('+30 days')) }}" required class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center">
                </div>

                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-14 font-bold text-gray-600 text-left">{{ t('الاسم:') }}</span>
                    <input type="text" name="notes" placeholder="{{ t('وصف تعديل الأسعار...') }}" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                </div>
            </div>
        </div>

        <!-- Filter & Adjustment Matrix (مطابق لوثيق) -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-4">
            <h4 class="font-black text-[#1F2E4A] border-b pb-2 text-sm">{{ t('محددات الأصناف وتعديل الأسعار:') }}</h4>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <!-- Col 1 -->
                <div class="space-y-2.5">
                    <div class="flex items-center gap-2">
                        <span class="w-28 font-bold text-gray-700 text-left">{{ t('التصنيف:') }}</span>
                        <select name="category" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                            <option value="">{{ t('جميع التصنيفات') }}</option>
                            <option value="إلكترونيات">{{ t('إلكترونيات وأجهزة') }}</option>
                            <option value="مواد غذائية">{{ t('مواد غذائية وتموينية') }}</option>
                            <option value="أدوات مكتبية">{{ t('قرطاسية وأدوات مكتبية') }}</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="w-28 font-bold text-gray-700 text-left">{{ t('العلامة التجارية:') }}</span>
                        <input type="text" name="brand" placeholder="{{ t('مثال: Samsung, Dell...') }}" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1">
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="w-28 font-bold text-gray-700 text-left">{{ t('الموديل:') }}</span>
                        <input type="text" name="model" placeholder="Model-2026" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1">
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="w-28 font-bold text-gray-700 text-left">{{ t('حسب الصنف:') }}</span>
                        <select name="product_id" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                            <option value="">{{ t('جميع الأصناف المطابقة للتصفية (اختياري)...') }}</option>
                            @foreach($products as $prod)
                                <option value="{{ $prod->id }}">{{ $prod->name }} ({{ number_format((float) $prod->sale_price, 3) }} {{ $tenant->currency ?? 'JOD' }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Col 2 -->
                <div class="space-y-2.5">
                    <div class="flex items-center gap-2">
                        <span class="w-28 font-bold text-gray-700 text-left">{{ t('الشركة المنتجة:') }}</span>
                        <input type="text" placeholder="{{ t('الشركة المصنعة') }}" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1">
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="w-28 font-bold text-gray-700 text-left">{{ t('الطراز:') }}</span>
                        <input type="text" placeholder="{{ t('الطراز الفني') }}" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1">
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="w-28 font-bold text-gray-700 text-left">{{ t('ألوان المخزون:') }}</span>
                        <input type="text" placeholder="{{ t('أسود، أبيض، فضي...') }}" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1">
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="w-28 font-bold text-gray-700 text-left">{{ t('فئات سعر البيع:') }}</span>
                        <select name="price_target" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                            <option value="sale_price">{{ t('سعر البيع المعتمد') }}</option>
                            <option value="cost_price">{{ t('سعر التكلفة') }}</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Actual Price Change Formula (Mandatory Adjustment Inputs) -->
            <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-200 grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                <div>
                    <label class="block font-black text-[#1F2E4A] mb-1">{{ t('طريقة تعديل السعر *') }}</label>
                    <select name="adjustment_mode" required class="w-full bg-white border border-gray-300 rounded-lg px-2.5 py-2 font-bold">
                        <option value="percent_increase">{{ t('زيادة بنسبة مئوية (+ %)') }}</option>
                        <option value="percent_decrease">{{ t('تخفيض بنسبة مئوية (- %)') }}</option>
                        <option value="fixed_increase">{{ t('زيادة بمبلغ ثابت (+)') }}</option>
                        <option value="fixed_decrease">{{ t('تخفيض بمبلغ ثابت (-)') }}</option>
                        <option value="set_price">{{ t('تثبيت سعر جديد محدد (=)') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-black text-[#1F2E4A] mb-1">{{ t('قيمة التعديل (نسبة % أو مبلغ) *') }}</label>
                    <input type="number" step="0.001" min="0" name="adjustment_value" required placeholder="10" class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2 font-mono font-bold text-center text-[#1F2E4A]">
                </div>
                <div class="text-[11px] text-gray-600 font-medium leading-relaxed">
                    {{ t('سيتم تحديث أسعار الأصناف المطابقة في قاعدة البيانات بدقة 3 خانات عشرية وحفظ سند التعديل للتدقيق.') }}
                </div>
            </div>

            <!-- Action Button -->
            <div class="pt-3 border-t flex justify-between items-center">
                <span class="text-xs text-gray-500 font-medium">{{ t('سيتم تطبيق التعديلات على كافة الأصناف المطابقة للشروط المحددة أعلاه فور الحفظ.') }}</span>
                <button type="submit" class="px-6 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('تطبيق وحفظ التعديل') }}
                </button>
            </div>
        </div>

    </form>

</div>
@endsection



